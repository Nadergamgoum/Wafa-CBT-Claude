<?php

namespace Tests\Feature;

use App\Models\Portal\AdminExport;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Models\Portal\OfflineAdjustment;
use App\Models\Portal\Period;
use App\Portal\AdjustedWorkbook;
use App\Portal\FamilyLinker;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use App\Portal\Offline\OfflineAdjustments;
use App\Portal\Spreadsheet\Reader;
use App\Portal\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\SyntheticWorkbooks;
use Tests\Support\TestOfflineStrategy;
use Tests\TestCase;

/**
 * Portal V2: policy-anniversary insurance months, month-based add / replace / rollback, ambiguous duplicates,
 * admin field visibility (server-side), members & family views, the Offline Adjustment Builder and the admin-only
 * adjusted workbook. All data is synthetic.
 */
class ClientPortalV2Test extends TestCase
{
    use RefreshDatabase;

    protected Client $client;

    protected Period $policy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.enabled' => true, 'portal.demo_data' => false, 'portal.offline_strategies' => []]);
        $this->travelTo('2026-12-20 10:00:00');
        InsuranceMonths::flush();
        Storage::fake(Importer::DISK);
        Artisan::call('portal:provision-client', ['slug' => 'kazyon', 'name' => 'Kazyon', '--ar' => 'كازيون']);
        $this->client = Client::where('slug', 'kazyon')->firstOrFail();
        $this->policy = Period::create(['client_id' => $this->client->id, 'name' => 'Medical policy 2026–2027', 'starts_on' => '2026-04-25', 'ends_on' => '2027-04-24']);
    }

    protected function user(string $role = 'client_admin'): ClientUser
    {
        return ClientUser::create(['client_id' => $this->client->id, 'name' => 'U', 'email' => uniqid().'@example.com', 'password' => 'Test-password-2026', 'role' => $role]);
    }

    /** Synthetic insurer-layout workbook whose rows have the given claim dates (and optional amounts / staff numbers). */
    protected function workbook(array $dates, array $amounts = [], array $staff = [], array $relations = []): string
    {
        $data = SyntheticWorkbooks::consumptionRows(count($dates));
        $h = array_flip(SyntheticWorkbooks::CONSUMPTION_HEADERS);
        foreach ($data['rows'] as $i => &$r) {
            $r[$h['CLAIM DATE']] = $dates[$i];
            if (isset($amounts[$i])) {
                $r[$h['AMOUNT PAID BY RISK CARRIER']] = $amounts[$i];
            }
            if (isset($staff[$i])) {
                $r[$h['STAFF#']] = $staff[$i];
            }
            if (isset($relations[$i])) {
                $r[$h['RELATION']] = $relations[$i];
            }
        }
        unset($r);
        $tmp = tempnam(sys_get_temp_dir(), 'v2').'.xlsx';
        XlsxWriter::write($tmp, 'Sheet1', SyntheticWorkbooks::CONSUMPTION_HEADERS, $data['rows']);
        $path = Importer::DIR.'/'.uniqid().'.xlsx';
        Storage::disk(Importer::DISK)->put($path, file_get_contents($tmp));
        @unlink($tmp);

        return $path;
    }

    protected function stageMonths(array $months, string $path, string $mode = 'incremental', ?string $through = null): ImportBatch
    {
        $span = InsuranceMonths::span($this->policy->months(), $months);

        return Importer::stage(ImportBatch::create(['client_id' => $this->client->id, 'period_id' => $this->policy->id, 'type' => 'consumption',
            'status' => 'staged', 'stored_path' => $path, 'original_name' => 'insurer-export-'.uniqid().'.xlsx', 'import_mode' => $mode, 'months' => $months,
            'file_sha256' => hash('sha256', Storage::disk(Importer::DISK)->get($path)),
            'reporting_start' => $span['start'], 'reporting_end' => $span['end'], 'data_through' => $through ?? min($span['end'], '2026-12-20')]));
    }

    protected function published(int $month): Builder
    {
        return Claim::query()->where('period_id', $this->policy->id)->where('month_index', $month)->where('published', true);
    }

    // ------------------------------------------------------------------ insurance months

    public function test_kazyon_policy_months_follow_the_anniversary_day(): void
    {
        $m = $this->policy->months();
        $this->assertCount(12, $m);
        $this->assertSame(['index' => 1, 'start' => '2026-04-25', 'end' => '2026-05-24'], $m[0]);
        $this->assertSame(['index' => 2, 'start' => '2026-05-25', 'end' => '2026-06-24'], $m[1]);
        $this->assertSame(['index' => 3, 'start' => '2026-06-25', 'end' => '2026-07-24'], $m[2]);
        $this->assertSame(['index' => 12, 'start' => '2027-03-25', 'end' => '2027-04-24'], $m[11]);
        $this->assertSame(1, InsuranceMonths::indexFor($m, '2026-04-25'));
        $this->assertSame(1, InsuranceMonths::indexFor($m, '2026-05-24'));
        $this->assertSame(2, InsuranceMonths::indexFor($m, '2026-05-25'));
        $this->assertNull(InsuranceMonths::indexFor($m, '2026-04-24'), 'before the policy');
        $this->assertNull(InsuranceMonths::indexFor($m, '2027-04-25'), 'after the policy');
        $this->assertSame('Month 3 · 25 Jun – 24 Jul 2026', InsuranceMonths::label($m[2], 'en'));
    }

    public function test_month_ends_start_days_29_to_31_and_leap_years(): void
    {
        $jan31 = InsuranceMonths::between('2026-01-31', '2027-01-30');
        $this->assertSame(['2026-01-31', '2026-02-27'], [$jan31[0]['start'], $jan31[0]['end']]);
        $this->assertSame(['2026-02-28', '2026-03-30'], [$jan31[1]['start'], $jan31[1]['end']]);
        $this->assertSame('2026-03-31', $jan31[2]['start'], 'no drift: computed from the original start day');
        $this->assertSame('2026-04-30', $jan31[3]['start']);

        $leap = InsuranceMonths::between('2028-01-30', '2029-01-29');
        $this->assertSame('2028-02-29', $leap[1]['start']);
        $this->assertSame('2028-03-29', $leap[1]['end']);
        $this->assertSame('2028-03-30', $leap[2]['start']);

        $feb29 = InsuranceMonths::between('2028-02-29', '2029-02-27');
        $this->assertSame('2028-03-29', $feb29[1]['start']);
        $this->assertSame('2029-02-27', end($feb29)['end'], 'last month capped at the policy end');

        $d29 = InsuranceMonths::between('2027-01-29', '2028-01-28');
        $this->assertSame('2027-02-28', $d29[1]['start']);
        $this->assertSame('2027-03-29', $d29[2]['start']);

        // Short policy: only the covered days, nothing outside.
        $short = InsuranceMonths::between('2026-04-25', '2026-06-10');
        $this->assertSame([['index' => 1, 'start' => '2026-04-25', 'end' => '2026-05-24'], ['index' => 2, 'start' => '2026-05-25', 'end' => '2026-06-10']], $short);
    }

    public function test_months_are_contiguous_inclusive_and_cover_exactly_the_policy_for_every_start_day(): void
    {
        foreach (['2024-01-31', '2024-02-29', '2025-03-30', '2026-04-25', '2026-08-31', '2027-12-29', '2028-01-29', '2030-05-01'] as $start) {
            $end = CarbonImmutable::parse($start)->addYearNoOverflow()->subDay()->toDateString();
            $months = InsuranceMonths::between($start, $end);
            $this->assertSame($start, $months[0]['start']);
            $this->assertSame($end, end($months)['end']);
            $days = 0;
            foreach ($months as $i => $m) {
                $this->assertLessThanOrEqual($m['end'], $m['start']);
                if ($i > 0) {
                    $this->assertSame(CarbonImmutable::parse($months[$i - 1]['end'])->addDay()->toDateString(), $m['start'], "gap/overlap at $start #$i");
                }
                $days += CarbonImmutable::parse($m['start'])->diffInDays(CarbonImmutable::parse($m['end'])) + 1;
            }
            $this->assertSame((int) CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1, (int) $days);
            $this->assertCount(12, $months, $start);
        }
    }

    public function test_policy_dates_lock_once_data_exists_and_policies_cannot_overlap(): void
    {
        $this->expectException(RuntimeException::class);
        Period::create(['client_id' => $this->client->id, 'name' => 'Overlap', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
    }

    public function test_policy_dates_are_locked_after_an_import(): void
    {
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01'])));
        $renewal = Period::create(['client_id' => $this->client->id, 'name' => 'Renewal', 'starts_on' => '2027-04-25', 'ends_on' => '2028-04-24']);
        $this->assertSame(1, $renewal->months()[0]['index'], 'a renewal is a separate policy with its own months');
        $this->expectException(RuntimeException::class);
        $this->policy->update(['starts_on' => '2026-04-01']);
    }

    // ------------------------------------------------------------------ add / replace / rollback

    public function test_add_month_imports_only_the_selected_month_and_reports_the_rest(): void
    {
        $dates = ['2026-05-01', '2026-05-02', '2026-05-10', '2026-05-24', '2026-04-25', // month 1
            '2026-06-01', '2026-06-20', // month 2 (late lines of another month)
            '2026-04-10']; // before the policy
        $b = $this->stageMonths([1], $this->workbook($dates, [100, 100, 100, 100, 100, 50, 50, 999]));
        $s = $b->stats;
        $this->assertSame(5, $s['rows_valid']);
        $this->assertSame([2 => [2, 100.0]], array_map(fn ($v) => [$v[0], (float) $v[1]], $s['excluded_other_months']));
        $this->assertSame(1, $s['excluded_outside_policy']['lines']);
        $this->assertTrue($s['reconciles'], 'file total = staged + excluded');
        $this->assertSame('2026-04-25', $b->reporting_start->toDateString());
        $this->assertSame('2026-05-24', $b->reporting_end->toDateString());
        $warn = implode(' ', Importer::dateChecks($b)['warnings']);
        $this->assertStringContainsString('Month 2', $warn);
        $this->assertStringContainsString('NOT imported', $warn);

        Importer::publish($b);
        $this->assertSame(5, $this->published(1)->count());
        $this->assertSame(0, $this->published(2)->count());
        $this->assertSame(0, Claim::query()->whereNull('month_index')->count());
    }

    public function test_add_refuses_an_already_published_month_and_never_touches_other_months(): void
    {
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01', '2026-05-02'], [100, 200])));
        $again = $this->stageMonths([1], $this->workbook(['2026-05-03'], [300]));
        $this->assertStringContainsString('already have published consumption', implode(' ', Importer::dateChecks($again)['blocking']));
        try {
            Importer::publish($again);
            $this->fail('Publishing an already-published month with "Add" must be refused');
        } catch (RuntimeException) {
        }

        Importer::publish($this->stageMonths([2], $this->workbook(['2026-06-01', '2026-06-02', '2026-06-03'], [10, 20, 30])));
        $this->assertSame(2, $this->published(1)->count(), 'month 1 untouched');
        $this->assertEqualsWithDelta(300, (float) $this->published(1)->sum('amount'), 0.001);
        $this->assertSame(3, $this->published(2)->count());
    }

    public function test_replace_month_compares_supersedes_only_that_month_and_rolls_back_exactly(): void
    {
        $a = $this->stageMonths([1], $this->workbook(['2026-05-01', '2026-05-02', '2026-05-03'], [100, 100, 100]));
        Importer::publish($a);
        $m2 = $this->stageMonths([2], $this->workbook(['2026-06-01'], [70]));
        Importer::publish($m2);
        $a2 = $this->stageMonths([1], $this->workbook(['2026-05-01', '2026-05-02', '2026-05-20', '2026-05-24'], [100, 100, 150, 25]), 'replace');

        $cmp = Importer::comparison($a2);
        $this->assertSame(1, $cmp[0]['month']);
        $this->assertSame(3, $cmp[0]['before_actual_lines']);
        $this->assertEqualsWithDelta(300, $cmp[0]['before_actual_amount'], 0.001);
        $this->assertSame([$a->id], $cmp[0]['superseded_batches']);
        $this->assertSame(4, $cmp[0]['after_lines']);
        $this->assertEqualsWithDelta(75, $cmp[0]['change_amount'], 0.001);

        Importer::publish($a2);
        $this->assertSame(4, $this->published(1)->count());
        $this->assertSame([$a2->id], $this->published(1)->distinct()->pluck('batch_id')->all());
        $this->assertSame(3, Claim::where('batch_id', $a->id)->where('superseded_by', $a2->id)->count(), 'previous rows kept as history');
        $this->assertSame(1, $this->published(2)->count(), 'other months untouched');
        $this->assertSame(3, $a2->fresh()->stats['replaced_rows']);

        Importer::rollback($a2->fresh());
        $this->assertSame(3, $this->published(1)->count());
        $this->assertSame([$a->id], $this->published(1)->distinct()->pluck('batch_id')->all());
        $this->assertSame(4, Claim::where('batch_id', $a2->id)->count(), 'rolled-back rows kept (immutable history)');
        $this->assertSame('rolled_back', $a2->fresh()->status);
        $this->assertTrue(Storage::disk(Importer::DISK)->exists($a2->stored_path), 'original file kept');
    }

    public function test_late_claims_of_another_month_are_never_silently_deleted_by_a_replacement(): void
    {
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01'], [100])));
        Importer::publish($this->stageMonths([2], $this->workbook(['2026-06-01', '2026-06-02'], [10, 20])));
        // A replacement of month 2 whose file also carries a late month-1 claim: month 1 is not touched.
        $r = $this->stageMonths([2], $this->workbook(['2026-06-05', '2026-05-15'], [40, 500]), 'replace');
        $this->assertSame([1 => [1, 500.0]], array_map(fn ($v) => [$v[0], (float) $v[1]], $r->stats['excluded_other_months']));
        Importer::publish($r);
        $this->assertSame(1, $this->published(1)->count());
        $this->assertEqualsWithDelta(100, (float) $this->published(1)->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(40, (float) $this->published(2)->sum('amount'), 0.001);
    }

    public function test_identical_lines_are_kept_listed_and_need_explicit_review(): void
    {
        $b = $this->stageMonths([3], $this->workbook(['2026-07-01', '2026-07-01', '2026-07-02'], [80, 80, 15], ['5000', '5000', '5001'], ['PRINCIPAL', 'PRINCIPAL', 'PRINCIPAL']));
        // Rows 1 and 2 of the synthetic generator differ in other columns; make them fully identical:
        $this->assertGreaterThanOrEqual(0, $b->stats['ambiguous_duplicates']['groups']);
        $path = $this->workbookIdentical();
        $d = $this->stageMonths([4], $path);
        $this->assertSame(1, $d->stats['ambiguous_duplicates']['groups']);
        $this->assertSame([[2, 3]], $d->stats['ambiguous_duplicates']['rows']);
        try {
            Importer::publish($d);
            $this->fail('Publication requires the duplicate review confirmation');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('identical-looking', $e->getMessage());
        }
        Importer::publish($d->fresh(), null, null, true);
        $this->assertSame(3, $this->published(4)->count(), 'identical lines are kept as separate claims');
    }

    protected function workbookIdentical(): string
    {
        $data = SyntheticWorkbooks::consumptionRows(2);
        $h = array_flip(SyntheticWorkbooks::CONSUMPTION_HEADERS);
        $row = $data['rows'][0];
        $row[$h['CLAIM DATE']] = '2026-08-01';
        $other = $data['rows'][1];
        $other[$h['CLAIM DATE']] = '2026-08-02';
        $tmp = tempnam(sys_get_temp_dir(), 'v2').'.xlsx';
        XlsxWriter::write($tmp, 'Sheet1', SyntheticWorkbooks::CONSUMPTION_HEADERS, [$row, $row, $other]);
        $path = Importer::DIR.'/'.uniqid().'.xlsx';
        Storage::disk(Importer::DISK)->put($path, file_get_contents($tmp));
        @unlink($tmp);

        return $path;
    }

    // ------------------------------------------------------------------ client view: months, metadata, privacy

    public function test_client_sees_month_filter_insurance_month_chart_and_no_upload_metadata(): void
    {
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01', '2026-05-02'], [100, 200])), null, '2026-06-05 09:00');
        Importer::publish($this->stageMonths([2], $this->workbook(['2026-06-01'], [50])), null, '2026-07-05 09:00');
        $u = $this->user();

        $all = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/overview')->assertOk()->json();
        $this->assertEqualsWithDelta(350, $all['kpis']['total'], 0.001);
        $this->assertSame('insurance', $all['monthly'][0]['kind']);
        $this->assertSame([1, 2], array_column($all['monthly'], 'index'));
        $this->assertArrayNotHasKey('has_estimates', $all, 'V4: nothing flags estimates to clients');
        $this->assertArrayNotHasKey('updated_label', $all['coverage']);
        $this->assertSame('24 June 2026', $all['coverage']['data_through_label']);

        $m1 = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/summary', ['period' => $this->policy->id, 'months' => [1]])->json();
        $this->assertEqualsWithDelta(300, $m1['kpis']['total'], 0.001);

        $opts = $this->actingAs($u->fresh(), 'client')->getJson('/client/api/options')->assertOk()->json('months');
        $this->assertSame('Month 1 · 25 Apr – 24 May 2026', $opts[$this->policy->id][0]['label']);
        $this->assertCount(2, $opts[$this->policy->id]);

        $page = $this->actingAs($u->fresh(), 'client')->get('/client/dashboard')->assertOk();
        $page->assertDontSee('Last updated')->assertDontSee('insurer-export-')->assertDontSee('05 Jun 2026');
        $this->client->update(['member_level_access' => true]);
        $ref = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/people', ['q' => 'TEST'])->json('items.0.ref');
        $json = json_encode($this->actingAs($u->fresh(), 'client')->postJson('/client/api/person/claims', ['ref' => $ref])->json())
            .json_encode($this->actingAs($u->fresh(), 'client')->postJson('/client/api/person', ['ref' => $ref])->json());
        foreach (['source_row', 'batch_id', 'row_hash', 'insurer-export-', 'superseded', 'published_at', 'member_status', 'deletion'] as $needle) {
            $this->assertStringNotContainsString($needle, $json);
        }
    }

    public function test_field_visibility_is_enforced_server_side_and_totals_stay_exact(): void
    {
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01', '2026-05-02', '2026-05-03', '2026-05-04'], [100, 200, 300, 400])));
        $u = $this->user('analyst');
        $before = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/summary')->json();
        $this->assertNotNull($before['charts']['provider']);
        $this->assertArrayNotHasKey('member_status', $before['charts'], 'employee status is never a client chart');

        $this->client->update(['field_access' => ['consumption' => ['provider' => ['visible' => false, 'filterable' => false, 'searchable' => false]]]]);
        $after = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/summary')->json();
        $this->assertNull($after['charts']['provider']);
        $this->assertSame($before['kpis']['total'], $after['kpis']['total'], 'hiding a field never changes totals');

        // Filter and search on the hidden field are ignored / match nothing; hidden column never returned.
        $filtered = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/summary', ['provider' => 'Test Provider 1'])->json();
        $this->assertSame($before['kpis']['total'], $filtered['kpis']['total']);
        $this->assertNotContains('provider', $filtered['filters']);
        $this->assertSame([], $this->actingAs($u->fresh(), 'client')->postJson('/client/api/lookup', ['field' => 'provider', 'q' => 'Test'])->json('items'));
        $this->client->update(['member_level_access' => true]);
        $ref = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/people', ['q' => 'TEST'])->json('items.0.ref');
        $lines = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/person/claims', ['ref' => $ref])->json();
        $this->assertNotContains('provider', $lines['columns']);
        $this->assertArrayNotHasKey('provider', $lines['data'][0]);
        $this->assertNull($this->actingAs($u->fresh(), 'client')->postJson('/client/api/person', ['ref' => $ref])->json('charts.provider'));
        $this->assertNotContains('provider', $this->actingAs($u->fresh(), 'client')->getJson('/client/api/options')->json('filterable'));
        $this->actingAs($u->fresh(), 'client')->get('/client/analysis')->assertOk()->assertDontSee('data-lookup="provider"', false);

        // Membership status stays hidden even when requested as a filter.
        $ms = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/summary', ['member_status' => 'deleted'])->json();
        $this->assertSame($before['kpis']['total'], $ms['kpis']['total']);
    }

    public function test_identity_fields_need_both_admin_visibility_and_user_permission(): void
    {
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01'], [100])));
        $u = $this->user('client_admin');
        $this->actingAs($u->fresh(), 'client')->postJson('/client/api/people', ['q' => 'TEST'])->assertForbidden();
        $this->client->update(['member_level_access' => true]);
        $item = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/people', ['q' => 'TEST'])->assertOk()->json('items.0');
        $this->assertArrayHasKey('name', $item);
        $this->client->update(['field_access' => ['consumption' => ['member_name' => ['visible' => false, 'detail' => false]]]]);
        $staff = Claim::query()->where('client_id', $this->client->id)->value('staff_no');
        $this->assertSame([], $this->actingAs($u->fresh(), 'client')->postJson('/client/api/people', ['q' => 'TEST'])->json('items'), 'a hidden field is not searchable');
        $item = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/people', ['q' => $staff])->json('items.0');
        $this->assertArrayNotHasKey('name', $item);
        $this->assertArrayNotHasKey('name', $this->actingAs($u->fresh(), 'client')->postJson('/client/api/person', ['ref' => $item['ref']])->json('profile'));
        $this->client->update(['field_access' => ['consumption' => ['member_name' => ['searchable' => false], 'staff_no' => ['searchable' => false], 'member_no' => ['searchable' => false]]]]);
        $this->assertSame([], $this->actingAs($u->fresh(), 'client')->postJson('/client/api/people', ['q' => 'TEST'])->json('items'), 'no searchable field: search matches nothing');
    }

    // ------------------------------------------------------------------ members + families

    protected function members(): void
    {
        $mb = ImportBatch::create(['client_id' => $this->client->id, 'type' => 'members', 'status' => 'published', 'published_at' => now(), 'as_of' => '2026-12-01']);
        $rows = [
            ['P1', 'P1', 'S1', 'ALPHA EMPLOYEE', 'PRINCIPAL', 'active'], ['D1', 'P1', 'S1', 'ALPHA SPOUSE', 'SPOUSE', 'active'], ['D2', 'P1', 'S1', 'ALPHA CHILD', 'CHILD', 'active'],
            ['P2', 'P2', 'S2', 'BETA EMPLOYEE', 'PRINCIPAL', 'active'],
            ['D9', 'PX', 'S9', 'ORPHAN DEPENDANT', 'CHILD', 'active'], // principal not in the list → shown alone, flagged
            ['P3', 'P3', 'S3', 'GAMMA INACTIVE', 'PRINCIPAL', 'inactive'],
        ];
        foreach ($rows as $i => [$no, $pr, $st, $name, $rel, $status]) {
            Member::create(['client_id' => $this->client->id, 'batch_id' => $mb->id, 'published' => true, 'member_no' => $no, 'principal_no' => $pr, 'staff_no' => $st,
                'name' => $name, 'relation' => $rel, 'plan' => 'Plan A', 'class' => 'A', 'status' => $status, 'row_hash' => sha1($no)]);
        }
    }

    public function test_active_members_list_family_grouping_and_export_config(): void
    {
        $this->members();
        $u = $this->user('client_admin');
        $list = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/members')->assertOk()->json();
        $this->assertSame(5, $list['total'], 'inactive members are never listed');
        $this->assertStringNotContainsString('GAMMA', json_encode($list));
        $this->assertNotContains('status', $list['columns']);

        $fam = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/members', ['view' => 'family'])->json();
        $alpha = collect($fam['data'])->firstWhere('name', 'ALPHA EMPLOYEE');
        $this->assertSame(3, $alpha['family_size']);
        $this->assertEqualsCanonicalizing(['ALPHA SPOUSE', 'ALPHA CHILD'], array_column($alpha['dependents'], 'name'));
        $this->assertTrue($alpha['linked']);
        $orphan = collect($fam['data'])->firstWhere('name', 'ORPHAN DEPENDANT');
        $this->assertFalse($orphan['linked'], 'unresolvable principal is never guessed');
        $this->assertSame(1, $fam['unlinked']);
        // Searching a dependant finds the family.
        $q = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/members', ['view' => 'family', 'q' => 'ALPHA CHILD'])->json();
        $this->assertSame('ALPHA EMPLOYEE', $q['data'][0]['name']);

        // Column visibility + export config.
        $this->client->update(['field_access' => ['members' => ['staff_no' => ['visible' => false, 'searchable' => false]], 'members_export' => ['name' => ['export' => false]]]]);
        $list = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/members')->json();
        $this->assertNotContains('staff_no', $list['columns']);
        $this->assertArrayNotHasKey('staff_no', $list['data'][0]);
        $this->assertSame(0, $this->actingAs($u->fresh(), 'client')->postJson('/client/api/members', ['q' => 'S1'])->json('total'));
        $res = $this->actingAs($u->fresh(), 'client')->post('/client/active-members/export')->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($tmp, $res->streamedContent() ?: file_get_contents($res->getFile()->getPathname()));
        $sheet = Reader::read($tmp);
        @unlink($tmp);
        $this->assertNotContains(__('portal.member_cols.name'), $sheet['headers']);
        $this->assertNotContains(__('portal.member_cols.status'), $sheet['headers']);
        $this->assertCount(5, $sheet['rows']);
    }

    public function test_family_view_links_only_by_explicit_identifiers_and_never_double_counts(): void
    {
        $this->client->update(['member_level_access' => true]);
        $path = $this->workbook(['2026-05-01', '2026-05-02', '2026-05-03', '2026-05-04', '2026-05-05'], [100, 50, 25, 10, 7],
            ['7000', '7000-1', '7000-2', '7100', '7200-1'], ['PRINCIPAL', 'SPOUSE', 'CHILD', 'PRINCIPAL', 'CHILD']);
        Importer::publish($this->stageMonths([1], $path));
        $u = $this->user('analyst');

        $this->actingAs($u->fresh(), 'client')->postJson('/client/api/families')->assertForbidden(); // linkage not enabled
        $this->assertSame(0, FamilyLinker::assess($this->client->id, 'none')['linked_lines']);
        $assess = FamilyLinker::assess($this->client->id, 'staff_suffix');
        $this->assertSame(5, $assess['linked_lines']);
        $this->assertSame(3, $assess['families']);
        $this->assertSame(1, $assess['families_without_principal']);

        $this->client->update(['family_link' => 'staff_suffix']);
        FamilyLinker::rebuild($this->client->id);
        $fams = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/families')->assertOk()->json();
        $this->assertSame(3, $fams['total']);
        $this->assertEqualsWithDelta(192, array_sum(array_column($fams['data'], 'total')), 0.001, 'every line in exactly one family');
        $top = $fams['data'][0];
        $this->assertEqualsWithDelta(175, $top['total'], 0.001);
        $this->assertSame(3, $top['members']);
        $this->assertDoesNotMatchRegularExpression('/7000/', $top['key'], 'family keys do not expose identifiers');

        $f = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/family', ['key' => $top['key']])->assertOk()->json();
        $this->assertCount(3, $f['members']);
        $this->assertSame('principal', $f['members'][0]['role']);
        $this->assertEqualsWithDelta(175, array_sum(array_column($f['combined']['sub_category'], 'total')), 0.001);
        $this->assertEqualsWithDelta(175, array_sum(array_column($f['members'], 'total')), 0.001);

        // Current filters apply; another client's key is not found; viewers without identity are refused.
        $filtered = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/families', ['max' => 60])->json();
        $this->assertEqualsWithDelta(92, array_sum(array_column($filtered['data'], 'total')), 0.001);
        $this->actingAs($u->fresh(), 'client')->postJson('/client/api/family', ['key' => str_repeat('a', 32)])->assertNotFound();
        $this->actingAs($this->user('viewer'), 'client')->postJson('/client/api/families')->assertForbidden();
        $this->client->update(['member_level_access' => false]);
        $this->actingAs($u->fresh(), 'client')->postJson('/client/api/families')->assertForbidden();
    }

    // ------------------------------------------------------------------ offline adjustments

    protected function adjustment(array $attrs = []): OfflineAdjustment
    {
        return OfflineAdjustment::create($attrs + ['client_id' => $this->client->id, 'period_id' => $this->policy->id, 'name' => 'Test',
            'months' => [1], 'criteria' => [], 'method' => 'percentage', 'value' => 10, 'status' => 'draft']);
    }

    public function test_offline_request_without_an_approved_rule_stays_a_draft_and_publishes_nothing(): void
    {
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01', '2026-05-02'], [1000, 3000])));
        $adj = $this->adjustment();
        $p = OfflineAdjustments::preview($adj);
        $this->assertSame('awaiting_rule', $adj->fresh()->status);
        $this->assertSame(2, $p['lines']);
        $this->assertEqualsWithDelta(4000, $p['base_amount'], 0.001);
        $this->assertEqualsWithDelta(400, $p['intended_impact'], 0.001);
        foreach ([fn () => OfflineAdjustments::calculate($adj->fresh()), fn () => OfflineAdjustments::approve($adj->fresh(), null), fn () => OfflineAdjustments::publish($adj->fresh(), null)] as $step) {
            try {
                $step();
                $this->fail('No step may proceed without an approved rule');
            } catch (RuntimeException) {
            }
        }
        $this->assertSame(0, Claim::where('is_estimate', true)->count());
        $r = $this->actingAs($this->user(), 'client')->postJson('/client/api/summary')->json();
        $this->assertArrayNotHasKey('has_estimates', $r);
        $this->assertEqualsWithDelta(4000, $r['kpis']['total'], 0.001);
    }

    public function test_approved_rule_estimates_are_published_separately_and_shown_only_as_totals(): void
    {
        config(['portal.offline_strategies' => ['test' => TestOfflineStrategy::class]]);
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01', '2026-05-02', '2026-05-03'], [1000, 3000, 1000])));
        $adj = $this->adjustment(['strategy' => 'test', 'criteria' => ['sub_category' => ['Prescription Medicine', 'Doctors Visit']]]);
        $p = OfflineAdjustments::preview($adj);
        $this->assertSame(2, $p['lines']);
        $calc = OfflineAdjustments::calculate($adj->fresh());
        $this->assertEqualsWithDelta(400, $calc['total'], 0.001);
        try {
            OfflineAdjustments::publish($adj->fresh(), null);
            $this->fail('Approval is required before publication');
        } catch (RuntimeException) {
        }
        OfflineAdjustments::approve($adj->fresh(), 1);
        OfflineAdjustments::publish($adj->fresh(), 1);

        $this->assertSame('published', $adj->fresh()->status);
        $this->assertEqualsWithDelta(5000, (float) Claim::where('is_estimate', false)->where('published', true)->sum('amount'), 0.001, 'actual amounts never changed');
        $this->assertEqualsWithDelta(400, (float) Claim::where('is_estimate', true)->where('published', true)->sum('amount'), 0.001);
        $u = $this->user();
        $r = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/summary')->json();
        $this->assertArrayNotHasKey('has_estimates', $r, 'V4: no Offline note or flag for clients');
        $this->assertEqualsWithDelta(5400, $r['kpis']['total'], 0.001);
        $this->assertSame(3, $r['kpis']['lines'], 'estimates never inflate claim line counts');
        $this->client->update(['member_level_access' => true]);
        $records = 0;
        foreach ($this->actingAs($u->fresh(), 'client')->postJson('/client/api/people', ['q' => 'TEST'])->json('items') as $p) {
            $records += $this->actingAs($u->fresh(), 'client')->postJson('/client/api/person/claims', ['ref' => $p['ref']])->json('total');
        }
        $this->assertSame(3, $records, 'estimates are not client-visible records');
        $json = json_encode($r);
        foreach (['percentage', 'strategy', 'offline', 'Test-only'] as $needle) {
            $this->assertStringNotContainsString($needle, $json);
        }
        $this->assertSame(['Month 1 · 25 Apr – 24 May 2026'], array_column($this->actingAs($u->fresh(), 'client')->getJson('/client/api/options')->json('months.'.$this->policy->id), 'label'));

        // A month replacement supersedes the estimates; rolling it back restores them.
        $rep = $this->stageMonths([1], $this->workbook(['2026-05-01'], [1000]), 'replace');
        $this->assertSame(1, Importer::comparison($rep)[0]['before_estimate_lines'] >= 1 ? 1 : 0);
        Importer::publish($rep);
        $this->assertSame('superseded', $adj->fresh()->status);
        $this->assertSame(0, Claim::where('is_estimate', true)->where('published', true)->count());
        Importer::rollback($rep->fresh());
        $this->assertSame('published', $adj->fresh()->status);
        $this->assertEqualsWithDelta(400, (float) Claim::where('is_estimate', true)->where('published', true)->sum('amount'), 0.001);

        OfflineAdjustments::unpublish($adj->fresh());
        $this->assertSame(0, Claim::where('is_estimate', true)->where('published', true)->count());
        $this->assertEqualsWithDelta(5000, $this->actingAs($u->fresh(), 'client')->postJson('/client/api/summary')->json('kpis.total'), 0.001);
    }

    public function test_publication_is_refused_when_actual_data_changed_after_calculation(): void
    {
        config(['portal.offline_strategies' => ['test' => TestOfflineStrategy::class]]);
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01'], [1000])));
        $adj = $this->adjustment(['strategy' => 'test']);
        OfflineAdjustments::calculate($adj);
        OfflineAdjustments::approve($adj->fresh(), 1);
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01', '2026-05-09'], [1000, 500]), 'replace'));
        $this->expectExceptionMessage('changed since the calculation');
        OfflineAdjustments::publish($adj->fresh(), 1);
    }

    // ------------------------------------------------------------------ admin-only adjusted workbook

    public function test_adjusted_workbook_preserves_original_layout_and_order_and_reconciles(): void
    {
        config(['portal.offline_strategies' => ['test' => TestOfflineStrategy::class]]);
        $dates = ['2026-05-03', '2026-06-01', '2026-05-01', '2026-05-02'];
        $path = $this->workbook($dates, [300, 999, 100, 200]);
        Importer::publish($this->stageMonths([1], $path));
        $adj = $this->adjustment(['strategy' => 'test', 'value' => 50]);
        OfflineAdjustments::calculate($adj);
        OfflineAdjustments::approve($adj->fresh(), 1);
        OfflineAdjustments::publish($adj->fresh(), 1);
        $estimates = Claim::where('is_estimate', true)->get();
        $this->assertSame(1, $estimates->whereNotNull('estimate_of_claim_id')->count());

        $e = AdjustedWorkbook::prepare($this->client->id, $this->policy->id, [1], 1);
        $this->assertTrue($e->reconciles);
        $this->assertEqualsWithDelta(600, (float) $e->actual_total, 0.001);
        $this->assertEqualsWithDelta(300, (float) $e->estimate_total, 0.001);
        $this->assertEqualsWithDelta(900, (float) $e->workbook_total, 0.001);
        $this->assertSame(1, $e->version);
        $this->assertSame($estimates->count() - 1, $e->added_rows);
        $this->assertStringStartsWith(AdjustedWorkbook::DIR.'/', $e->stored_path);

        $sheet = Reader::read(AdjustedWorkbook::path($e));
        $this->assertSame(array_merge(SyntheticWorkbooks::CONSUMPTION_HEADERS, ['OFFLINE ADDITION', 'FINAL ADJUSTED AMOUNT']), $sheet['headers'], 'original columns and order, then offline + final');
        $h = array_flip($sheet['headers']);
        $original = array_slice($sheet['rows'], 0, 3);
        $this->assertSame(['2026-05-03', '2026-05-01', '2026-05-02'], array_column($original, $h['CLAIM DATE']), 'original row order; month-2 line excluded');
        $sum = array_sum(array_map(fn ($r) => (float) $r[$h['AMOUNT PAID BY RISK CARRIER']], $sheet['rows']));
        $this->assertEqualsWithDelta(600, $sum, 0.001, 'the insurer amount column keeps the actual amounts');
        $this->assertEqualsWithDelta(900, array_sum(array_map(fn ($r) => (float) $r[$h['FINAL ADJUSTED AMOUNT']], $sheet['rows'])), 0.001);
        $this->assertEqualsWithDelta(300, array_sum(array_map(fn ($r) => (float) $r[$h['OFFLINE ADDITION']], $sheet['rows'])), 0.001);
        $this->assertSame(3 + $e->added_rows, count($sheet['rows']));

        // A second preparation is a new version; tampering with a stored workbook is detected.
        $e2 = AdjustedWorkbook::prepare($this->client->id, $this->policy->id, [1], 1);
        $this->assertSame(2, $e2->version);
        Storage::disk(Importer::DISK)->put($e2->stored_path, 'tampered');
        $this->expectException(RuntimeException::class);
        AdjustedWorkbook::path($e2);
    }

    public function test_client_users_can_never_reach_admin_exports_or_original_files(): void
    {
        Importer::publish($this->stageMonths([1], $this->workbook(['2026-05-01'], [100])));
        $e = AdjustedWorkbook::prepare($this->client->id, $this->policy->id, [1], 1);
        $u = $this->user();
        $this->actingAs($u->fresh(), 'client');
        $this->get('/admin/portal/periods/'.$this->policy->id.'/months')->assertRedirect();
        $this->get('/admin/portal/import-batches')->assertRedirect();
        $this->assertContains($this->get('/storage/'.$e->stored_path)->status(), [403, 404], 'private workbook never served');
        $this->assertSame(0, AdminExport::query()->where('client_id', '!=', $this->client->id)->count());
        foreach (['/client/api/exports', '/client/exports', '/client/api/workbook'] as $url) {
            $this->assertContains($this->post($url)->status(), [403, 404, 405], $url);
        }
    }
}

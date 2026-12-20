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
use App\Models\Portal\ValueMapping;
use App\Portal\AdjustedWorkbook;
use App\Portal\Catalog;
use App\Portal\ExceptionPool;
use App\Portal\FamilyLinker;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use App\Portal\Offline\OfflineAdjustments;
use App\Portal\Offline\ProportionalCapped;
use App\Portal\Spreadsheet\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Portal V4: canonical plans (annual individual limits) and regions with admin-approved mappings, Plan instead of
 * Class for clients, the zero-value page replaced by a dashboard count, and the future Offline engine (monthly
 * proportional split, service groups, out-of-service eligibility, annual limits with redistribution, rounding,
 * replacement / rollback, adjusted workbook). All data is synthetic.
 */
class ClientPortalV4Test extends TestCase
{
    use RefreshDatabase;

    protected Client $client;

    protected Period $policy;

    protected ImportBatch $batch;

    protected int $seq = 0;

    public const PLAN = ['A+' => 'Kazyon Plan A+ (150K)', 'A' => 'Kazyon Plan A (100K)', 'B+' => 'Kazyon Plan B+ (60K)', 'B' => 'Kazyon Plan B (60K)'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.enabled' => true, 'portal.demo_data' => false]);
        $this->travelTo('2026-12-20 10:00:00');
        InsuranceMonths::flush();
        Storage::fake(Importer::DISK);
        [$this->client, $this->policy] = $this->provision('kazyon', 'Kazyon');
        $this->batch = $this->batchFor($this->client, $this->policy);
    }

    /** @return array{0: Client, 1: Period} */
    protected function provision(string $slug, string $name): array
    {
        Artisan::call('portal:provision-client', ['slug' => $slug, 'name' => $name]);
        $client = Client::where('slug', $slug)->firstOrFail();
        $policy = Period::create(['client_id' => $client->id, 'name' => 'Medical policy 2026–2027', 'starts_on' => '2026-04-25', 'ends_on' => '2027-04-29']);

        return [$client, $policy];
    }

    protected function batchFor(Client $c, Period $p, string $type = 'consumption'): ImportBatch
    {
        return ImportBatch::query()->forceCreate(['client_id' => $c->id, 'period_id' => $p->id, 'type' => $type, 'status' => 'published',
            'import_mode' => 'incremental', 'months' => [1, 2, 3, 4, 5, 6], 'published_at' => now()]);
    }

    /** One synthetic actual line of person $k in insurance month $m. */
    protected function line(int $k, int $m, float $amount, array $over = [], ?Client $c = null): Claim
    {
        $start = collect($this->policy->months())->firstWhere('index', $m)['start'];

        return Claim::query()->forceCreate(array_merge([
            'client_id' => ($c ?? $this->client)->id, 'batch_id' => $this->batch->id, 'period_id' => $this->policy->id, 'published' => true,
            'month_index' => $m, 'claim_date' => date('Y-m-d', strtotime($start.' +3 days')), 'member_no' => 'M'.$k, 'staff_no' => 'S'.$k,
            'member_name' => 'TEST PERSON '.$k, 'relation' => 'PRINCIPAL', 'plan' => self::PLAN['B'], 'class' => 'A',
            'sub_category' => 'Prescription Medicine', 'amount' => $amount, 'row_hash' => sha1('l'.++$this->seq),
        ], $over));
    }

    protected function member(int $k, string $branch, string $plan = 'B', array $over = []): void
    {
        $mb = ImportBatch::query()->where('client_id', $this->client->id)->where('type', 'members')->first() ?? $this->batchFor($this->client, $this->policy, 'members');
        Member::query()->forceCreate(array_merge(['client_id' => $this->client->id, 'batch_id' => $mb->id, 'published' => true, 'member_no' => 'M'.$k,
            'staff_no' => 'S'.$k, 'name' => 'TEST PERSON '.$k, 'relation' => 'PRINCIPAL', 'plan' => self::PLAN[$plan] ?? $plan, 'class' => null,
            'branch' => $branch, 'status' => 'active', 'row_hash' => sha1('m'.++$this->seq)], $over));
    }

    protected function catalog(): Catalog
    {
        $c = Catalog::for($this->client->fresh());
        $c->applyPreset('kazyon', true);
        Catalog::refresh($this->client->id, 'test');

        return Catalog::for($this->client->fresh());
    }

    protected function user(string $role = 'client_admin', ?Client $client = null): ClientUser
    {
        return ClientUser::create(['client_id' => ($client ?? $this->client)->id, 'name' => 'U', 'email' => uniqid().'@example.com', 'password' => 'Test-password-2026', 'role' => $role]);
    }

    protected function api(ClientUser $u, string $endpoint, array $body = [])
    {
        return $this->actingAs($u->fresh(), 'client')->postJson('/client/api/'.$endpoint, $body);
    }

    protected function mapping(string $kind, string $raw): ?ValueMapping
    {
        return ValueMapping::query()->where('client_id', $this->client->id)->where('kind', $kind)->where('source_key', Catalog::key($raw))->first();
    }

    protected function adjustment(array $over = []): OfflineAdjustment
    {
        return OfflineAdjustment::create(array_merge(['client_id' => $this->client->id, 'period_id' => $this->policy->id, 'name' => 'Test',
            'months' => [7, 8], 'criteria' => ['service_groups' => ['Medication / Pharmacy']], 'method' => 'fixed', 'value' => 100,
            'strategy' => ProportionalCapped::KEY, 'status' => 'draft'], $over));
    }

    protected function estimates(?int $adj = null)
    {
        return Claim::query()->where('client_id', $this->client->id)->where('is_estimate', true)->where('published', true)
            ->when($adj, fn ($q) => $q->where('offline_adjustment_id', $adj));
    }

    // ------------------------------------------------------------------ 1. plan mapping (incl. ambiguous)

    public function test_plan_values_map_to_canonical_plans_and_ambiguous_values_need_review(): void
    {
        $this->line(1, 1, 10, ['plan' => self::PLAN['A+']]);
        $this->line(2, 1, 10, ['plan' => self::PLAN['A']]);
        $this->line(3, 1, 10, ['plan' => self::PLAN['B+']]);
        $this->line(4, 1, 10, ['plan' => self::PLAN['B']]);
        $this->line(5, 1, 10, ['plan' => 'kazyon   plan b+ (60K)']);        // harmless case / spacing variation
        $this->line(6, 1, 10, ['plan' => 'Kazyon B Starter (synthetic)']); // ambiguous: not an explicit plan tier
        $this->line(7, 1, 10, ['plan' => 'Kazyon Plan A (150K)']);       // written limit contradicts plan A
        $this->catalog();

        $codes = Claim::query()->where('client_id', $this->client->id)->orderBy('member_no')->pluck('plan_code', 'member_no')->all();
        $this->assertSame(['M1' => 'A+', 'M2' => 'A', 'M3' => 'B+', 'M4' => 'B', 'M5' => 'B+', 'M6' => null, 'M7' => null], $codes);
        $this->assertNotSame($codes['M1'], $codes['M2'], 'A+ is never equated with A');
        $this->assertSame('review', $this->mapping('plan', 'Kazyon B Starter (synthetic)')->status);
        $this->assertSame('review', $this->mapping('plan', 'Kazyon Plan A (150K)')->status);
        $this->assertSame('Plan A+', Claim::where('member_no', 'M1')->value('plan_label'));
        $this->assertSame('Kazyon B Starter (synthetic)', Claim::where('member_no', 'M6')->value('plan_label'), 'unmapped keeps the raw value');
        $this->assertSame(self::PLAN['A+'], Claim::where('member_no', 'M1')->value('plan'), 'raw value preserved');
        $this->assertEqualsWithDelta(70, (float) Claim::where('client_id', $this->client->id)->sum('amount'), 0.0001, 'amounts never change');

        // Admin approval applies to existing data immediately.
        $m = $this->mapping('plan', 'Kazyon B Starter (synthetic)');
        $m->update(['status' => 'approved', 'canonical' => 'B', 'origin' => 'admin']);
        Catalog::refresh($this->client->id);
        $this->assertSame('B', Claim::where('member_no', 'M6')->value('plan_code'));
        // Sync never overwrites an admin decision.
        Catalog::for($this->client->fresh())->sync();
        $this->assertSame('B', $m->fresh()->canonical);
        $this->assertSame('admin', $m->fresh()->origin);
    }

    // ------------------------------------------------------------------ 2. annual limits per plan

    public function test_annual_individual_limits_come_from_the_plan(): void
    {
        $c = $this->catalog();
        $this->assertSame([150000.0, 100000.0, 60000.0, 60000.0], array_column($c->plans(), 'limit'));
        $this->assertSame(['A+', 'A', 'B+', 'B'], array_column($c->plans(), 'code'));

        $this->line(1, 1, 59000, ['plan' => self::PLAN['B'], 'deletion_date' => '2026-09-01']);
        $this->line(2, 1, 59000, ['plan' => self::PLAN['A'], 'deletion_date' => '2026-09-01']);
        $this->line(1, 7, 100, ['plan' => self::PLAN['B'], 'deletion_date' => '2026-09-01']);
        $this->line(2, 7, 100, ['plan' => self::PLAN['A'], 'deletion_date' => '2026-09-01']);
        Catalog::refresh($this->client->id);
        $e = (new ProportionalCapped)->eligibility($a = $this->adjustment(['months' => [7]]), OfflineAdjustments::baseQuery($a));
        $this->assertEqualsWithDelta(900, $e['people']['M:M1']['headroom'], 0.001, 'Plan B: 60,000 − 59,100');
        $this->assertEqualsWithDelta(40900, $e['people']['M:M2']['headroom'], 0.001, 'Plan A: 100,000 − 59,100');
    }

    // ------------------------------------------------------------------ 3. region normalization

    public function test_region_variants_normalise_without_duplicates_and_unknowns_stay_unmapped(): void
    {
        $variants = ['Kazyon - Behira' => 'Behaira', 'KAZYON-BEHIRA' => 'Behaira', 'Kazyon – Behira' => 'Behaira', 'KAZYON-10th of Ramadan' => '10 Ramadan',
            'KAZYON-10_Ramadan' => '10 Ramadan', 'KAZYON-NEW GIZA' => 'New Giza', 'Kazyon-Old Giza' => 'Old Giza', 'KAZYON-HQ' => 'HQ', 'HQ' => 'HQ',
            'Kazyon - Assiut' => 'Assiut', 'KAZYON - SADAT' => 'Sadat', 'KAZYON HO' => 'HQ', 'Kazyon - Mars' => null];
        $k = 0;
        foreach ($variants as $raw => $_) {
            $this->member(++$k, $raw);
        }
        $this->catalog();
        $k = 0;
        foreach ($variants as $raw => $expected) {
            $this->assertSame($expected, Member::where('member_no', 'M'.++$k)->value('region'), $raw);
            $this->assertSame($raw, Member::where('member_no', 'M'.$k)->value('branch'), 'raw value preserved');
        }
        // V5: the client confirmed that HO means HQ, so HO is an approved alias (it was kept for review before).
        $this->assertSame('approved', $this->mapping('region', 'KAZYON HO')->status, 'HO = HQ (client-confirmed alias)');
        $this->assertSame('review', $this->mapping('region', 'Kazyon - Mars')->status, 'unknown regions are never guessed');
        $regions = Member::where('client_id', $this->client->id)->whereNotNull('region')->distinct()->orderBy('region')->pluck('region')->all();
        $this->assertSame(['10 Ramadan', 'Assiut', 'Behaira', 'HQ', 'New Giza', 'Old Giza', 'Sadat'], $regions, 'seven canonical regions, no duplicates');
        foreach ($regions as $r) {
            $this->assertContains($r, Catalog::for($this->client->fresh())->regions(), 'never an invented region');
        }
    }

    // ------------------------------------------------------------------ 4. region linkage, no double counting

    public function test_claims_link_to_regions_through_verified_identifiers_without_double_counting(): void
    {
        $this->client->update(['family_link' => 'staff_suffix']);
        $this->member(1, 'KAZYON-HQ');
        $this->member(2, 'Kazyon - Assiut');
        $this->member(3, 'Kazyon - Assiut');
        $this->member(3, 'KAZYON-HQ', 'B', ['staff_no' => 'S3x']);   // same membership number, two regions: ambiguous
        $this->line(1, 1, 100);
        $this->line(1, 2, 50);
        $this->line(2, 1, 30);
        $this->line(3, 1, 20);
        $this->line(9, 1, 7, ['member_no' => 'M9', 'staff_no' => 'S1-1', 'relation' => 'CHILD']); // dependant not in the list
        $this->line(8, 1, 5);                                       // nobody in the list
        FamilyLinker::rebuild($this->client->id);
        $this->catalog();

        $claims = fn () => Claim::query()->where('client_id', $this->client->id)->where('published', true);
        $this->assertSame('HQ', $claims()->where('member_no', 'M1')->value('region'));
        $this->assertSame('member', $claims()->where('member_no', 'M1')->value('region_source'));
        $this->assertSame('Assiut', $claims()->where('member_no', 'M2')->value('region'));
        $this->assertNull($claims()->where('member_no', 'M3')->value('region'), 'ambiguous membership number stays unmapped');
        $this->assertSame('HQ', $claims()->where('member_no', 'M9')->value('region'), 'verified family (staff suffix) carries the principal\'s region');
        $this->assertSame('family', $claims()->where('member_no', 'M9')->value('region_source'));
        $this->assertNull($claims()->where('member_no', 'M8')->value('region'));

        $s = Catalog::for($this->client->fresh())->summary();
        $this->assertSame(212.0, $s['claims']['amount']);
        $this->assertEqualsWithDelta($s['claims']['amount'], array_sum(array_column($s['claims']['by_region'], 'amount')) + 25, 0.001, 'region totals + unlinked = total');
        $this->assertSame(2, $s['claims']['region_unlinked']);

        $u = $this->user();
        $ov = $this->api($u, 'overview')->assertOk();
        $this->assertEqualsWithDelta(212, $ov->json('kpis.total'), 0.001);
        $regions = collect($ov->json('regions.items'))->pluck('total', 'label')->all();
        $this->assertEqualsWithDelta(157, $regions['HQ'], 0.001);
        $this->assertEqualsWithDelta(30, $regions['Assiut'], 0.001);
        $this->assertEqualsWithDelta(187 / 212 * 100, $ov->json('regions.coverage.share'), 0.1);
        $this->assertEqualsWithDelta(30, $this->api($u, 'summary', ['region' => 'Assiut'])->json('kpis.total'), 0.001, 'region filter');
    }

    // ------------------------------------------------------------------ 5 + 6. zero-value page removed, count on the dashboard

    public function test_zero_value_page_is_removed_and_the_dashboard_shows_a_neutral_count(): void
    {
        $this->line(1, 1, 100);
        $this->line(2, 1, 0);
        $this->line(3, 1, 0);
        $u = $this->user();
        $this->actingAs($u->fresh(), 'client')->get('/client/zero-value')->assertRedirect('/client/dashboard');
        $this->api($u, 'zero')->assertNotFound();
        $page = $this->actingAs($u->fresh(), 'client')->get('/client/dashboard')->assertOk();
        $page->assertSee('Zero-value transactions')->assertSee('not part of any total')->assertDontSee('/client/zero-value')
            ->assertDontSee('rejected')->assertDontSee('reviewed separately');
        $this->actingAs($u->fresh(), 'client')->get('/client/analysis')->assertOk()->assertDontSee('/client/zero-value');
        $k = $this->api($u, 'overview')->json('kpis');
        $this->assertSame(2, $k['zero_lines']);
        $this->assertEqualsWithDelta(100, $k['total'], 0.001, 'zero lines never change monetary totals');
        $this->assertSame(1, $k['paid_lines']);
        $this->assertSame(3, Claim::where('client_id', $this->client->id)->count(), 'zero-value lines are preserved internally');
        $this->actingAs($u->fresh(), 'client')->get('/client/locale/ar');
        $this->actingAs($u->fresh(), 'client')->withSession(['portal_locale' => 'ar'])->get('/client/dashboard')->assertOk();
    }

    // ------------------------------------------------------------------ 7. monthly proportional distribution

    public function test_offline_total_is_split_by_month_in_proportion_to_actual_consumption(): void
    {
        $this->catalog();
        foreach ([1, 2, 3] as $k) {
            $this->line($k, 7, 100, ['deletion_date' => '2026-11-01']);  // month 7: 300 actual
        }
        $this->line(4, 8, 100, ['deletion_date' => '2026-11-01']);      // month 8: 100 actual
        $this->line(5, 8, 0.0001 + 0, ['amount' => 0]);                 // zero line: never a weight
        Catalog::refresh($this->client->id);
        $calc = OfflineAdjustments::calculate($this->adjustment(['value' => 100])->fresh());
        $months = collect($calc['report']['months'])->keyBy('month');
        $this->assertSame(75.0, (float) $months[7]['target']);
        $this->assertSame(25.0, (float) $months[8]['target']);
        $this->assertSame(100.0, (float) $calc['total']);
        $this->assertFalse($calc['blocked']);

        // Percentage = share of the actual consumption of the selected months.
        $adj = $this->adjustment(['method' => 'percentage', 'value' => 10]);
        $p = OfflineAdjustments::preview($adj);
        $this->assertEqualsWithDelta(400, $p['percentage_base'], 0.001);
        $this->assertEqualsWithDelta(40, $p['intended_impact'], 0.001);
    }

    // ------------------------------------------------------------------ 8. service-level allocation

    public function test_only_lines_in_the_selected_service_groups_receive_an_allocation(): void
    {
        $this->line(1, 7, 100, ['deletion_date' => '2026-11-01', 'sub_category' => 'Prescription Medicine']);
        $this->line(1, 7, 300, ['deletion_date' => '2026-11-01', 'sub_category' => 'Dental']);
        $this->line(2, 7, 100, ['deletion_date' => '2026-11-01', 'sub_category' => 'Laboratory']);
        $this->catalog();
        $this->assertSame('Medication / Pharmacy', $this->mapping('service', 'Prescription Medicine')->canonical);
        $this->assertSame('review', $this->mapping('service', 'Dental')->status, 'unrelated / ambiguous services are never auto-mapped');

        $adj = $this->adjustment(['months' => [7], 'value' => 50]);
        $calc = OfflineAdjustments::calculate($adj->fresh());
        $this->assertSame(['Prescription Medicine' => 50.0], array_map('floatval', $calc['by_sub_category']));
        OfflineAdjustments::approve($adj->fresh(), 1);
        OfflineAdjustments::publish($adj->fresh(), 1);
        $this->assertSame(0, $this->estimates()->where('sub_category', 'Dental')->count());
        $src = $this->estimates()->first();
        $this->assertEquals(Claim::where('sub_category', 'Prescription Medicine')->where('is_estimate', false)->value('id'), $src->estimate_of_claim_id, 'auditable link to the source line');
        $this->assertEquals(7, $src->month_index);
        $this->assertSame('M1', $src->member_no);

        // Changing the groups changes future adjustments only.
        $adj2 = $this->adjustment(['months' => [7], 'value' => 20, 'criteria' => ['service_groups' => ['Laboratory Tests'], 'replaces' => $adj->id]]);
        $calc2 = OfflineAdjustments::calculate($adj2->fresh());
        $this->assertSame(['Laboratory' => 20.0], array_map('floatval', $calc2['by_sub_category']));
        $this->assertSame(1, $this->estimates($adj->id)->count(), 'the published adjustment is untouched by a calculation');
    }

    // ------------------------------------------------------------------ 9. deletion-date eligibility

    public function test_eligibility_requires_one_verified_deletion_date_by_the_end_of_the_months(): void
    {
        $this->line(1, 7, 100, ['deletion_date' => '2026-11-10']);                      // eligible (month 7 ends 24 Nov)
        $this->line(2, 7, 100);                                                          // in service
        $this->line(3, 7, 100, ['deletion_date' => '2027-01-05']);                       // deleted after the months
        $this->line(4, 7, 100, ['deletion_date' => '2026-10-01']);
        $this->line(4, 6, 100, ['deletion_date' => '2026-10-02']);                       // inconsistent dates
        $this->catalog();
        $adj = $this->adjustment(['months' => [7], 'value' => 10]);
        $p = OfflineAdjustments::preview($adj);
        $this->assertSame(1, $p['eligibility']['counts']['eligible']);
        $this->assertSame(1, $p['eligibility']['counts']['no_deletion_date']);
        $this->assertSame(1, $p['eligibility']['counts']['deleted_later']);
        $this->assertSame(1, $p['eligibility']['counts']['inconsistent_dates']);
        $calc = OfflineAdjustments::calculate($adj->fresh());
        $this->assertSame(1, $calc['members']);
        $this->assertSame(10.0, (float) $calc['total']);

        // Deletion date is internal: never in a client payload or page, and deleted employees stay searchable.
        $this->client->update(['member_level_access' => true]);
        $u = $this->user();
        foreach (['overview', 'summary'] as $ep) {
            $this->assertStringNotContainsString('deletion', $this->api($u, $ep)->getContent());
        }
        $this->assertCount(1, $this->api($u, 'people', ['q' => 'S1'])->json('items'));
        $this->assertStringNotContainsString('2026-11-10', $this->api($u, 'person', ['ref' => $this->api($u, 'people', ['q' => 'S1'])->json('items.0.ref')])->getContent());
    }

    // ------------------------------------------------------------------ 10. headroom and over-limit history

    public function test_people_at_or_over_their_limit_get_nothing_and_history_is_preserved(): void
    {
        $this->line(1, 1, 61000, ['deletion_date' => '2026-11-01']);   // Plan B 60,000: already over (preserved)
        $this->line(1, 7, 100, ['deletion_date' => '2026-11-01']);
        $this->line(2, 7, 100, ['deletion_date' => '2026-11-01']);
        $this->catalog();
        $adj = $this->adjustment(['months' => [7], 'value' => 30]);
        $calc = OfflineAdjustments::calculate($adj->fresh());
        $people = collect($calc['report']['people'])->keyBy('key');
        $this->assertSame('at_limit', $people['M:M1']['reason']);
        $this->assertSame(0.0, (float) $people['M:M1']['allocated']);
        $this->assertSame(30.0, (float) $people['M:M2']['allocated'], 'the share goes to people with capacity');
        $this->assertEqualsWithDelta(61100, (float) Claim::where('member_no', 'M1')->where('is_estimate', false)->sum('amount'), 0.001, 'over-limit actual consumption untouched');
        $pool = ExceptionPool::report($this->policy->fresh());
        $this->assertSame(1, $pool['over_limit_people']);
        $this->assertEqualsWithDelta(1100, $pool['over_limit_excess'], 0.001);
    }

    // ------------------------------------------------------------------ 11. redistribution and insufficient headroom

    public function test_capped_amounts_are_redistributed_and_a_shortfall_blocks_publication(): void
    {
        $this->line(1, 7, 59990, ['deletion_date' => '2026-11-01']);   // headroom 10
        $this->line(2, 7, 10, ['deletion_date' => '2026-11-01']);      // headroom 59,990
        $this->catalog();
        $calc = OfflineAdjustments::calculate($this->adjustment(['months' => [7], 'value' => 1000])->fresh());
        $people = collect($calc['report']['people'])->keyBy('key');
        $this->assertSame(10.0, (float) $people['M:M1']['allocated'], 'capped at the limit');
        $this->assertSame(990.0, (float) $people['M:M2']['allocated'], 'remainder redistributed');
        $this->assertSame(1, $calc['report']['capped_people']);

        $adj = $this->adjustment(['months' => [7], 'value' => 70000]);
        $calc = OfflineAdjustments::calculate($adj->fresh());
        $this->assertTrue($calc['blocked']);
        $this->assertEqualsWithDelta(10000, $calc['unallocated'], 0.001, '70,000 − total headroom 60,000');
        $this->expectException(RuntimeException::class);
        OfflineAdjustments::approve($adj->fresh(), 1);
    }

    // ------------------------------------------------------------------ 12. rounding and reconciliation

    public function test_cents_reconcile_exactly_and_never_exceed_a_limit(): void
    {
        $this->assertSame([34, 33, 33], array_values(ProportionalCapped::apportion(100, [1, 1, 1])), 'deterministic largest remainder');
        $this->assertSame(['a' => 5, 'b' => 95], ProportionalCapped::waterFill(100, ['a' => 1, 'b' => 1], ['a' => 5, 'b' => 1000]));
        foreach ([1, 2, 3, 4, 5, 6, 7] as $k) {
            $this->line($k, 7, 33.33 * $k, ['deletion_date' => '2026-11-01']);
            $this->line($k, 8, 7.77 * $k, ['deletion_date' => '2026-11-01']);
        }
        $this->line(8, 7, 59999.99, ['deletion_date' => '2026-11-01']); // headroom 0.01
        $this->catalog();
        $adj = $this->adjustment(['value' => 1234.57]);
        $calc = OfflineAdjustments::calculate($adj->fresh());
        $this->assertSame(1234.57, round((float) $calc['total'], 2));
        $this->assertSame(0.0, (float) $calc['unallocated']);
        $sum = 0;
        foreach ($calc['report']['months'] as $m) {
            $sum += (int) round($m['allocated'] * 100);
        }
        $this->assertSame(123457, $sum);
        $p8 = collect($calc['report']['people'])->firstWhere('key', 'M:M8');
        $this->assertLessThanOrEqual(0.01, $p8['allocated'], 'rounding never pushes anyone over the limit');
        OfflineAdjustments::approve($adj->fresh(), 1);
        OfflineAdjustments::publish($adj->fresh(), 1);
        $this->assertSame(123457, (int) round(((float) $this->estimates()->sum('amount')) * 100));
        foreach ($this->estimates()->get() as $e) {
            $this->assertSame(round((float) $e->amount, 2), (float) $e->amount, 'whole cents');
        }
        $this->assertSame(0, ExceptionPool::report($this->policy->fresh())['estimates_over_limit']);
    }

    // ------------------------------------------------------------------ 13. future period replacement and rollback

    public function test_adjustments_replace_and_roll_back_and_never_touch_prepared_months(): void
    {
        foreach ([1, 2] as $k) {
            $this->line($k, 7, 100, ['deletion_date' => '2026-11-01']);
        }
        $this->line(3, 1, 120, ['amount_original' => 100, 'amount_offline' => 20]); // month 1: prepared workbook (already includes Offline)
        $this->catalog();
        $actual = (float) Claim::where('is_estimate', false)->sum('amount');

        try {
            OfflineAdjustments::preview($this->adjustment(['months' => [1]]));
            $this->fail('Prepared months already include their Offline addition');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('prepared workbook', $e->getMessage());
        }

        $a1 = $this->adjustment(['months' => [7], 'value' => 50]);
        OfflineAdjustments::calculate($a1->fresh());
        OfflineAdjustments::approve($a1->fresh(), 1);
        OfflineAdjustments::publish($a1->fresh(), 1);
        $this->assertEqualsWithDelta(50, (float) $this->estimates()->sum('amount'), 0.001);

        try {
            OfflineAdjustments::preview($this->adjustment(['months' => [7], 'value' => 10]));
            $this->fail('A second adjustment on the same months must name what it replaces');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Replaces', $e->getMessage());
        }

        $a2 = $this->adjustment(['months' => [7], 'value' => 80, 'criteria' => ['service_groups' => ['Medication / Pharmacy'], 'replaces' => $a1->id]]);
        OfflineAdjustments::calculate($a2->fresh());
        OfflineAdjustments::approve($a2->fresh(), 1);
        OfflineAdjustments::publish($a2->fresh(), 1);
        $this->assertSame('unpublished', $a1->fresh()->status);
        $this->assertEqualsWithDelta(80, (float) $this->estimates()->sum('amount'), 0.001, 'replaced, never added twice');

        OfflineAdjustments::unpublish($a2->fresh());
        $this->assertEqualsWithDelta(0, (float) $this->estimates()->sum('amount'), 0.001, 'reversed');
        $this->assertEqualsWithDelta($actual, (float) Claim::where('is_estimate', false)->sum('amount'), 0.0001, 'actual claims never change');
        $this->assertEqualsWithDelta(120, (float) Claim::where('member_no', 'M3')->value('amount'), 0.0001, 'prepared final amount untouched');
    }

    // ------------------------------------------------------------------ 14. admin adjusted workbook

    public function test_admin_adjusted_workbook_shows_original_offline_and_final_columns(): void
    {
        foreach ([1, 2] as $k) {
            $this->line($k, 7, 100, ['deletion_date' => '2026-11-01']);
        }
        $this->catalog();
        $adj = $this->adjustment(['months' => [7], 'value' => 30]);
        OfflineAdjustments::calculate($adj->fresh());
        OfflineAdjustments::approve($adj->fresh(), 1);
        OfflineAdjustments::publish($adj->fresh(), 1);
        $export = AdjustedWorkbook::prepare($this->client->id, $this->policy->id, [7], 1);
        $this->assertTrue($export->reconciles);
        $this->assertEqualsWithDelta(230, (float) $export->workbook_total, 0.001);
        $sheet = Reader::read(AdjustedWorkbook::path($export));
        $h = array_flip($sheet['headers']);
        $this->assertArrayHasKey('OFFLINE ADDITION', $h);
        $this->assertArrayHasKey('FINAL ADJUSTED AMOUNT', $h);
        $off = array_sum(array_map(fn ($r) => (float) $r[$h['OFFLINE ADDITION']], $sheet['rows']));
        $fin = array_sum(array_map(fn ($r) => (float) $r[$h['FINAL ADJUSTED AMOUNT']], $sheet['rows']));
        $this->assertEqualsWithDelta(30, $off, 0.001);
        $this->assertEqualsWithDelta(230, $fin, 0.001);
        $this->assertSame(2, count($sheet['rows']), 'estimates are attached to their source lines, not extra claims');
        $this->assertSame(1, AdminExport::count());
    }

    // ------------------------------------------------------------------ 15. client field visibility

    public function test_clients_see_plan_and_region_but_never_class_offline_or_internal_fields(): void
    {
        $this->client->update(['member_level_access' => true, 'field_access' => ['consumption' => ['class' => ['visible' => true, 'filterable' => true, 'detail' => true]]]]);
        $this->member(1, 'KAZYON-HQ', 'A+');
        $this->line(1, 7, 100, ['plan' => self::PLAN['A+'], 'class' => 'ZZCLASS', 'deletion_date' => '2026-11-01']);
        $this->line(2, 7, 0, ['class' => 'ZZCLASS']);
        $this->catalog();
        $adj = $this->adjustment(['months' => [7], 'value' => 10]);
        OfflineAdjustments::calculate($adj->fresh());
        OfflineAdjustments::approve($adj->fresh(), 1);
        OfflineAdjustments::publish($adj->fresh(), 1);

        $u = $this->user();
        $ov = $this->api($u, 'overview')->assertOk();
        $this->assertSame(['Plan A+', 'Plan B'], collect($ov->json('plans.items'))->pluck('label')->sort()->values()->all());
        $this->assertEqualsWithDelta(110, $ov->json('kpis.total'), 0.001, 'one final figure (actual + estimates)');
        $ref = $this->api($u, 'people', ['q' => 'S1'])->json('items.0.ref');
        $bodies = [$ov->getContent(), $this->api($u, 'summary', ['class' => 'ZZCLASS'])->getContent(), $this->actingAs($u->fresh(), 'client')->getJson('/client/api/options')->getContent(),
            $this->api($u, 'person', ['ref' => $ref])->getContent(), $this->api($u, 'person/claims', ['ref' => $ref])->getContent(),
            $this->api($u, 'members')->getContent()];
        foreach (['dashboard', 'analysis', 'active-members'] as $page) {
            $bodies[] = $this->actingAs($u->fresh(), 'client')->get('/client/'.$page)->assertOk()->getContent();
        }
        foreach ($bodies as $i => $b) {
            $b = str_replace('wire\\:offline', '', $b); // Livewire's injected framework CSS, not data
            $b = str_replace('member_deletion', '', $b); // V5 "Member deletion" service-request type (a request, never a member status)
            // V5.1: the owner-approved estimated-addition notice and its yes/no flag are deliberate; nothing else may mention it.
            $b = preg_replace('/"estimated":(true|false)/', '', $b);
            foreach (['en', 'ar'] as $loc) {
                foreach ((array) __('portal.est', [], $loc) as $text) {
                    $b = str_replace([$text, trim(json_encode($text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), '"')], '', $b);
                }
            }
            foreach (['ZZCLASS', 'Insurance class', 'amount_original', 'amount_offline', 'offline', 'Offline', 'estimate', 'deletion', '2026-11-01',
                'plan_code', 'region_source', 'Kazyon Plan', 'proportional', 'service_groups', 'is_estimate', 'insurer-confirmed'] as $needle) {
                $this->assertStringNotContainsString($needle, $b, "body $i leaks '$needle'");
            }
        }
        $this->assertEqualsWithDelta(110, $this->api($u, 'summary', ['class' => 'ZZCLASS'])->json('kpis.total'), 0.001, 'class is not a client filter');
        $this->assertContains('Region', array_values(__('portal.member_cols')));
        $this->assertNotContains('Class', array_values(__('portal.member_cols')));
    }

    // ------------------------------------------------------------------ 16. employee & family view

    public function test_employee_and_family_views_show_canonical_plan_and_region(): void
    {
        $this->client->update(['member_level_access' => true, 'family_link' => 'staff_suffix']);
        $this->member(1, 'KAZYON-NEW GIZA', 'B+');
        $this->line(1, 1, 100, ['plan' => self::PLAN['B+'], 'deletion_date' => '2026-06-01']);
        $this->line(9, 1, 40, ['plan' => self::PLAN['B+'], 'staff_no' => 'S1-1', 'relation' => 'SPOUSE']);
        FamilyLinker::rebuild($this->client->id);
        $this->catalog();
        $u = $this->user();
        $ref = $this->api($u, 'people', ['q' => 'TEST PERSON 1'])->json('items.0.ref');
        $p = $this->api($u, 'person', ['ref' => $ref])->assertOk();
        $this->assertSame('Plan B+', $p->json('profile.plan'));
        $this->assertSame('New Giza', $p->json('profile.region'));
        $this->assertArrayNotHasKey('class', $p->json('profile'));
        $this->assertEqualsWithDelta(140, $p->json('family.total'), 0.001);
        $fam = $this->api($u, 'families')->assertOk();
        $this->assertSame(1, $fam->json('total'));
        $claims = $this->api($u, 'person/claims', ['ref' => $ref])->json();
        $this->assertSame('Plan B+', $claims['data'][0]['plan']);
    }

    // ------------------------------------------------------------------ 17. tenant isolation

    public function test_catalogs_and_mappings_are_isolated_per_client(): void
    {
        [$other, $otherPolicy] = $this->provision('other-co', 'Other Co');
        $this->member(1, 'KAZYON-HQ');
        $this->line(1, 1, 100);
        $this->catalog();
        $ob = $this->batchFor($other, $otherPolicy);
        Claim::query()->forceCreate(['client_id' => $other->id, 'batch_id' => $ob->id, 'period_id' => $otherPolicy->id, 'published' => true, 'month_index' => 1,
            'claim_date' => '2026-05-01', 'member_no' => 'M1', 'staff_no' => 'S1', 'plan' => self::PLAN['B'], 'amount' => 999, 'row_hash' => sha1('o')]);
        Catalog::refresh($other->id);
        $this->assertNull(Claim::where('client_id', $other->id)->value('plan_code'), 'another client has no catalog: nothing mapped');
        $this->assertNull(Claim::where('client_id', $other->id)->value('region'), 'never linked to another client\'s members');
        $this->assertSame(self::PLAN['B'], Claim::where('client_id', $other->id)->value('plan_label'));
        $this->assertSame(0, ValueMapping::where('client_id', $other->id)->count());
        $ou = $this->user('client_admin', $other);
        $body = $this->api($ou, 'overview')->getContent();
        $this->assertStringNotContainsString('HQ', $body);
        $this->assertEqualsWithDelta(999, $this->api($ou, 'overview')->json('kpis.total'), 0.001);
        $this->assertEqualsWithDelta(100, $this->api($this->user(), 'overview')->json('kpis.total'), 0.001);
    }

    // ------------------------------------------------------------------ 18. client export restrictions

    public function test_only_the_active_members_export_exists_with_plan_and_region(): void
    {
        $this->member(1, 'KAZYON-HQ', 'A');
        $this->member(2, 'KAZYON HO', 'B');
        $this->line(1, 1, 100);
        $this->catalog();
        $admin = $this->user('client_admin');
        $res = $this->actingAs($admin->fresh(), 'client')->post('/client/active-members/export', ['region' => 'HQ'])->assertOk();
        $copy = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        copy($res->baseResponse->getFile()->getPathname(), $copy);
        $sheet = Reader::read($copy);
        @unlink($copy);
        $this->assertContains('Plan', $sheet['headers']);
        $this->assertContains('Region', $sheet['headers']);
        $this->assertNotContains('Class', $sheet['headers']);
        $this->assertCount(2, $sheet['rows'], 'region filter (canonical; HO = HQ since V5)');
        $this->assertStringContainsString('Plan A', json_encode($sheet['rows']));
        $this->assertStringNotContainsString('Kazyon Plan', json_encode($sheet['rows']));

        foreach (['/client/api/export', '/client/export', '/client/analysis/export', '/client/api/zero'] as $url) {
            $this->actingAs($admin->fresh(), 'client')->post($url)->assertNotFound();
        }
        $this->actingAs($this->user('analyst')->fresh(), 'client')->post('/client/active-members/export')->assertForbidden();
        $this->actingAs($admin->fresh(), 'client')->get('/client/dashboard')->assertDontSee('exports disabled')->assertDontSee('cannot be exported');
    }

    // ------------------------------------------------------------------ 19. EN / AR labels

    public function test_new_labels_exist_in_english_and_arabic(): void
    {
        foreach (['en', 'ar'] as $l) {
            app()->setLocale($l);
            foreach (['portal.exec.zero_lines', 'portal.exec.zero_lines_sub', 'portal.exec.regions', 'portal.exec.region_coverage', 'portal.f.region', 'portal.col.region',
                'portal.member_cols.region', 'portal.an.charts.region', 'portal.exec.zero_inline'] as $key) {
                $this->assertNotSame($key, __($key), "$l: $key");
            }
            $this->assertArrayNotHasKey('zero', __('portal.nav'));
            $this->assertArrayNotHasKey('class', __('portal.f'));
        }
        app()->setLocale('en');
    }

    // ------------------------------------------------------------------ baseline protection on upgrade

    public function test_catalog_rebuild_never_changes_amounts_counts_or_months(): void
    {
        foreach (range(1, 30) as $k) {
            $this->line($k, 1 + $k % 6, $k * 10.1234, ['plan' => array_values(self::PLAN)[$k % 4], 'amount_original' => $k * 10, 'amount_offline' => $k * 0.1234]);
        }
        $this->line(31, 1, 0);
        $before = Claim::query()->orderBy('id')->get(['id', 'amount', 'amount_original', 'amount_offline', 'month_index', 'published', 'plan', 'class'])->toArray();
        $this->catalog();
        Catalog::refresh($this->client->id);
        $after = Claim::query()->orderBy('id')->get(['id', 'amount', 'amount_original', 'amount_offline', 'month_index', 'published', 'plan', 'class'])->toArray();
        $this->assertSame($before, $after);
        $this->assertSame(0, Claim::where('is_estimate', true)->count(), 'no Offline run happens on its own');
    }
}

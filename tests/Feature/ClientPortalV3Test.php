<?php

namespace Tests\Feature;

use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Period;
use App\Portal\FamilyLinker;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use App\Portal\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SyntheticWorkbooks;
use Tests\TestCase;

/**
 * Portal V3: executive overview, person search, family view, zero-value transactions and employee-status privacy.
 * Every status (active, deleted, ...) stays searchable and inside all totals, but the status itself never reaches a client.
 * All data is synthetic.
 */
class ClientPortalV3Test extends TestCase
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
        [$this->client, $this->policy] = $this->provision('kazyon', 'Kazyon');
    }

    /** @return array{0: Client, 1: Period} */
    protected function provision(string $slug, string $name): array
    {
        Artisan::call('portal:provision-client', ['slug' => $slug, 'name' => $name]);
        $client = Client::where('slug', $slug)->firstOrFail();
        $policy = Period::create(['client_id' => $client->id, 'name' => 'Medical policy 2026–2027', 'starts_on' => '2026-04-25', 'ends_on' => '2027-04-24']);

        return [$client, $policy];
    }

    protected function user(string $role = 'client_admin', ?Client $client = null): ClientUser
    {
        return ClientUser::create(['client_id' => ($client ?? $this->client)->id, 'name' => 'U', 'email' => uniqid().'@example.com', 'password' => 'Test-password-2026', 'role' => $role]);
    }

    /**
     * Publishes a synthetic insurer-layout workbook for month 1. Each row is [amount, overrides by header].
     * Row k belongs to synthetic person k: member 90000k, staff 500k, name "TEST PERSON k".
     */
    protected function publish(array $rows, ?Client $client = null, ?Period $policy = null): void
    {
        $client ??= $this->client;
        $policy ??= $this->policy;
        $data = SyntheticWorkbooks::consumptionRows(count($rows));
        $h = array_flip(SyntheticWorkbooks::CONSUMPTION_HEADERS);
        foreach ($rows as $i => [$amount, $over]) {
            $data['rows'][$i][$h['CLAIM DATE']] = $over['CLAIM DATE'] ?? '2026-05-0'.(1 + $i % 9);
            $data['rows'][$i][$h['AMOUNT PAID BY RISK CARRIER']] = $amount;
            foreach ($over as $k => $val) {
                $data['rows'][$i][$h[$k]] = $val;
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'v3').'.xlsx';
        XlsxWriter::write($tmp, 'Sheet1', SyntheticWorkbooks::CONSUMPTION_HEADERS, $data['rows']);
        $path = Importer::DIR.'/'.uniqid().'.xlsx';
        Storage::disk(Importer::DISK)->put($path, file_get_contents($tmp));
        @unlink($tmp);
        $span = InsuranceMonths::span($policy->months(), [1]);
        Importer::publish(Importer::stage(ImportBatch::create(['client_id' => $client->id, 'period_id' => $policy->id, 'type' => 'consumption',
            'status' => 'staged', 'stored_path' => $path, 'original_name' => 'insurer-'.uniqid().'.xlsx', 'import_mode' => 'incremental', 'months' => [1],
            'file_sha256' => hash('sha256', Storage::disk(Importer::DISK)->get($path)),
            'reporting_start' => $span['start'], 'reporting_end' => $span['end'], 'data_through' => $span['end']])));
    }

    protected function api(ClientUser $u, string $endpoint, array $body = [])
    {
        return $this->actingAs($u->fresh(), 'client')->postJson('/client/api/'.$endpoint, $body);
    }

    /** Fails when any status / deletion information appears anywhere in a client payload. */
    protected function assertNoStatus(string $json, string $where): void
    {
        foreach (['member_status', 'deletion', 'deleted', 'DELETED', 'status_reason', 'endorsement', 'claim_status', 'inactive', 'out of service'] as $needle) {
            $this->assertStringNotContainsString($needle, $json, "$where leaks '$needle'");
        }
    }

    public function test_every_status_is_searchable_and_counted_but_never_shown_to_clients(): void
    {
        $this->client->update(['member_level_access' => true]);
        $this->publish([
            [100, []],
            [40, ['ADHERENT DELETION DATE' => '2026-06-30']],  // a deleted employee: still a real cost, still searchable
            [60, ['ADHERENT DELETION DATE' => '2026-07-15']],
        ]);
        $this->assertSame(2, Claim::where('client_id', $this->client->id)->where('member_status', 'deleted')->count(), 'admin keeps the status internally');
        // Even if an admin tried to make the status visible, it stays private.
        $this->client->update(['field_access' => ['consumption' => ['member_status' => ['visible' => true, 'searchable' => true, 'filterable' => true, 'detail' => true]]]]);
        $u = $this->user('client_admin');

        $ov = $this->api($u, 'overview')->assertOk();
        $this->assertEqualsWithDelta(200, $ov->json('kpis.total'), 0.001, 'deleted employees stay in totals');
        $this->assertSame(3, $ov->json('kpis.claimants'));
        $this->assertNoStatus($ov->getContent(), 'overview');

        $sum = $this->api($u, 'summary', ['member_status' => 'deleted'])->assertOk();
        $this->assertEqualsWithDelta(200, $sum->json('kpis.total'), 0.001, 'status cannot be used as a filter');
        $this->assertNoStatus($sum->getContent(), 'summary');
        $opts = $this->actingAs($u->fresh(), 'client')->getJson('/client/api/options')->assertOk();
        $this->assertNotContains('member_status', $opts->json('filterable'));
        $this->assertNoStatus($opts->getContent(), 'options');

        $search = $this->api($u, 'people', ['q' => '5001'])->assertOk();
        $this->assertCount(1, $search->json('items'), 'a deleted employee is found by staff number');
        $this->assertNoStatus($search->getContent(), 'search');
        $ref = $search->json('items.0.ref');
        $this->assertNotEmpty($this->api($u, 'people', ['q' => 'TEST PERSON 2'])->json('items'), 'and by name');

        $person = $this->api($u, 'person', ['ref' => $ref])->assertOk();
        $this->assertEqualsWithDelta(40, $person->json('kpis.total'), 0.001);
        $this->assertNoStatus($person->getContent(), 'person');
        $claims = $this->api($u, 'person/claims', ['ref' => $ref])->assertOk();
        $this->assertSame(1, $claims->json('total'));
        $this->assertNoStatus($claims->getContent(), 'claims');

        foreach (['/client/dashboard', '/client/analysis', '/client/active-members'] as $page) {
            $html = $this->actingAs($u->fresh(), 'client')->get($page)->assertOk()->getContent();
            $this->assertStringNotContainsString('member_status', $html, $page);
            $this->assertStringNotContainsString(__('portal.member_cols.status'), $html, $page);
        }
    }

    public function test_zero_value_lines_are_separated_and_never_inflate_totals(): void
    {
        $this->client->update(['member_level_access' => true]);
        $this->publish([[100, []], [0, []], [0, []], [50, []], [0, ['INDIVIDUAL#' => '900000', 'STAFF#' => '5000', 'INDIVIDUAL NAME' => 'TEST PERSON 0']]]);
        $u = $this->user('analyst');

        $k = $this->api($u, 'overview')->assertOk()->json('kpis');
        $this->assertEqualsWithDelta(150, $k['total'], 0.001);
        $this->assertSame(2, $k['paid_lines'], 'zero-value lines are not paid transactions');
        $this->assertSame(3, $k['zero_lines']);
        $this->assertSame(2, $k['claimants'], 'people with only zero-value lines are not claimants');
        $this->assertEqualsWithDelta(75, $k['avg_line'], 0.001);

        // V4: no client listing of zero-value records (the page and its API are gone; the count stays on the dashboard).
        $this->api($u, 'zero')->assertNotFound();
        $this->actingAs($u->fresh(), 'client')->get('/client/zero-value')->assertRedirect('/client/dashboard');
        $this->actingAs($u->fresh(), 'client')->get('/client/dashboard')->assertOk()->assertSee('Zero-value transactions')
            ->assertDontSee('rejected')->assertDontSee('client/zero-value');

        $ref = $this->api($u, 'people', ['q' => '5000'])->json('items.0.ref');
        $paid = $this->api($u, 'person/claims', ['ref' => $ref, 'kind' => 'zero'])->assertOk();
        $this->assertSame(1, $paid->json('total'), 'a "zero" request still only lists paid records');
        $this->assertNotEquals(0.0, (float) $paid->json('data.0.amount'));
        foreach (['claim_no', 'claim_ref', 'batch_id', 'row_hash', 'icd', 'id'] as $key) {
            $this->assertArrayNotHasKey($key, $paid->json('data.0'), "claims never carry $key");
        }
    }

    public function test_executive_overview_reconciles_and_ignores_filters(): void
    {
        $this->publish([[100, []], [200.5, []], [0, []], [49.5, []]]);
        $u = $this->user('viewer');
        $total = (float) Claim::where('client_id', $this->client->id)->where('published', true)->sum('amount');
        $ov = $this->api($u, 'overview', ['sub_category' => 'NOPE', 'q' => 'TEST'])->assertOk()->json();
        $this->assertEqualsWithDelta($total, $ov['kpis']['total'], 0.001, 'overview takes no filters');
        $this->assertEqualsWithDelta($total, array_sum(array_column($ov['monthly'], 'total')), 0.001, 'months reconcile');
        $this->assertEqualsWithDelta($total, array_sum(array_column($ov['services']['items'] ?? $ov['services'], 'total')) + ($ov['services']['other']['total'] ?? 0), 0.01, 'services reconcile');
        $json = json_encode($ov);
        $this->assertStringNotContainsString('TEST PERSON', $json, 'no individual records on the overview');
        $this->assertStringNotContainsString('9000', $json);
    }

    public function test_person_refs_are_tenant_bound_and_viewers_get_aggregates_only(): void
    {
        $this->client->update(['member_level_access' => true]);
        $this->publish([[100, []], [50, []]]);
        [$other, $otherPolicy] = $this->provision('other-co', 'Other Co');
        $other->update(['member_level_access' => true]);
        $this->publish([[999, []]], $other, $otherPolicy);

        $a = $this->user('analyst');
        $b = $this->user('client_admin', $other);
        $ref = $this->api($a, 'people', ['q' => '5000'])->json('items.0.ref');
        $this->assertNotEmpty($ref);
        $this->api($b, 'person', ['ref' => $ref])->assertNotFound();
        $this->api($b, 'person/claims', ['ref' => $ref])->assertNotFound();
        $this->api($a, 'person', ['ref' => 'not-a-ref'])->assertNotFound();
        $this->assertEqualsWithDelta(999, $this->api($b, 'overview')->json('kpis.total'), 0.001, 'each client sees only its own totals');
        $this->assertEqualsWithDelta(150, $this->api($a, 'overview')->json('kpis.total'), 0.001);

        $v = $this->user('viewer');
        $this->api($v, 'overview')->assertOk();
        $this->api($v, 'summary')->assertOk();
        foreach (['people' => ['q' => '5000'], 'person' => ['ref' => $ref], 'person/claims' => ['ref' => $ref], 'families' => []] as $ep => $body) {
            $this->api($v, $ep, $body)->assertForbidden();
        }
        // Without the WAFA admin setting, nobody gets employee-level data.
        $this->client->update(['member_level_access' => false]);
        $this->api($a, 'people', ['q' => '5000'])->assertForbidden();
        $this->api($a, 'person', ['ref' => $ref])->assertForbidden();
        $html = $this->actingAs($a->fresh(), 'client')->get('/client/analysis')->assertOk()->getContent();
        $this->assertStringNotContainsString('pt-person-q', $html, 'no search box without employee-level access');
    }

    public function test_hidden_fields_never_leak_through_search_detail_or_charts(): void
    {
        $this->client->update(['member_level_access' => true, 'field_access' => ['consumption' => ['provider' => ['visible' => false], 'diagnosis' => ['visible' => false]]]]);
        $this->publish([[100, ['PROVIDER' => 'HIDDEN PROVIDER X', 'INITIAL/MAJOR DISEASE' => 'HIDDEN DIAG Y']]]);
        $this->assertSame('HIDDEN PROVIDER X', Claim::where('client_id', $this->client->id)->value('provider'), 'the data exists; only visibility hides it');
        $u = $this->user('client_admin');
        $ref = $this->api($u, 'people', ['q' => '5000'])->json('items.0.ref');
        foreach ([$this->api($u, 'overview'), $this->api($u, 'summary'), $this->api($u, 'person', ['ref' => $ref]), $this->api($u, 'person/claims', ['ref' => $ref]),
            $this->api($u, 'lookup', ['field' => 'provider', 'q' => 'HIDDEN']), $this->api($u, 'summary', ['provider' => 'HIDDEN PROVIDER X'])] as $res) {
            $this->assertStringNotContainsString('HIDDEN PROVIDER', $res->getContent());
            $this->assertStringNotContainsString('HIDDEN DIAG', $res->getContent());
        }
        $this->assertSame([], $this->api($u, 'people', ['q' => 'HIDDEN PROVIDER'])->json('items'));
        $this->assertEqualsWithDelta(100, $this->api($u, 'summary', ['provider' => 'NOPE'])->json('kpis.total'), 0.001, 'a hidden field cannot filter');
    }

    public function test_family_view_combines_members_without_double_counting(): void
    {
        $this->client->update(['member_level_access' => true, 'family_link' => 'staff_suffix']);
        $this->publish([
            [100, ['STAFF#' => '7000', 'RELATION' => 'PRINCIPAL']],
            [30, ['STAFF#' => '7000-1', 'RELATION' => 'SPOUSE']],
            [20, ['STAFF#' => '7000-1', 'RELATION' => 'SPOUSE', 'INDIVIDUAL#' => '900001', 'INDIVIDUAL NAME' => 'TEST PERSON 1']],
            [0, ['STAFF#' => '7000-2', 'RELATION' => 'CHILD']],
        ]);
        FamilyLinker::rebuild($this->client->id);
        $u = $this->user('client_admin');
        $ref = $this->api($u, 'people', ['q' => '7000'])->json('items');
        $principal = collect($ref)->first(fn ($p) => ($p['staff_no'] ?? null) === '7000');
        $this->assertNotNull($principal);
        $f = $this->api($u, 'person', ['ref' => $principal['ref']])->assertOk()->json('family');
        $this->assertSame(3, $f['size']);
        $this->assertEqualsWithDelta(150, $f['combined']['total'] ?? array_sum(array_column($f['members'], 'total')), 0.001);
        $this->assertEqualsWithDelta(150, array_sum(array_column($f['members'], 'total')), 0.001, 'each line counted once');
        $this->assertSame(1, array_sum(array_column($f['members'], 'zero_lines')));
        $this->assertNoStatus(json_encode($f), 'family');
    }

    public function test_client_pages_show_coverage_only_and_no_policy_or_export_clutter(): void
    {
        $this->publish([[100, []]]);
        $u = $this->user('client_admin');
        foreach (['/client/dashboard', '/client/analysis'] as $page) {
            $html = $this->actingAs($u->fresh(), 'client')->get($page)->assertOk()->getContent();
            $this->assertStringNotContainsString('View only — consumption data cannot be exported', $html);
            $this->assertStringNotContainsString('Policy period', $html);
            $this->assertStringNotContainsString('insurer-', $html, 'no upload file names');
            $this->assertStringContainsString(__('portal.coverage_through', ['date' => '']), $html);
        }
        $this->actingAs($u->fresh(), 'client')->post('/client/export')->assertNotFound();
        $this->actingAs($u->fresh(), 'client')->postJson('/client/api/claims')->assertNotFound();
    }
}

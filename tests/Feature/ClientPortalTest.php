<?php

namespace Tests\Feature;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Models\Portal\Period;
use App\Models\User;
use App\Portal\Import\Importer;
use App\Portal\Spreadsheet\Reader;
use Database\Seeders\KazyonDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SyntheticWorkbooks;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    use RefreshDatabase;

    protected Client $kazyon;

    protected Client $other;

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.enabled' => true, 'portal.demo_data' => true]);
        $this->seed(KazyonDemoSeeder::class);
        $this->kazyon = Client::where('slug', 'kazyon')->firstOrFail();

        // A second tenant with its own, clearly different data.
        $this->other = Client::create(['name' => 'Other Co', 'slug' => 'other-co', 'is_active' => true, 'member_level_access' => true]);
        $period = Period::create(['client_id' => $this->other->id, 'name' => 'Other 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
        $batch = ImportBatch::create(['client_id' => $this->other->id, 'period_id' => $period->id, 'type' => 'consumption', 'status' => 'published', 'published_at' => now()]);
        foreach (range(1, 3) as $i) {
            Claim::create(['client_id' => $this->other->id, 'batch_id' => $batch->id, 'period_id' => $period->id, 'published' => true,
                'claim_date' => '2026-03-0'.$i, 'member_no' => 'OTHER-'.$i, 'member_name' => 'OTHER SECRET NAME '.$i, 'staff_no' => 'X'.$i,
                'relation' => 'PRINCIPAL', 'provider' => 'Other Only Clinic', 'sub_category' => 'Dental', 'amount' => 1000000, 'row_hash' => sha1('o'.$i)]);
        }
        $mb = ImportBatch::create(['client_id' => $this->other->id, 'type' => 'members', 'status' => 'published', 'published_at' => now()]);
        Member::create(['client_id' => $this->other->id, 'batch_id' => $mb->id, 'published' => true, 'member_no' => 'OTHER-1', 'name' => 'OTHER SECRET NAME 1', 'status' => 'active', 'row_hash' => sha1('om')]);
    }

    protected function user(string $role = 'client_admin', ?Client $client = null): ClientUser
    {
        return ClientUser::create(['client_id' => ($client ?? $this->kazyon)->id, 'name' => ucfirst($role), 'email' => $role.'-'.uniqid().'@example.test',
            'password' => 'Test-password-2026', 'role' => $role]);
    }

    public function test_portal_is_404_when_disabled(): void
    {
        config(['portal.enabled' => false]);
        $this->get('/client/login')->assertNotFound();
        $this->actingAs($this->user(), 'client')->get('/client/dashboard')->assertNotFound();
    }

    public function test_guests_are_redirected_to_portal_login_and_api_is_protected(): void
    {
        foreach (['/client/dashboard', '/client/analysis', '/client/zero-value', '/client/active-members'] as $url) {
            $this->get($url)->assertRedirect('/client/login');
        }
        foreach (['summary', 'overview', 'people', 'person', 'person/claims', 'zero', 'lookup', 'families', 'family'] as $api) {
            $this->postJson('/client/api/'.$api)->assertUnauthorized();
        }
        $this->getJson('/client/api/options')->assertUnauthorized();
        $this->post('/client/active-members/export')->assertRedirect('/client/login');
    }

    public function test_login_page_is_noindex_and_login_works(): void
    {
        $this->get('/client/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertSee('noindex', false);
        $u = $this->user();
        $this->post('/client/login', ['email' => strtoupper($u->email), 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->assertGuest('client');
        $this->post('/client/login', ['email' => $u->email, 'password' => 'Test-password-2026'])->assertRedirect(route('client.dashboard'));
        $this->assertAuthenticatedAs($u, 'client');
        $this->assertTrue(AuditLog::where('action', 'login')->exists());
        $this->assertTrue(AuditLog::where('action', 'login.failed')->exists());
    }

    public function test_inactive_users_cannot_log_in(): void
    {
        $u = $this->user();
        $u->update(['is_active' => false]);
        $this->post('/client/login', ['email' => $u->email, 'password' => 'Test-password-2026'])->assertSessionHasErrors('email');
        $this->assertGuest('client');
    }

    public function test_portal_users_cannot_reach_the_cms_admin(): void
    {
        $this->actingAs($this->user(), 'client')->get('/admin')->assertRedirect();
        $this->assertGuest('web');
    }

    public function test_dashboard_renders_with_demo_banner(): void
    {
        $this->actingAs($this->user(), 'client')->get('/client/dashboard')->assertOk()
            ->assertSee('DEMO DATA', false)->assertSee('not actual Kazyon consumption', false)->assertDontSee('Other Co');
    }

    public function test_kpis_match_the_published_records_and_ignore_other_tenants(): void
    {
        $r = $this->actingAs($this->user(), 'client')->postJson('/client/api/summary')->assertOk()->json();
        $expected = Claim::where('client_id', $this->kazyon->id)->where('published', true);
        $this->assertEqualsWithDelta((float) (clone $expected)->sum('amount'), $r['kpis']['total'], 0.01);
        $this->assertSame((clone $expected)->count(), $r['kpis']['lines']);
        $subTotal = array_sum(array_column($r['charts']['sub_category']['items'], 'total')) + ($r['charts']['sub_category']['other']['total'] ?? 0);
        $this->assertEqualsWithDelta($r['kpis']['total'], $subTotal, 0.5);
        $this->assertEqualsWithDelta($r['kpis']['total'], array_sum(array_column($r['monthly'], 'total')), 0.5);
        $this->assertStringNotContainsString('Other Only Clinic', json_encode($r));
    }

    public function test_filters_narrow_kpis_consistently_with_records(): void
    {
        $u = $this->user();
        $r = $this->actingAs($u, 'client')->postJson('/client/api/summary', ['sub_category' => 'Dental'])->json();
        $sum = (float) Claim::where('client_id', $this->kazyon->id)->where('sub_category', 'Dental')->sum('amount');
        $this->assertEqualsWithDelta($sum, $r['kpis']['total'], 0.01);
        $lines = Claim::where('client_id', $this->kazyon->id)->where('sub_category', 'Dental')->where('is_estimate', false)->count();
        $this->assertSame($lines, $r['kpis']['lines']);
        $this->assertSame($r['kpis']['lines'], $r['kpis']['paid_lines'] + $r['kpis']['zero_lines']);
    }

    public function test_cross_tenant_period_and_client_ids_are_ignored(): void
    {
        $otherPeriod = Period::where('client_id', $this->other->id)->first();
        $u = $this->user();
        $r = $this->actingAs($u, 'client')->postJson('/client/api/summary', ['period' => $otherPeriod->id, 'client_id' => $this->other->id])->assertOk()->json();
        $this->assertStringNotContainsString('Other Only Clinic', json_encode($r));
        $this->assertSame([], $this->actingAs($u, 'client')->postJson('/client/api/people', ['q' => 'OTHER SECRET', 'client_id' => $this->other->id])->json('items'));
        $m = $this->actingAs($u, 'client')->postJson('/client/api/members', ['q' => 'OTHER SECRET'])->json();
        $this->assertSame(0, $m['total']);
    }

    public function test_global_scope_isolates_models_for_logged_in_client_users(): void
    {
        $this->actingAs($this->user('viewer', $this->other), 'client');
        $this->assertSame(3, Claim::count());
        $this->assertSame(['Other Only Clinic'], Claim::distinct()->pluck('provider')->all());
    }

    public function test_viewer_sees_dashboard_only(): void
    {
        $v = $this->user('viewer');
        $this->actingAs($v, 'client')->postJson('/client/api/summary')->assertOk();
        $this->actingAs($v, 'client')->postJson('/client/api/person/claims')->assertForbidden();
        $this->actingAs($v, 'client')->postJson('/client/api/people', ['q' => 'ab'])->assertForbidden();
        $this->actingAs($v, 'client')->postJson('/client/api/person')->assertForbidden();
        $this->actingAs($v, 'client')->postJson('/client/api/members')->assertForbidden();
        $this->actingAs($v, 'client')->get('/client/active-members')->assertForbidden();
        $this->actingAs($v, 'client')->post('/client/active-members/export')->assertForbidden();
        $summary = $this->actingAs($v, 'client')->postJson('/client/api/summary')->json();
        $this->assertArrayNotHasKey('top_members', array_filter($summary['charts']));
    }

    public function test_analyst_cannot_export_members(): void
    {
        $this->actingAs($this->user('analyst'), 'client')->post('/client/active-members/export')->assertForbidden();
    }

    public function test_identity_is_hidden_when_client_has_not_authorised_member_level_access(): void
    {
        $this->kazyon->update(['member_level_access' => false]);
        $u = $this->user('client_admin');
        $this->actingAs($u, 'client')->postJson('/client/api/people', ['q' => 'ab'])->assertForbidden();
        $this->actingAs($u, 'client')->postJson('/client/api/person/claims')->assertForbidden();
        $summary = $this->actingAs($u, 'client')->postJson('/client/api/summary')->json();
        $this->assertEmpty($summary['charts']['top_members'] ?? []);
    }

    public function test_small_groups_are_suppressed_without_identity_access(): void
    {
        $this->kazyon->update(['member_level_access' => false, 'small_group_threshold' => 5]);
        $base = Claim::where('client_id', $this->kazyon->id)->first();
        foreach ([1, 2] as $i) {
            Claim::create(array_merge($base->only(['batch_id', 'period_id', 'published', 'claim_date', 'plan', 'class', 'sub_category', 'provider']), [
                'client_id' => $this->kazyon->id, 'member_no' => 'RARE-'.$i, 'diagnosis' => 'Very rare test condition', 'icd_code' => 'Z99.9',
                'amount' => 123, 'row_hash' => sha1('rare'.$i)]));
        }
        $rare = (object) ['diagnosis' => 'Very rare test condition'];
        $u = $this->user('viewer');
        $this->actingAs($u, 'client')->postJson('/client/api/summary', ['diagnosis' => $rare->diagnosis])->assertOk()->assertJson(['suppressed' => true]);
        $this->assertNotContains($rare->diagnosis, $this->actingAs($u, 'client')->postJson('/client/api/lookup', ['field' => 'diagnosis', 'q' => 'rare'])->json('items'));
    }

    public function test_consumption_data_cannot_be_exported(): void
    {
        $u = $this->user('client_admin');
        foreach (['/client/consumptions/export', '/client/api/claims/export', '/client/export', '/client/api/claims.csv'] as $url) {
            $this->actingAs($u, 'client')->get($url)->assertNotFound();
            $this->actingAs($u, 'client')->post($url)->assertNotFound();
        }
        $this->actingAs($u, 'client')->getJson('/client/api/person/claims')->assertStatus(405);
        $this->actingAs($u, 'client')->get('/client/consumptions')->assertRedirect('/client/analysis');
        foreach (['/client/analysis', '/client/dashboard', '/client/zero-value'] as $url) {
            $this->actingAs($u, 'client')->get($url)->assertOk()->assertDontSee('Export to Excel')->assertDontSee('cannot be exported');
        }
    }

    public function test_claim_pages_are_capped(): void
    {
        $u = $this->user();
        $top = Claim::where('client_id', $this->kazyon->id)->selectRaw('member_no, COUNT(*) n')->groupBy('member_no')->orderByDesc('n')->first();
        $ref = $this->actingAs($u, 'client')->postJson('/client/api/people', ['q' => $top->member_no])->json('items.0.ref');
        $r = $this->actingAs($u, 'client')->postJson('/client/api/person/claims', ['ref' => $ref, 'per_page' => 100000, 'page' => 1])->json();
        $this->assertLessThanOrEqual(15, count($r['data']));
        $this->assertSame(15, $r['per_page']);
    }

    public function test_api_responses_are_not_cached_or_indexed(): void
    {
        $res = $this->actingAs($this->user(), 'client')->postJson('/client/api/summary');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', $res->headers->get('X-Robots-Tag'));
    }

    public function test_members_export_is_a_valid_scoped_xlsx(): void
    {
        $u = $this->user('client_admin');
        $res = $this->actingAs($u, 'client')->post('/client/active-members/export', ['plan' => 'Plan A']);
        $res->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $file = $res->baseResponse->getFile()->getPathname();
        $copy = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        copy($file, $copy);
        $sheet = Reader::read($copy);
        @unlink($copy);
        $expected = Member::where('client_id', $this->kazyon->id)->where('published', true)->where('plan', 'Plan A')->count();
        $this->assertSame($expected, count($sheet['rows']));
        $this->assertContains('Membership no.', $sheet['headers']);
        $this->assertNotContains('National ID', $sheet['headers']);
        $flat = json_encode($sheet['rows']);
        $this->assertStringNotContainsString('OTHER SECRET', $flat);
        $this->assertTrue(AuditLog::where('action', 'members.exported')->exists());
    }

    public function test_language_switch_sets_arabic_rtl(): void
    {
        $u = $this->user();
        $this->actingAs($u, 'client')->get('/client/locale/ar')->assertRedirect();
        $this->actingAs($u, 'client')->get('/client/dashboard')->assertOk()->assertSee('dir="rtl"', false)->assertSee('بيانات تجريبية', false);
    }

    public function test_importer_stages_validates_reconciles_and_publishes_consumption(): void
    {
        Storage::fake(Importer::DISK);
        $path = Importer::DIR.'/test.xlsx';
        $tmp = tempnam(sys_get_temp_dir(), 'c').'.xlsx';
        $bad = array_fill(0, count(SyntheticWorkbooks::CONSUMPTION_HEADERS), null);
        $bad[array_search('CLAIM DATE', SyntheticWorkbooks::CONSUMPTION_HEADERS)] = 'not a date';
        $bad[array_search('AMOUNT PAID BY RISK CARRIER', SyntheticWorkbooks::CONSUMPTION_HEADERS)] = 50;
        $bad[array_search('INDIVIDUAL#', SyntheticWorkbooks::CONSUMPTION_HEADERS)] = 1;
        $total = SyntheticWorkbooks::consumptionXlsx($tmp, 30, 0, [$bad]);
        Storage::disk(Importer::DISK)->put($path, file_get_contents($tmp));
        @unlink($tmp);

        // Policies of a client may not overlap: the import goes to the client's existing 2026 policy.
        $period = Period::query()->where('client_id', $this->other->id)->firstOrFail();
        $batch = ImportBatch::create(['client_id' => $this->other->id, 'period_id' => $period->id, 'type' => 'consumption', 'status' => 'staged', 'stored_path' => $path, 'original_name' => 'test.xlsx',
            'reporting_start' => '2026-01-01', 'reporting_end' => '2026-12-15', 'data_through' => '2026-11-30']);
        $batch = Importer::stage($batch);

        $this->assertSame('xlsx', $batch->file_format);
        $this->assertSame(31, $batch->stats['rows_total']);
        $this->assertSame(30, $batch->stats['rows_valid']);
        $this->assertSame(1, $batch->stats['rows_invalid']);
        $this->assertEqualsWithDelta($total + 50, $batch->stats['amount_source_total'], 0.01);
        $this->assertEqualsWithDelta($total, $batch->stats['amount_staged'], 0.01);
        $this->assertEqualsWithDelta(50, $batch->stats['amount_excluded'], 0.01);
        $this->assertSame(0, Claim::where('batch_id', $batch->id)->where('published', true)->count(), 'Staged rows must not be visible yet');

        Importer::publish($batch);
        $this->assertSame(30, Claim::where('batch_id', $batch->id)->where('published', true)->count());

        // Uploading the same rows again does not double count.
        $again = ImportBatch::create(['client_id' => $this->other->id, 'period_id' => $period->id, 'type' => 'consumption', 'status' => 'staged', 'stored_path' => $path, 'original_name' => 'again.xlsx',
            'reporting_start' => '2026-01-01', 'reporting_end' => '2026-12-15', 'data_through' => '2026-11-30']);
        $again = Importer::stage($again);
        $this->assertSame(30, $again->stats['rows_already_published']);
        $this->assertSame(0, $again->stats['rows_valid']);

        Importer::rollback($batch->refresh());
        // History is immutable: rolled-back rows are kept but no longer published.
        $this->assertSame(0, Claim::where('batch_id', $batch->id)->where('published', true)->count());
        $this->assertSame(30, Claim::where('batch_id', $batch->id)->count());
        $this->assertSame('rolled_back', $batch->refresh()->status);
    }

    public function test_importer_reads_tab_separated_members_xls_and_drops_sensitive_columns(): void
    {
        Storage::fake(Importer::DISK);
        $tmp = tempnam(sys_get_temp_dir(), 'm').'.xls';
        SyntheticWorkbooks::membersTsv($tmp, 20);
        $path = Importer::DIR.'/members.xls';
        Storage::disk(Importer::DISK)->put($path, file_get_contents($tmp));
        @unlink($tmp);

        $batch = Importer::stage(ImportBatch::create(['client_id' => $this->other->id, 'type' => 'members', 'status' => 'staged', 'stored_path' => $path, 'original_name' => 'members.xls', 'as_of' => '2026-12-03']));
        $this->assertSame('tsv', $batch->file_format);
        $this->assertSame(20, $batch->stats['rows_valid']);
        $this->assertContains('NATIONAL ID #', $batch->stats['ignored_sensitive_headers']);
        $this->assertContains('PHONE', $batch->stats['ignored_sensitive_headers']);
        $this->assertTrue(Member::where('batch_id', $batch->id)->where('name', 'عضو تجريبي')->exists(), 'Windows-1256 Arabic text is decoded');

        $previous = Member::where('client_id', $this->other->id)->where('published', true)->count();
        $this->assertSame(1, $previous);
        Importer::publish($batch);
        $this->assertSame(20, Member::where('client_id', $this->other->id)->where('published', true)->count(), 'New list replaces the old one');
        $this->assertSame('2026-01-10', Member::where('batch_id', $batch->id)->first()->start_date->format('Y-m-d'));
    }

    public function test_portal_admin_screens_are_super_admin_only_and_hidden_when_disabled(): void
    {
        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $editor = User::factory()->create(['role' => 'editor', 'is_active' => true]);
        $this->actingAs($super)->get('/admin/portal/import-batches')->assertOk();
        $this->actingAs($super)->get('/admin/portal/clients')->assertOk()->assertSee('Kazyon');
        $this->actingAs($super)->get('/admin/portal/import-batches/create')->assertOk();
        $this->actingAs($editor)->get('/admin/portal/clients')->assertForbidden();
        config(['portal.enabled' => false]);
        $this->actingAs($super)->get('/admin/portal/clients')->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Models\Portal\Period;
use App\Portal\Import\Importer;
use Database\Seeders\KazyonDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\SyntheticWorkbooks;
use Tests\TestCase;

/** Real-data mode (Production): no demo data, reporting dates, corrections and their safety rules. */
class ClientPortalRealDataTest extends TestCase
{
    use RefreshDatabase;

    protected Client $client;

    protected Period $policy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.enabled' => true, 'portal.demo_data' => false]);
        $this->travelTo('2026-12-20 10:00:00');
        Storage::fake(Importer::DISK);
        Artisan::call('portal:provision-client', ['slug' => 'kazyon', 'name' => 'Kazyon', '--ar' => 'كازيون']);
        $this->client = Client::where('slug', 'kazyon')->firstOrFail();
        $this->policy = Period::create(['client_id' => $this->client->id, 'name' => 'Medical policy 2026', 'policy_number' => 'P-1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
    }

    protected function user(string $role = 'client_admin'): ClientUser
    {
        return ClientUser::create(['client_id' => $this->client->id, 'name' => 'U', 'email' => uniqid().'@example.com', 'password' => 'Test-password-2026', 'role' => $role]);
    }

    /** Stores a synthetic workbook and stages it as a batch with the given dates. */
    protected function stage(array $attrs = [], int $rows = 30, int $offset = 0): ImportBatch
    {
        $tmp = tempnam(sys_get_temp_dir(), 'c').'.xlsx';
        SyntheticWorkbooks::consumptionXlsx($tmp, $rows, $offset);
        $path = Importer::DIR.'/'.uniqid().'.xlsx';
        Storage::disk(Importer::DISK)->put($path, file_get_contents($tmp));
        @unlink($tmp);

        return Importer::stage(ImportBatch::create($attrs + ['client_id' => $this->client->id, 'period_id' => $this->policy->id, 'type' => 'consumption',
            'status' => 'staged', 'stored_path' => $path, 'original_name' => 'x.xlsx', 'import_mode' => 'incremental',
            'reporting_start' => '2026-01-01', 'reporting_end' => '2026-12-15', 'data_through' => '2026-12-15']));
    }

    public function test_provisioned_client_is_real_data_mode_without_identity_access(): void
    {
        $this->assertFalse($this->client->is_demo);
        $this->assertFalse($this->client->member_level_access);
        $this->assertSame(0, $this->client->users()->count());
    }

    public function test_demo_seeder_refuses_in_real_data_mode(): void
    {
        $this->expectException(RuntimeException::class);
        $this->seed(KazyonDemoSeeder::class);
    }

    public function test_demo_seeder_never_converts_a_real_client(): void
    {
        config(['portal.demo_data' => true]);
        try {
            $this->seed(KazyonDemoSeeder::class);
            $this->fail('Seeder should refuse');
        } catch (RuntimeException) {
        }
        $this->assertFalse($this->client->fresh()->is_demo);
        $this->assertSame(0, Claim::count());
    }

    public function test_demo_clients_cannot_sign_in_when_demo_data_is_disabled(): void
    {
        $demo = Client::create(['name' => 'Demo', 'slug' => 'demo', 'is_demo' => true, 'is_active' => true]);
        $u = ClientUser::create(['client_id' => $demo->id, 'name' => 'D', 'email' => 'd@example.com', 'password' => 'Test-password-2026', 'role' => 'client_admin']);
        $this->post('/client/login', ['email' => 'd@example.com', 'password' => 'Test-password-2026'])->assertSessionHasErrors('email');
        $this->actingAs($u, 'client')->get('/client/dashboard')->assertRedirect('/client/login');
    }

    public function test_empty_state_before_any_approved_data_and_no_demo_banner(): void
    {
        $u = $this->user();
        $this->actingAs($u, 'client')->get('/client/dashboard')->assertOk()
            ->assertSee('No consumption data has been published for this reporting period.')
            ->assertDontSee('DEMO DATA')->assertSee('Not yet published');
        $this->actingAs($u, 'client')->postJson('/client/api/summary')->assertOk()->assertJson(['no_data' => true])->assertJsonMissingPath('kpis');

        $this->stage(); // staged, not approved: still nothing visible
        $this->actingAs($u, 'client')->postJson('/client/api/summary')->assertJson(['no_data' => true]);
        $this->assertSame(0, $this->actingAs($u, 'client')->postJson('/client/api/claims')->json('total'));
    }

    public function test_data_through_is_shown_after_approval_but_never_upload_or_publication_times(): void
    {
        $b = $this->stage();
        Importer::publish($b, null, '2026-12-19 12:30:00');
        $u = $this->user();
        $r = $this->actingAs($u, 'client')->postJson('/client/api/summary')->assertOk()->json();
        $this->assertFalse($r['no_data']);
        $this->assertSame('2026-12-15', $r['coverage']['data_through']);
        $this->assertSame('15 December 2026', $r['coverage']['data_through_label']);
        $this->assertArrayNotHasKey('updated_label', $r['coverage']); // publication history is admin-only
        $this->assertSame('1 Jan 2026 – 15 Dec 2026', $r['coverage']['period_label']);
        $this->actingAs($u, 'client')->get('/client/dashboard')->assertSee('Consumption through')->assertSee('15 December 2026')
            ->assertDontSee('31 Dec 2026') // never the policy expiry
            ->assertDontSee('Last updated')->assertDontSee('14:30');
    }

    public function test_claims_after_data_through_block_publication(): void
    {
        $b = $this->stage(['data_through' => '2026-06-30']);
        $this->assertNotEmpty($b->stats['date_checks']['blocking']);
        $this->assertStringNotContainsString('more than a month before', implode(' ', $b->stats['date_checks']['warnings']));
        $this->assertStringContainsString('more than a month before', implode(' ', Importer::dateChecks($b, ['data_through' => '2026-12-31', 'reporting_end' => '2026-12-31'])['warnings']));
        $this->expectException(RuntimeException::class);
        Importer::publish($b);
    }

    public function test_future_data_through_and_missing_dates_block(): void
    {
        $b = $this->stage(['data_through' => '2026-12-25', 'reporting_end' => '2026-12-31']);
        $this->assertStringContainsString('in the future', implode(' ', Importer::dateChecks($b)['blocking']));
        $b2 = $this->stage(['data_through' => null], 10, 100);
        $this->assertStringContainsString('Data through', implode(' ', Importer::dateChecks($b2)['blocking']));
    }

    public function test_claims_before_reporting_start_warn_for_incremental_uploads(): void
    {
        $b = $this->stage(['reporting_start' => '2026-06-01']);
        $c = Importer::dateChecks($b);
        $this->assertEmpty($c['blocking']);
        $this->assertNotEmpty($c['warnings']);
    }

    public function test_date_changes_need_a_reason_are_audited_and_cannot_make_published_data_inconsistent(): void
    {
        $b = $this->stage();
        Importer::publish($b);
        try {
            Importer::updateDates($b->fresh(), ['data_through' => '2026-12-10'], '');
            $this->fail('reason required');
        } catch (RuntimeException) {
        }
        try {
            Importer::updateDates($b->fresh(), ['data_through' => '2026-06-30'], 'typo'); // claims exist after this date
            $this->fail('inconsistent change must be refused');
        } catch (RuntimeException) {
        }
        $this->assertSame('2026-12-15', $b->fresh()->data_through->toDateString());

        Importer::updateDates($b->fresh(), ['reporting_end' => '2026-12-14', 'data_through' => '2026-12-14', 'notes' => 'Insurer corrected cut-off'], 'Insurer confirmed cut-off', 7);
        $this->assertSame('2026-12-14', $b->fresh()->data_through->toDateString());
        $log = AuditLog::where('action', 'import.dates_changed')->latest('id')->first();
        $this->assertSame('2026-12-15', $log->details['old']['data_through']);
        $this->assertSame('2026-12-14', $log->details['new']['data_through']);
        $this->assertSame('Insurer confirmed cut-off', $log->details['reason']);
    }

    public function test_incremental_upload_does_not_duplicate_history(): void
    {
        $first = $this->stage([], 30);
        Importer::publish($first);
        $total = (float) Claim::where('published', true)->sum('amount');
        $second = $this->stage([], 40); // rows 0-29 identical, 30-39 new
        $this->assertSame(30, $second->stats['rows_already_published']);
        $this->assertSame(10, $second->stats['rows_valid']);
        Importer::publish($second);
        $this->assertSame(40, Claim::where('published', true)->count());
        $this->assertGreaterThan($total, (float) Claim::where('published', true)->sum('amount'));
    }

    public function test_replacement_batch_supersedes_period_and_rollback_restores(): void
    {
        $first = $this->stage([], 30);
        Importer::publish($first);
        $before = (float) Claim::where('published', true)->sum('amount');

        $fix = $this->stage(['import_mode' => 'replace'], 20, 500); // corrected file for the same period
        $this->assertSame(0, $fix->stats['rows_already_published']);
        Importer::publish($fix);
        $this->assertSame(20, Claim::where('published', true)->count(), 'old claims in the period are replaced, not added to');
        $this->assertSame(30, $fix->fresh()->stats['replaced_rows']);
        $this->assertSame(30, Claim::where('superseded_by', $fix->id)->count());

        try {
            Importer::rollback($first->fresh());
            $this->fail('older batch cannot be rolled back while its claims are replaced');
        } catch (RuntimeException) {
        }

        Importer::rollback($fix->fresh());
        $this->assertSame(30, Claim::where('published', true)->count());
        $this->assertEqualsWithDelta($before, (float) Claim::where('published', true)->sum('amount'), 0.01);
    }

    public function test_members_list_requires_as_of_and_rollback_restores_previous_list(): void
    {
        $mk = function (int $n, ?string $asOf) {
            $tmp = tempnam(sys_get_temp_dir(), 'm').'.xls';
            SyntheticWorkbooks::membersTsv($tmp, $n);
            $path = Importer::DIR.'/'.uniqid().'.xls';
            Storage::disk(Importer::DISK)->put($path, file_get_contents($tmp));
            @unlink($tmp);

            return Importer::stage(ImportBatch::create(['client_id' => $this->client->id, 'type' => 'members', 'status' => 'staged', 'stored_path' => $path, 'original_name' => 'm.xls', 'as_of' => $asOf]));
        };
        $noDate = $mk(5, null);
        try {
            Importer::publish($noDate);
            $this->fail('as_of required');
        } catch (RuntimeException) {
        }
        Importer::discard($noDate);

        $old = $mk(10, '2026-11-30');
        Importer::publish($old);
        $new = $mk(20, '2026-12-15');
        Importer::publish($new);
        $this->assertSame('superseded', $old->fresh()->status);
        $this->assertSame(20, Member::where('client_id', $this->client->id)->where('published', true)->count());

        $u = $this->user();
        $this->actingAs($u, 'client')->get('/client/active-members')->assertOk()->assertSee('Members as of')->assertSee('15 December 2026');

        Importer::rollback($new->fresh());
        $this->assertSame('published', $old->fresh()->status);
        $this->assertSame(10, Member::where('client_id', $this->client->id)->where('published', true)->count());
    }

    public function test_identity_and_diagnosis_detail_hidden_by_default_for_real_client(): void
    {
        Importer::publish($this->stage());
        $u = $this->user('client_admin');
        $lines = $this->actingAs($u, 'client')->postJson('/client/api/claims')->json();
        $this->assertArrayNotHasKey('member_name', $lines['data'][0]);
        $this->assertArrayNotHasKey('diagnosis', $lines['data'][0]);
        $s = $this->actingAs($u, 'client')->postJson('/client/api/summary')->json();
        $this->assertEmpty($s['charts']['top_members'] ?? []);
        $this->actingAs($u, 'client')->postJson('/client/api/claims', ['employee' => 'TEST PERSON 1'])->assertOk(); // ignored, not an error
        $this->assertSame(30, $this->actingAs($u, 'client')->postJson('/client/api/claims', ['employee' => 'TEST PERSON 1'])->json('total'));
    }

    public function test_status_command_passes_in_real_mode_and_fails_on_synthetic_markers(): void
    {
        $this->assertSame(0, Artisan::call('portal:status'));
        Client::create(['name' => 'Demo', 'slug' => 'demo', 'is_demo' => true]);
        $this->assertSame(1, Artisan::call('portal:status'));
    }

    public function test_provision_is_idempotent(): void
    {
        $this->assertSame(0, Artisan::call('portal:provision-client', ['slug' => 'kazyon', 'name' => 'Kazyon']));
        $this->assertSame(1, Client::where('slug', 'kazyon')->count());
    }
}

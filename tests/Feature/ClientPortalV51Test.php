<?php

namespace Tests\Feature;

use App\Filament\Pages\PortalFeatures;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Models\Portal\Period;
use App\Models\Portal\ServiceRequest;
use App\Models\Portal\ServiceRequestEvent;
use App\Models\Portal\ServiceRequestFile;
use App\Models\Portal\ValueMapping;
use App\Models\Setting;
use App\Models\User;
use App\Portal\Catalog;
use App\Portal\FamilyLinker;
use App\Portal\FieldAccess;
use App\Portal\Import\Fields;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use App\Portal\Requests\Documents;
use App\Portal\Requests\RequestService;
use App\Portal\Requests\RequestTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Portal V5.1: service requests "Coming soon" behind a WAFA Admin switch (blocked on the server), one place per report
 * (Executive / Analysis / Employees & Families / Active Members), estimated-addition notices only where the selected
 * totals include one, owner-confirmed plan mappings and region from the line's own source value. Synthetic data only.
 */
class ClientPortalV51Test extends TestCase
{
    use RefreshDatabase;

    protected Client $client;

    protected Period $policy;

    protected ImportBatch $batch;

    protected ImportBatch $members;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.enabled' => true, 'portal.demo_data' => false]);
        $this->travelTo('2026-12-20 10:00:00');
        InsuranceMonths::flush();
        Storage::fake(Importer::DISK);
        Storage::fake(Documents::DISK);
        Artisan::call('portal:provision-client', ['slug' => 'kazyon', 'name' => 'Kazyon']);
        $this->client = Client::where('slug', 'kazyon')->firstOrFail();
        $this->client->forceFill(['member_level_access' => true, 'family_link' => 'staff_suffix'])->save();
        $this->policy = Period::create(['client_id' => $this->client->id, 'name' => 'Medical policy 2026–2027', 'starts_on' => '2026-04-25', 'ends_on' => '2027-04-29']);
        $this->batch = $this->batchFor('consumption');
        $this->members = $this->batchFor('members');
    }

    protected function batchFor(string $type): ImportBatch
    {
        return ImportBatch::query()->forceCreate(['client_id' => $this->client->id, 'period_id' => $this->policy->id, 'type' => $type, 'status' => 'published',
            'import_mode' => 'incremental', 'months' => [1, 2, 3, 4, 5, 6], 'published_at' => now()]);
    }

    protected function line(string $staff, float $amount, array $over = []): Claim
    {
        return Claim::query()->forceCreate(array_merge([
            'client_id' => $this->client->id, 'batch_id' => $this->batch->id, 'period_id' => $this->policy->id, 'published' => true,
            'month_index' => 1, 'claim_date' => '2026-05-01', 'member_no' => 'M'.$staff, 'staff_no' => $staff, 'member_name' => 'TEST PERSON '.$staff,
            'relation' => str_contains($staff, '-') ? 'CHILD' : 'PRINCIPAL', 'plan' => 'Synthetic Plan B', 'sub_category' => 'Ambulatory', 'provider' => 'Test Clinic',
            'amount' => $amount, 'row_hash' => sha1('l'.++$this->seq),
        ], $over));
    }

    /** A month 4–6 line whose final amount includes a synthetic estimated addition (prepared-workbook split). */
    protected function adjusted(string $staff, float $original, array $over = []): Claim
    {
        $off = round($original * 0.1, 4);

        return $this->line($staff, round($original + $off, 4), array_merge(['month_index' => 4, 'claim_date' => '2026-08-30',
            'amount_original' => $original, 'amount_offline' => $off], $over));
    }

    protected function member(string $no, array $over = []): Member
    {
        return Member::query()->forceCreate(array_merge(['client_id' => $this->client->id, 'batch_id' => $this->members->id, 'published' => true,
            'member_no' => $no, 'staff_no' => 'S'.$no, 'name' => 'TEST MEMBER '.$no, 'relation' => 'PRINCIPAL', 'plan' => 'Synthetic Plan B',
            'branch' => 'KAZYON-HQ', 'status' => 'active', 'row_hash' => sha1('m'.++$this->seq)], $over));
    }

    protected function user(string $role = 'client_admin', ?Client $client = null): ClientUser
    {
        return ClientUser::create(['client_id' => ($client ?? $this->client)->id, 'name' => 'User '.$role, 'email' => uniqid($role).'@example.test',
            'password' => 'Test-password-2026!', 'role' => $role]);
    }

    protected function as(ClientUser $u)
    {
        return $this->actingAs($u->fresh(), 'client')->withSession(['portal_epoch' => (int) $u->fresh()->session_epoch]);
    }

    protected function open(bool $on): void
    {
        Setting::put(RequestTypes::FEATURES, ['requests_enabled' => $on]);
    }

    protected function totals(): array
    {
        $q = Claim::query()->where('client_id', $this->client->id)->where('published', true);

        return [(clone $q)->count(), round((float) (clone $q)->sum('amount'), 4), round((float) (clone $q)->sum('amount_offline'), 4), Member::query()->count()];
    }

    // ------------------------------------------------------------------ service requests: Coming soon

    public function test_requests_are_coming_soon_by_default_with_five_cards_and_no_counts(): void
    {
        $this->assertFalse(RequestTypes::live());
        $u = $this->user();
        foreach (['en' => ['Coming soon', 'Member Addition'], 'ar' => ['قريبًا', 'إضافة عضو']] as $loc => [$soon, $first]) {
            $s = $this->as($u)->withSession(['portal_locale' => $loc, 'portal_epoch' => 0]);
            $hub = $s->get('/client/requests')->assertOk()->assertSee($soon);
            // V5.2: five cards (the generic life insurance claim is no longer offered; death and disability claims remain).
            $this->assertSame(5, substr_count($hub->getContent(), 'pt-service pt-service--'));
            $this->assertSame(5, substr_count($hub->getContent(), 'pt-btn--soon'));
            $hub->assertDontSee('pt-service--life_claim', false);
            $hub->assertDontSee('/client/requests/new/', false)->assertDontSee('/client/requests/mine', false)
                ->assertDontSee('/client/notifications', false)->assertDontSee('pt-reqstat', false)->assertDontSee('pt-bell', false);
            $s->get('/client/dashboard')->assertOk()->assertSee($soon)->assertDontSee('pt-reqstat', false)->assertDontSee('/client/requests/new/', false);
            // Account and profile stay active.
            $s->get('/client/account')->assertOk();
            $s->get('/client/account/users')->assertOk();
        }
        foreach (RequestTypes::enabled($this->client) as $t) {
            $this->assertStringContainsString('pt-service--'.$t, $this->as($u)->get('/client/requests')->getContent());
        }
        $this->assertCount(5, RequestTypes::enabled($this->client));
    }

    public function test_every_request_url_api_and_service_call_is_refused_on_the_server_while_disabled(): void
    {
        $u = $this->user();
        $m = $this->member('500');
        // A request that existed while requests were open (synthetic), then the switch is turned off.
        $this->open(true);
        $r = RequestService::save($u->fresh(), 'member_deletion', ['member' => RequestService::memberToken($m), 'deletion_date' => '2026-12-31', 'reason' => 'resignation'], [], true);
        $this->open(false);
        $before = [ServiceRequest::count(), ServiceRequestEvent::count(), ServiceRequestFile::count()];

        $s = $this->as($u);
        foreach (['/client/requests/mine', '/client/requests/new/member_addition', '/client/requests/new/urgent', '/client/requests/'.$r->reference,
            '/client/requests/'.$r->reference.'?edit=1', '/client/notifications'] as $url) {
            $s->get($url)->assertRedirect('/client/requests');
        }
        $s->post('/client/requests/new/member_addition', ['data' => ['first_name' => 'X'], 'submit' => '1'])->assertForbidden();
        $s->post('/client/requests/new/urgent', ['data' => [], 'submit' => '1'])->assertForbidden();
        $s->post('/client/requests/'.$r->reference, ['data' => []])->assertForbidden();
        $s->post('/client/requests/'.$r->reference.'/reply', ['body' => 'hello'])->assertForbidden();
        $s->post('/client/requests/'.$r->reference.'/cancel')->assertForbidden();
        $s->postJson('/client/api/request-members', ['q' => 'TEST'])->assertForbidden();
        $s->getJson('/client/requests/mine')->assertForbidden();
        $s->post('/client/notifications/read')->assertForbidden();
        $s->get(URL::temporarySignedRoute('client.requests.file', now()->addMinutes(5), ['reference' => $r->reference, 'file' => 1]))->assertForbidden();
        // Defence in depth: the service layer refuses too, whatever the route.
        foreach ([fn () => RequestService::save($u->fresh(), 'member_addition', [], [], false),
            fn () => RequestService::clientReply($r->fresh(), $u->fresh(), 'x', []),
            fn () => RequestService::cancel($r->fresh(), $u->fresh(), null)] as $call) {
            try {
                $call();
                $this->fail('A service request call was accepted while requests are disabled.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertSame($before, [ServiceRequest::count(), ServiceRequestEvent::count(), ServiceRequestFile::count()]);
        // Data and Admin tools are intact.
        $this->assertSame('submitted', $r->fresh()->status);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]), 'web')
            ->get('/admin/portal/service-requests')->assertOk();
    }

    public function test_wafa_admin_switch_opens_requests_without_a_redeploy_and_is_audited(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        // V5.2: the switch lives on Client portal → Feature switches (with the Support and Policies switches).
        $this->actingAs($admin, 'web')->get('/admin/portal-features')->assertOk()->assertSee('Enable Service Requests');
        Livewire::actingAs($admin, 'web')->test(PortalFeatures::class)->set('data.requests', true)->call('save')->assertHasNoErrors();
        Setting::flush();
        $this->assertTrue(RequestTypes::live());
        $this->assertTrue(AuditLog::query()->where('action', 'requests.enabled')->exists());

        $u = $this->user();
        $this->as($u)->get('/client/requests')->assertOk()->assertSee('/client/requests/new/member_addition', false)->assertDontSee('pt-btn--soon', false);
        $this->as($u)->get('/client/requests/new/urgent')->assertOk();
        $this->as($u)->get('/client/requests/mine')->assertOk();

        Livewire::actingAs($admin, 'web')->test(PortalFeatures::class)->set('data.requests', false)->call('save');
        Setting::flush();
        $this->assertFalse(RequestTypes::live());
        $this->assertTrue(AuditLog::query()->where('action', 'requests.disabled')->exists());
        $this->as($u)->get('/client/requests/new/urgent')->assertRedirect('/client/requests');
        // Client users can never reach the switch.
        Auth::guard('web')->logout();
        $this->as($u)->get('/admin/portal-features')->assertRedirect();
    }

    // ------------------------------------------------------------------ estimated-addition notices

    public function test_estimated_notice_flags_follow_the_selected_records_and_never_change_amounts(): void
    {
        $this->line('100', 1000);                    // months 1–3: no addition
        $this->line('100', 500, ['month_index' => 2, 'claim_date' => '2026-06-28']);
        $this->adjusted('200', 2000);                // month 4: addition
        $this->line('200-1', 300, ['member_no' => 'M200-1']);
        $this->line('300', 0, ['month_index' => 5, 'claim_date' => '2026-09-28', 'amount_original' => 0, 'amount_offline' => 0]); // zero line, no addition
        FamilyLinker::rebuild($this->client->id);
        $before = $this->totals();
        $u = $this->user();

        $all = $this->as($u)->postJson('/client/api/overview')->assertOk()->json();
        $this->assertTrue($all['kpis']['estimated']);
        $this->assertTrue($this->as($u)->postJson('/client/api/summary', [])->json('kpis.estimated'));
        $this->assertFalse($this->as($u)->postJson('/client/api/summary', ['months' => [1, 2, 3]])->json('kpis.estimated'));
        $this->assertTrue($this->as($u)->postJson('/client/api/summary', ['months' => [4]])->json('kpis.estimated'));
        $this->assertFalse($this->as($u)->postJson('/client/api/summary', ['months' => [5]])->json('kpis.estimated'));

        $ref = fn (string $q) => $this->as($u)->postJson('/client/api/people', ['q' => $q])->json('items.0.ref');
        $p100 = $this->as($u)->postJson('/client/api/person', ['ref' => $ref('TEST PERSON 100')])->assertOk()->json();
        $this->assertFalse($p100['kpis']['estimated']);
        $p200 = $this->as($u)->postJson('/client/api/person', ['ref' => $ref('TEST PERSON 200')])->assertOk()->json();
        $this->assertTrue($p200['kpis']['estimated']);
        $this->assertTrue($p200['family']['estimated']);
        // The dependant has no adjusted line of their own; the family total does.
        $dep = $this->as($u)->postJson('/client/api/person', ['ref' => $ref('TEST PERSON 200-1')])->assertOk()->json();
        $this->assertFalse($dep['kpis']['estimated']);
        $this->assertTrue($dep['family']['estimated']);
        $this->assertFalse($this->as($u)->postJson('/client/api/person', ['ref' => $ref('TEST PERSON 200'), 'months' => [1, 2, 3]])->json('family.estimated'));

        // Nothing internal leaks: no original / offline split, no rule wording.
        foreach ([$all, $p200] as $payload) {
            $json = json_encode($payload);
            foreach (['amount_offline', 'amount_original', 'offline', 'proportional', 'exception'] as $word) {
                $this->assertStringNotContainsStringIgnoringCase('"'.$word, $json);
            }
        }
        $this->assertSame($before, $this->totals());
    }

    public function test_notice_wording_is_the_approved_text_in_english_and_arabic_and_rendered_once_per_section(): void
    {
        $this->assertSame('Displayed consumption totals include an estimated 10% addition to recorded consumption during insurance months 4–6. This estimated addition does not necessarily represent claims actually settled by the insurer.',
            __('portal.est.company', [], 'en'));
        $this->assertSame('تشمل المبالغ المعروضة زيادة تقديرية بنسبة 10% على الاستهلاكات المسجلة خلال الأشهر التأمينية الرابع والخامس والسادس، ولا تمثل هذه الزيادة بالضرورة مطالبات فعلية مسددة من شركة التأمين.',
            __('portal.est.company', [], 'ar'));
        $this->line('100', 100);
        $u = $this->user();
        foreach (['en', 'ar'] as $loc) {
            $s = $this->as($u)->withSession(['portal_locale' => $loc, 'portal_epoch' => 0]);
            // The text is delivered in the page configuration and inserted only when the API flags the selection.
            $s->get('/client/dashboard')->assertOk()->assertSee('data-est hidden', false);
            $s->get('/client/analysis')->assertOk()->assertSee('data-est hidden', false);
            $this->assertStringContainsString(json_encode(__('portal.est.family', [], $loc), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE),
                $s->get('/client/employees')->getContent());
        }
    }

    // ------------------------------------------------------------------ navigation: one place per report

    public function test_each_report_lives_in_one_section(): void
    {
        $this->line('100', 100);
        $this->member('M100');
        $u = $this->user();
        $exec = $this->as($u)->get('/client/dashboard')->assertOk();
        foreach (['data-chart="providers"', 'data-chart="plans"', 'data-chart="regions"', 'data-rank="diagnoses"', 'data-rank="services"', 'data-person-search'] as $dup) {
            $exec->assertDontSee($dup, false);
        }
        $exec->assertSee('data-chart="trend"', false)->assertSee('data-insights', false)->assertSee(route('client.analysis'), false);

        $an = $this->as($u)->get('/client/analysis')->assertOk();
        foreach (['provider', 'plan', 'region', 'sub_category', 'diagnosis'] as $k) {
            $an->assertSee('data-arank="'.$k.'"', false);
        }
        $an->assertSee('data-chart="a-monthly"', false)->assertDontSee('data-person-search', false)->assertDontSee('data-family-list', false)
            ->assertDontSee('data-person-kpis', false)->assertSee(route('client.employees'), false);

        $this->as($u)->get('/client/employees')->assertOk()->assertSee('data-emp-q', false)->assertSee('data-emp-families', false);

        $members = $this->as($u)->get('/client/active-members')->assertOk();
        $members->assertDontSee('data-mview', false)->assertDontSee('data-agg', false)->assertDontSee('data-chart', false)
            ->assertSee('"employeesUrl":"'.str_replace('/', '\/', route('client.employees')).'"', false);
        // An aggregated-only viewer reaches neither the directory nor the person views.
        $viewer = $this->user('viewer');
        $this->as($viewer)->get('/client/active-members')->assertForbidden();
        $this->as($viewer)->get('/client/dashboard')->assertOk()->assertSee('"employeesUrl":null', false);
    }

    // ------------------------------------------------------------------ Plan B owner-confirmed mapping

    public function test_owner_confirmed_plan_mapping_keeps_the_raw_value_and_amounts(): void
    {
        Catalog::for($this->client)->applyPreset('kazyon', true);
        $raw = 'Synthetic  B Initial(Owp&No Amb)';
        $this->member('900', ['plan' => $raw]);
        $this->member('901', ['plan' => 'Kazyon Plan A ( 100k )']);
        $this->line('900', 120, ['member_no' => '900', 'plan' => 'Kazyon Plan A ( 100k )']);
        Catalog::refresh($this->client->id, 'test');
        $this->assertSame('review', ValueMapping::query()->where('kind', 'plan')->where('source_key', Catalog::key($raw))->value('status'));
        $this->assertNull(Member::query()->where('member_no', '900')->value('plan_code'));
        $before = $this->totals();

        $this->assertSame(1, Artisan::call('portal:catalog', ['client' => 'kazyon', '--map' => ['plan:Z=Anything']]));
        $this->assertSame(0, Artisan::call('portal:catalog', ['client' => 'kazyon', '--map' => ['plan:B='.$raw]]));
        $m = Member::query()->where('member_no', '900')->first();
        $this->assertSame('B', $m->plan_code);
        $this->assertSame('Plan B', $m->plan_label);
        $this->assertSame($raw, $m->plan, 'the raw source value is kept');
        $this->assertSame(60000.0, Catalog::for($this->client->fresh())->plan('B')['limit']);
        $map = ValueMapping::query()->where('kind', 'plan')->where('source_key', Catalog::key($raw))->first();
        $this->assertSame(['approved', 'B', 'release'], [$map->status, $map->canonical, $map->origin]);
        $this->assertTrue(AuditLog::query()->where('action', 'catalog.mapping_approved')->exists());
        $this->assertSame($before, $this->totals());
        // Visible in the membership directory filter.
        $opts = $this->as($this->user())->postJson('/client/api/members', [])->assertOk()->json('options.plan');
        $this->assertContains('Plan B', $opts);
    }

    // ------------------------------------------------------------------ region from the line's own source value

    public function test_region_from_the_lines_own_source_value_fills_only_unlinked_lines_without_duplicates(): void
    {
        Catalog::for($this->client)->applyPreset('kazyon', true);
        $this->member('M100', ['branch' => 'KAZYON-OLD GIZA']);
        $linked = $this->line('100', 100, ['source_region' => 'Behira']);         // member link wins (exact membership number)
        $a = $this->line('700', 200, ['member_no' => 'X700', 'source_region' => 'Behira']);
        $b = $this->line('701', 300, ['member_no' => 'X701', 'source_region' => 'NEW GIZA']);
        $c = $this->line('702', 400, ['member_no' => 'X702', 'source_region' => 'HO']);
        $d = $this->line('703', 500, ['member_no' => 'X703', 'source_region' => 'Somewhere else (synthetic)']);
        $e = $this->line('704', 600, ['member_no' => 'X704']);
        $before = $this->totals();
        $summary = Catalog::refresh($this->client->id, 'test');

        $this->assertSame(['Old Giza', 'member'], [$linked->fresh()->region, $linked->fresh()->region_source]);
        $this->assertSame(['Behaira', 'file'], [$a->fresh()->region, $a->fresh()->region_source]);
        $this->assertSame('New Giza', $b->fresh()->region);
        $this->assertSame('HQ', $c->fresh()->region);
        $this->assertNull($d->fresh()->region, 'an unmapped value is never guessed');
        $this->assertNull($e->fresh()->region);
        $this->assertSame(3, $summary['claims']['region_file']);
        $this->assertSame(2, $summary['claims']['region_unlinked']);
        $this->assertSame($before, $this->totals(), 'no line added, removed or changed');
        $this->assertSame('Behira', $a->fresh()->source_region, 'the source value is kept as written');
    }

    public function test_source_region_backfill_matches_each_line_to_its_own_verified_row(): void
    {
        Catalog::for($this->client)->applyPreset('kazyon', true);
        $csv = "INDIVIDUAL#,AMOUNT PAID BY RISK CARRIER,REFERENCE,CLAIM DATE\n'X1,100,Behira,2026-05-01\nX2,200,OLD GIZA,2026-05-02\nX3,50,,2026-05-03\n";
        Storage::disk(Importer::DISK)->put('portal-imports/v51.csv', $csv);
        $this->batch->forceFill(['stored_path' => 'portal-imports/v51.csv'])->save();
        $l1 = $this->line('1', 100, ['member_no' => 'X1', 'source_row' => 2]);
        $l2 = $this->line('2', 220, ['member_no' => 'X2', 'source_row' => 3, 'amount_original' => 200, 'amount_offline' => 20, 'month_index' => 4, 'claim_date' => '2026-08-30']);
        $l3 = $this->line('3', 50, ['member_no' => 'X3', 'source_row' => 4]);
        $before = $this->totals();

        $this->assertSame(0, Artisan::call('portal:source-region', ['client' => 'kazyon', '--dry-run' => true]));
        $this->assertNull($l1->fresh()->source_region, 'a dry run writes nothing');
        $this->assertSame(0, Artisan::call('portal:source-region', ['client' => 'kazyon']));
        $this->assertSame(['Behira', 'Behaira', 'file'], [$l1->fresh()->source_region, $l1->fresh()->region, $l1->fresh()->region_source]);
        $this->assertSame(['OLD GIZA', 'Old Giza'], [$l2->fresh()->source_region, $l2->fresh()->region]);
        $this->assertNull($l3->fresh()->source_region);
        $this->assertSame($before, $this->totals());
        $this->assertTrue(AuditLog::query()->where('action', 'catalog.source_region_backfill')->exists());

        // A row that does not carry the same membership number and amount blocks the whole batch.
        Claim::query()->update(['source_region' => null]);
        $l2->forceFill(['amount_original' => 201, 'amount' => 221])->save();
        Artisan::call('portal:source-region', ['client' => 'kazyon']);
        $this->assertStringContainsString('do not match their source row', Artisan::output());
        $this->assertSame(0, Claim::query()->whereNotNull('source_region')->count());
    }

    public function test_new_imports_keep_the_source_region_without_changing_line_identity(): void
    {
        $map = Fields::guess('consumption', ['INDIVIDUAL#', 'REFERENCE2', 'REFERENCE', 'REFERENCE #', 'AMOUNT PAID BY RISK CARRIER', 'CLAIM DATE']);
        $this->assertSame(2, $map['source_region']);
        $this->assertContains('source_region', FieldAccess::NEVER_CLIENT);
    }
}

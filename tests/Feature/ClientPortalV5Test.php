<?php

namespace Tests\Feature;

use App\Mail\PortalNoticeMail;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Models\Portal\Period;
use App\Models\Portal\PortalNotification;
use App\Models\Portal\ServiceRequest;
use App\Models\Portal\ServiceRequestFile;
use App\Models\Setting;
use App\Models\User;
use App\Portal\Catalog;
use App\Portal\ClaimFilters;
use App\Portal\FamilyLinker;
use App\Portal\FamilyQuery;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use App\Portal\PrincipalResolver;
use App\Portal\Requests\Documents;
use App\Portal\Requests\RequestService;
use App\Portal\Requests\RequestTypes;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

/**
 * Portal V5: grouped navigation, Employees & Families, historical members and principal-name resolution, HO = HQ,
 * service labels, Service Requests (six types, drafts, documents, two-way messages, WAFA workflow, notifications),
 * My Profile & Security and Client-Administrator user management. All data and files are synthetic.
 */
class ClientPortalV5Test extends TestCase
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
        [$this->client, $this->policy] = $this->provision('kazyon', 'Kazyon');
        $this->client->forceFill(['member_level_access' => true, 'family_link' => 'staff_suffix'])->save();
        $this->batch = $this->batchFor($this->client, $this->policy);
        $this->members = $this->batchFor($this->client, $this->policy, 'members');
        // V5.1: service requests are off ("Coming soon") until WAFA Admin opens them; these V5 tests cover them opened.
        Setting::put(RequestTypes::FEATURES, ['requests_enabled' => true]);
    }

    /** @return array{0: Client, 1: Period} */
    protected function provision(string $slug, string $name): array
    {
        Artisan::call('portal:provision-client', ['slug' => $slug, 'name' => $name]);
        $client = Client::where('slug', $slug)->firstOrFail();
        $policy = Period::create(['client_id' => $client->id, 'name' => 'Medical policy 2026–2027', 'starts_on' => '2026-04-25', 'ends_on' => '2027-04-29']);

        return [$client, $policy];
    }

    protected function batchFor(Client $c, Period $p, string $type = 'consumption', string $status = 'published'): ImportBatch
    {
        return ImportBatch::query()->forceCreate(['client_id' => $c->id, 'period_id' => $p->id, 'type' => $type, 'status' => $status,
            'import_mode' => 'incremental', 'months' => [1, 2, 3], 'published_at' => now()]);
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

    protected function member(string $no, array $over = [], ?ImportBatch $batch = null): Member
    {
        $b = $batch ?? $this->members;

        return Member::query()->forceCreate(array_merge(['client_id' => $b->client_id, 'batch_id' => $b->id, 'published' => $b->status === 'published',
            'member_no' => $no, 'staff_no' => 'S'.$no, 'name' => 'TEST MEMBER '.$no, 'relation' => 'PRINCIPAL', 'plan' => 'Synthetic Plan B',
            'branch' => 'KAZYON-HQ', 'status' => 'active', 'row_hash' => sha1('m'.++$this->seq)], $over));
    }

    protected function user(string $role = 'client_admin', ?Client $client = null): ClientUser
    {
        return ClientUser::create(['client_id' => ($client ?? $this->client)->id, 'name' => 'User '.$role, 'email' => uniqid($role).'@example.test',
            'password' => 'Test-password-2026!', 'role' => $role]);
    }

    protected function admin(): User
    {
        return User::factory()->create(['name' => 'WAFA Admin', 'role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
    }

    protected function as(ClientUser $u)
    {
        return $this->actingAs($u->fresh(), 'client')->withSession(['portal_epoch' => (int) $u->fresh()->session_epoch]);
    }

    protected function pdf(string $name = 'letter.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    protected function totals(): array
    {
        $q = Claim::query()->where('client_id', $this->client->id)->where('published', true);

        return [(clone $q)->count(), round((float) (clone $q)->sum('amount'), 2), Member::query()->where('published', true)->count()];
    }

    /** A submitted member-deletion request for an Active Members row. */
    protected function deletion(ClientUser $u, Member $m, array $files = []): ServiceRequest
    {
        return RequestService::save($u->fresh(), 'member_deletion', ['member' => RequestService::memberToken($m), 'deletion_date' => '2026-12-31',
            'reason' => 'resignation'], $files, true);
    }

    // ------------------------------------------------------------------ 1–3. data preserved

    public function test_requests_and_v5_features_never_change_amounts_members_or_exports(): void
    {
        $this->line('100', 1200.50);
        $this->line('100-1', 300.25);
        $this->line('200', 0);
        $m = $this->member('100');
        $before = $this->totals();
        FamilyLinker::rebuild($this->client->id);
        $u = $this->user();
        $r = $this->deletion($u, $m, [[$this->pdf(), 'HR letter']]);
        RequestService::setStatus($r, $this->admin(), 'completed', 'Processed', 'processed');
        $this->assertSame($before, $this->totals(), 'claims, amounts and Active Members unchanged');
        $this->assertTrue(Member::query()->whereKey($m->id)->where('published', true)->exists(), 'a deletion request never removes the member');
        $this->as($u)->post('/client/active-members/export')->assertOk();
        foreach (['/client/api/export', '/client/export', '/client/requests/export'] as $url) {
            $this->as($u)->post($url)->assertNotFound();
        }
        $this->assertSame(0, Claim::query()->where('is_estimate', true)->count(), 'no Offline lines are created');
    }

    public function test_family_total_equals_the_sum_of_its_members(): void
    {
        $this->line('300', 500);
        $this->line('300-1', 250);
        $this->line('300-2', 125.5);
        FamilyLinker::rebuild($this->client->id);
        $u = $this->user();
        $key = Claim::query()->where('staff_no', '300')->value('family_key');
        $f = (new FamilyQuery(new ClaimFilters($u->fresh(), [])))->family($key);
        $this->assertSame(875.5, $f['total']);
        $this->assertSame(875.5, round(array_sum(array_column($f['members'], 'total')), 2));
        $this->assertSame(3, $f['size']);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}-[0-9A-F]{4}$/', $f['reference']);
    }

    // ------------------------------------------------------------------ 4–5. historical members, principal names, search

    public function test_historical_snapshots_are_retained_and_resolve_principal_names_without_name_matching(): void
    {
        $old = $this->batchFor($this->client, $this->policy, 'members', 'superseded');
        $this->member('900', ['staff_no' => "'900", 'name' => 'FORMER PRINCIPAL'], $old);
        $this->member('901', ['staff_no' => "'900-1", 'relation' => 'CHILD', 'principal_no' => '900', 'name' => 'FORMER CHILD'], $old);
        $this->line('900-1', 80, ['member_no' => '901', 'member_name' => 'FORMER CHILD']);   // only the dependant has claims
        $this->line('950-1', 40, ['member_no' => '951', 'member_name' => 'UNKNOWN CHILD']);  // nobody anywhere
        $this->member('960', ['name' => 'TEST PERSON SIMILAR']);                             // similar name must not be used
        FamilyLinker::rebuild($this->client->id);
        $keyA = Claim::query()->where('staff_no', '900-1')->value('family_key');
        $keyB = Claim::query()->where('staff_no', '950-1')->value('family_key');
        $res = new PrincipalResolver($this->client->id);
        $this->assertSame(['name' => 'FORMER PRINCIPAL', 'source' => 'history'], $res->resolve($keyA));
        $this->assertSame(['name' => null, 'source' => 'unresolved'], $res->resolve($keyB));
        $this->assertSame(1, Member::query()->where('published', true)->count(), 'historical rows never count as active');

        $u = $this->user();
        $fams = $this->as($u)->postJson('/client/api/families')->assertOk()->json('data');
        $a = collect($fams)->firstWhere('key', $keyA);
        $this->assertSame('FORMER PRINCIPAL', $a['principal']);
        $this->assertSame('history', $a['principal_source']);
        $this->assertArrayNotHasKey('principal', collect($fams)->firstWhere('key', $keyB));
        $this->as($u)->get('/client/active-members')->assertOk()->assertDontSee('FORMER PRINCIPAL');
    }

    public function test_employee_search_finds_by_name_member_and_staff_number_without_status(): void
    {
        $this->line('400', 90, ['member_status' => 'deleted', 'member_name' => 'TEST LEAVER']);
        FamilyLinker::rebuild($this->client->id);
        $u = $this->user('analyst');
        $this->as($u)->get('/client/employees')->assertOk()->assertSee('data-emp-q', false);
        foreach (['LEAVER', 'M400', '400'] as $q) {
            $items = $this->as($u)->postJson('/client/api/people', ['q' => $q])->assertOk()->json('items');
            $this->assertNotEmpty($items, $q);
            $this->assertStringNotContainsString('deleted', json_encode($items));
        }
        $this->as($this->user('viewer'))->get('/client/employees')->assertForbidden();
    }

    // ------------------------------------------------------------------ 6–8. regions, plans, services

    public function test_ho_alias_maps_to_hq_and_staff_linkage_adds_regions_without_duplicating_lines(): void
    {
        $this->member('500', ['staff_no' => "'500", 'branch' => 'KAZYON HO']);
        $this->line('500', 100, ['member_no' => 'X-NOT-IN-LIST']);  // only the staff number matches (with the spreadsheet marker)
        $before = $this->totals();
        $c = Catalog::for($this->client->fresh());
        $c->applyPreset('kazyon', true);
        Catalog::refresh($this->client->id, 'test');
        $this->assertSame('HQ', Member::query()->where('member_no', '500')->value('region'));
        $line = Claim::query()->where('staff_no', '500')->first();
        $this->assertSame('HQ', $line->region);
        $this->assertSame('staff', $line->region_source);
        $this->assertSame($before, $this->totals());

        $this->member('501', ['branch' => 'KAZYON HEAD OFFICE (synthetic)']);
        $this->assertSame(0, Artisan::call('portal:catalog', ['client' => 'kazyon', '--alias' => ['region:HQ=KAZYON HEAD OFFICE (synthetic)']]));
        Catalog::refresh($this->client->id, 'test');
        $this->assertSame('HQ', Member::query()->where('member_no', '501')->value('region'), 'owner-confirmed alias');
    }

    public function test_ambiguous_plan_text_stays_unmapped_and_service_labels_are_readable(): void
    {
        $this->member('600', ['plan' => 'Kazyon  B Initial(synthetic)']);
        $this->line('600', 10);
        $c = Catalog::for($this->client->fresh());
        $c->applyPreset('kazyon', true);
        Catalog::refresh($this->client->id, 'test');
        $this->assertNull(Member::query()->where('member_no', '600')->value('plan_code'), 'no tier is guessed');
        $u = $this->user();
        $this->as($u)->get('/client/dashboard')->assertOk()->assertSee('Outpatient services (radiology, labs, physiotherapy \u0026 other)', false);
        $this->assertSame('Ambulatory', Claim::query()->where('staff_no', '600')->value('sub_category'), 'original value kept');
    }

    // ------------------------------------------------------------------ 9–11. request types, drafts, validation, files

    public function test_every_request_type_can_be_drafted_and_submitted_with_validation(): void
    {
        [$other, $otherPolicy] = $this->provision('otherco', 'Other Co');
        $ob = $this->batchFor($other, $otherPolicy, 'members');
        $foreign = $this->member('O1', [], $ob);
        $m = $this->member('700');
        $u = $this->user('analyst');
        $token = RequestService::memberToken($m);
        $cases = [
            'member_addition' => ['full_name' => 'NEW TEST CHILD', 'relation' => 'child', 'principal' => $token, 'gender' => 'female', 'date_of_birth' => '2020-01-01',
                'effective_date' => '2027-01-01', 'plan' => (string) array_key_first(RequestTypes::options($this->client, 'plan', ['plan', true, []]))],
            'member_deletion' => ['member' => $token, 'deletion_date' => '2026-12-31', 'reason' => 'resignation'],
            'urgent' => ['underlying' => 'insurance_approval', 'urgency_reason' => 'Admission tomorrow', 'required_by' => '2026-12-22T09:00', 'member' => $token,
                'provider' => 'Test Hospital', 'details' => 'Approval needed'],
            'death_claim' => ['member_name' => 'NOT IN LIST PERSON', 'date_of_death' => '2026-12-01', 'policy_kind' => 'group_life'],
            'disability_claim' => ['member' => $token, 'event_date' => '2026-10-01', 'policy_kind' => 'unknown', 'details' => 'Report attached'],
        ];
        $refs = [];
        foreach ($cases as $type => $data) {
            $this->as($u)->get('/client/requests/new/'.$type)->assertOk();
            // Draft with almost nothing is allowed.
            $this->as($u)->post('/client/requests/new/'.$type, ['action' => 'draft', 'data' => []])->assertRedirect();
            // Submission without the required fields is rejected.
            $this->as($u)->post('/client/requests/new/'.$type, ['action' => 'submit', 'data' => []])->assertSessionHasErrors();
            $files = in_array($type, ['death_claim', 'life_claim', 'disability_claim'], true) ? ['files' => [$this->pdf()], 'labels' => ['Claim form']] : [];
            $res = $this->as($u)->post('/client/requests/new/'.$type, ['action' => 'submit', 'data' => $data] + $files);
            $res->assertSessionHasNoErrors()->assertRedirect();
            $r = ServiceRequest::query()->where('type', $type)->where('status', 'submitted')->firstOrFail();
            $refs[] = $r->reference;
            $this->assertMatchesRegularExpression('/^SR-2026-\d{5}$/', $r->reference);
        }
        $this->assertCount(5, array_unique($refs));
        // V5.2: the generic life insurance claim stays in the engine but is no longer offered to clients.
        $this->as($u)->get('/client/requests/new/life_claim')->assertNotFound();
        $this->assertSame('urgent', ServiceRequest::query()->where('type', 'urgent')->value('priority'));
        $this->assertSame('TEST MEMBER 700', ServiceRequest::query()->where('type', 'member_deletion')->where('status', 'submitted')->value('subject_name'));
        $this->assertSame(5, ServiceRequest::query()->where('status', 'draft')->count(), 'drafts saved separately');

        $this->travel(2)->minutes(); // the portal-requests rate limit (20 per minute) is not what is tested here
        // A claim requires documents; duplicates of an open request are refused.
        $this->as($u)->post('/client/requests/new/disability_claim', ['action' => 'submit', 'data' => $cases['disability_claim']])->assertSessionHasErrors('files');
        $this->as($u)->post('/client/requests/new/member_deletion', ['action' => 'submit', 'data' => $cases['member_deletion']])->assertSessionHasErrors('duplicate');
        // A token for a member of another client is rejected.
        $this->as($u)->post('/client/requests/new/member_deletion', ['action' => 'submit', 'data' => ['member' => RequestService::memberToken($foreign),
            'deletion_date' => '2026-12-31', 'reason' => 'resignation']])->assertSessionHasErrors('data.member');
    }

    public function test_documents_are_validated_stored_privately_and_downloaded_only_with_a_signed_authorised_link(): void
    {
        $m = $this->member('710');
        $u = $this->user('analyst');
        $r = $this->deletion($u, $m, [[$this->pdf('../../etc/passwd<script>.pdf'), 'HR letter']]);
        $f = $r->files()->first();
        $this->assertSame('passwd_script.pdf', $f->original_name, 'no path or markup in filenames');
        $this->assertStringStartsWith('service-requests/'.$this->client->id.'/', $f->path);
        $this->assertTrue(Storage::disk(Documents::DISK)->exists($f->path));
        $this->assertStringNotContainsString('public', Storage::disk(Documents::DISK)->path($f->path));

        foreach ([['x.exe', 'MZ...'], ['fake.pdf', 'not a pdf'], ['js.pdf', "%PDF-1.4\n/JavaScript (app.alert(1))"], ['a.html', '<html>']] as [$name, $content]) {
            try {
                Documents::check(UploadedFile::fake()->createWithContent($name, $content));
                $this->fail("$name accepted");
            } catch (RuntimeException $e) {
                $this->assertStringStartsWith('portal.req.file_errors.', $e->getMessage());
            }
        }

        $url = URL::temporarySignedRoute('client.requests.file', now()->addMinutes(10), ['reference' => $r->reference, 'file' => $f->id]);
        $this->as($u)->get($url)->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->as($u)->get(route('client.requests.file', ['reference' => $r->reference, 'file' => $f->id]))->assertForbidden();
        Auth::guard('client')->logout();
        $this->flushSession()->get($url)->assertRedirect();
        $this->assertTrue(AuditLog::query()->where('action', 'request.file_downloaded')->exists());
        // Internal (WAFA-only) files are never downloadable by the client.
        RequestService::uploadResponse($r, $this->admin(), [$this->pdf('insurer.pdf')], 'Insurer', true);
        $internal = ServiceRequestFile::query()->where('visibility', 'internal')->firstOrFail();
        $this->as($u)->get(URL::temporarySignedRoute('client.requests.file', now()->addMinutes(10), ['reference' => $r->reference, 'file' => $internal->id]))->assertNotFound();
    }

    // ------------------------------------------------------------------ 12–15. tenancy, workflow, messages, notes

    public function test_cross_client_and_cross_user_access_is_denied(): void
    {
        $m = $this->member('720');
        $author = $this->user('analyst');
        $r = $this->deletion($author, $m);
        $draft = RequestService::save($author->fresh(), 'member_addition', ['full_name' => 'DRAFT ONLY'], [], false);
        [$other] = $this->provision('otherco', 'Other Co');
        $outsider = $this->user('client_admin', $other);
        $colleague = $this->user('analyst');
        $clientAdmin = $this->user('client_admin');
        $this->as($outsider)->get('/client/requests/'.$r->reference)->assertNotFound();
        $this->as($colleague)->get('/client/requests/'.$r->reference)->assertNotFound();
        $this->as($clientAdmin)->get('/client/requests/'.$r->reference)->assertOk();
        $this->as($clientAdmin)->get('/client/requests/'.$draft->reference)->assertNotFound('drafts stay private to their author');
        $this->as($this->user('viewer'))->get('/client/requests')->assertForbidden();
        $this->as($outsider)->postJson('/client/api/request-members', ['q' => 'TEST MEMBER'])->assertOk()->assertJsonCount(0, 'items');
        $this->as($outsider)->post('/client/requests/'.$r->reference.'/reply', ['body' => 'x'])->assertNotFound();
    }

    public function test_wafa_workflow_messages_private_notes_and_insurer_outcome_evidence(): void
    {
        $m = $this->member('730');
        $u = $this->user('analyst');
        $wafa = $this->admin();
        $r = $this->deletion($u, $m);
        RequestService::assign($r, $wafa, $wafa->id);
        RequestService::reply($r->fresh(), $wafa, 'PRIVATE NOTE TEXT', [], true);
        RequestService::requestDocuments($r->fresh(), $wafa, 'Please upload the signed HR letter');
        $this->assertSame('info_required', $r->fresh()->status);
        $page = $this->as($u)->get('/client/requests/'.$r->reference)->assertOk();
        $page->assertSee('Please upload the signed HR letter')->assertDontSee('PRIVATE NOTE TEXT')->assertDontSee($wafa->name)->assertSee('WAFA team');

        $this->as($u)->post('/client/requests/'.$r->reference.'/reply', ['body' => 'Here it is', 'files' => [$this->pdf()], 'labels' => ['HR letter']])->assertRedirect();
        $this->assertSame('under_review', $r->fresh()->status, 'a response returns the request to review');
        RequestService::reply($r->fresh(), $wafa, 'Thanks, processing now');
        $this->as($u)->get('/client/requests/'.$r->reference)->assertSee('Here it is')->assertSee('Thanks, processing now');

        try {
            RequestService::setStatus($r->fresh(), $wafa, 'completed', null, 'insurer_approved');
            $this->fail('insurer outcome without evidence accepted');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('insurer', $e->getMessage());
        }
        try {
            RequestService::setStatus($r->fresh(), $wafa, 'rejected');
            $this->fail('rejection without reason accepted');
        } catch (RuntimeException) {
        }
        RequestService::setStatus($r->fresh(), $wafa, 'sent_to_insurer', 'Sent');
        RequestService::uploadResponse($r->fresh(), $wafa, [$this->pdf('insurer.pdf')], 'Insurer response', false);
        RequestService::setStatus($r->fresh(), $wafa, 'completed', null, 'insurer_approved', 'Approved by the insurer');
        $this->as($u)->get('/client/requests/'.$r->reference)->assertSee('Approved by the insurer')->assertSee('Completed');
        $this->as($u)->post('/client/requests/'.$r->reference.'/reply', ['body' => 'late'])->assertSessionHasErrors('body');
        $this->assertGreaterThanOrEqual(6, AuditLog::query()->where('action', 'like', 'request.%')->count());

        // Admin screens: list + detail render, private note visible to WAFA.
        $this->actingAs($wafa, 'web')->get('/admin/portal/service-requests?tab=all')->assertOk()->assertSee($r->reference);
        $this->actingAs($wafa, 'web')->get('/admin/portal/service-requests/'.$r->id)->assertOk()->assertSee('PRIVATE NOTE TEXT')->assertSee('INTERNAL');
    }

    // ------------------------------------------------------------------ 16. notifications

    public function test_notifications_are_sent_once_without_personal_content_and_mail_failure_is_harmless(): void
    {
        Mail::fake();
        Setting::put(MailSettings::GROUP, ['enabled' => true, 'notify_email' => 'ops@example.test']);
        Setting::flush();
        $m = $this->member('740', ['name' => 'SECRET PATIENT NAME']);
        $u = $this->user('analyst');
        $wafa = $this->admin();
        $r = $this->deletion($u, $m);
        Mail::assertSent(PortalNoticeMail::class, fn ($mail) => $mail->hasTo('ops@example.test'));
        RequestService::requestDocuments($r->fresh(), $wafa, 'Need letter');
        RequestService::requestDocuments($r->fresh(), $wafa, 'Need letter');
        $this->assertSame(1, PortalNotification::query()->where('client_user_id', $u->id)->where('kind', 'documents_requested')->count(), 'no duplicates');
        Mail::assertSent(PortalNoticeMail::class, function (PortalNoticeMail $mail) use ($u) {
            if (! $mail->hasTo($u->email)) {
                return false;
            }
            $html = $mail->render();

            return ! str_contains($html, 'SECRET PATIENT NAME') && ! str_contains($html, 'Need letter') && str_contains($html, '/client/requests/');
        });
        $this->assertSame(1, $wafa->notifications()->count(), 'WAFA in-app notification');
        $this->as($u)->get('/client/notifications')->assertOk()->assertSee($r->reference);
    }

    // ------------------------------------------------------------------ 17–19. profile, password, roles

    public function test_password_change_requires_the_current_password_and_ends_other_sessions(): void
    {
        Mail::fake();
        $u = $this->user('analyst');
        $this->as($u)->post('/client/account/password', ['current_password' => 'wrong', 'password' => 'New-password-2027!', 'password_confirmation' => 'New-password-2027!'])
            ->assertSessionHasErrors('current_password', null, 'password');
        $this->as($u)->post('/client/account/password', ['current_password' => 'Test-password-2026!', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password', null, 'password');
        $this->as($u)->post('/client/account/password', ['current_password' => 'Test-password-2026!', 'password' => 'New-password-2027!', 'password_confirmation' => 'New-password-2027!'])
            ->assertRedirect('/client/account');
        $fresh = $u->fresh();
        $this->assertTrue(Hash::check('New-password-2027!', $fresh->password));
        $this->assertSame(1, (int) $fresh->session_epoch);
        // Another session (older epoch) is signed out.
        $this->actingAs($fresh, 'client')->withSession(['portal_epoch' => 0])->get('/client/dashboard')->assertRedirect('/client/login');
        $this->assertTrue(AuditLog::query()->where('action', 'account.password_changed')->exists());
        Mail::assertNotSent(PortalNoticeMail::class, fn ($m) => str_contains($m->render(), 'New-password-2027!'));
    }

    public function test_profile_cannot_change_role_or_tenant_and_email_change_needs_verification(): void
    {
        Mail::fake();
        Setting::put(MailSettings::GROUP, ['enabled' => true]);
        Setting::flush();
        $u = $this->user('viewer');
        [$other] = $this->provision('otherco', 'Other Co');
        $this->as($u)->post('/client/account/profile', ['name' => 'Renamed', 'locale' => 'ar', 'role' => 'client_admin', 'client_id' => $other->id])->assertRedirect();
        $fresh = $u->fresh();
        $this->assertSame(['Renamed', 'ar', 'viewer', $this->client->id], [$fresh->name, $fresh->locale, $fresh->role, $fresh->client_id]);
        $old = $fresh->email;
        $this->as($u)->post('/client/account/email', ['email' => 'new-address@example.test', 'current_password' => 'Test-password-2026!'])->assertRedirect();
        $this->assertSame($old, $u->fresh()->email, 'unchanged until verified');
        $link = null;
        Mail::assertSent(PortalNoticeMail::class, function ($m) use (&$link) {
            if ($m->hasTo('new-address@example.test')) {
                $link = $m->url;
            }

            return true;
        });
        $this->get($link)->assertRedirect();
        $this->assertSame('new-address@example.test', $u->fresh()->email);
        $this->get($link)->assertRedirect();
    }

    public function test_client_admin_can_invite_only_lower_roles_and_has_no_admin_panel_access(): void
    {
        Mail::fake();
        Setting::put(MailSettings::GROUP, ['enabled' => true]);
        Setting::flush();
        $ca = $this->user('client_admin');
        $analyst = $this->user('analyst');
        $this->as($analyst)->get('/client/account/users')->assertForbidden();
        $this->as($ca)->get('/client/account/users')->assertOk();
        $this->as($ca)->post('/client/account/users', ['name' => 'X', 'email' => 'x@example.test', 'role' => 'client_admin', 'locale' => 'en'])->assertSessionHasErrors('role', null, 'invite');
        $this->as($ca)->post('/client/account/users', ['name' => 'Invited', 'email' => 'invited@example.test', 'role' => 'analyst', 'locale' => 'en'])->assertRedirect();
        $inv = ClientUser::query()->where('email', 'invited@example.test')->firstOrFail();
        $this->assertSame([$this->client->id, 'analyst'], [$inv->client_id, $inv->role]);
        $this->assertTrue($inv->pendingSetup());
        $this->post('/client/login', ['email' => 'invited@example.test', 'password' => 'anything'])->assertSessionHasErrors('email');
        $link = null;
        Mail::assertSent(PortalNoticeMail::class, function ($m) use (&$link) {
            if ($m->hasTo('invited@example.test')) {
                $link = $m->url;
            }

            return true;
        });
        $this->get($link)->assertOk();
        $this->post($link, ['password' => 'Chosen-password-2027!', 'password_confirmation' => 'Chosen-password-2027!'])->assertRedirect('/client/login');
        $this->assertFalse($inv->fresh()->pendingSetup());
        // Cannot deactivate themselves or another client admin.
        $this->as($ca)->post('/client/account/users/'.$ca->id)->assertSessionHasErrors('users');
        $this->as($ca)->post('/client/account/users/'.$this->user('client_admin')->id)->assertSessionHasErrors('users');
        $this->as($ca)->post('/client/account/users/'.$analyst->id)->assertRedirect();
        $this->assertFalse($analyst->fresh()->is_active);
        // Client users never reach the WAFA admin panel.
        $this->as($ca)->get('/admin')->assertRedirect();
    }

    // ------------------------------------------------------------------ 20. pages render (EN/AR)

    public function test_new_pages_render_in_english_and_arabic_with_grouped_navigation(): void
    {
        $this->line('800', 50);
        $m = $this->member('800');
        $u = $this->user();
        $r = $this->deletion($u, $m);
        foreach (['en', 'ar'] as $loc) {
            $s = $this->as($u)->withSession(['portal_locale' => $loc, 'portal_epoch' => 0]);
            foreach (['/client/dashboard', '/client/employees', '/client/active-members', '/client/requests', '/client/requests/mine', '/client/requests/'.$r->reference,
                '/client/requests/new/urgent', '/client/account', '/client/account/users', '/client/notifications'] as $url) {
                $res = $s->get($url)->assertOk();
                $res->assertSee('data-drawer-open', false)->assertSee('pt-nav__group', false);
            }
            $s->get('/client/dashboard')->assertSee($loc === 'ar' ? 'طلبات الخدمة' : 'Service requests')->assertDontSee('data-k="through"', false);
        }
    }
}

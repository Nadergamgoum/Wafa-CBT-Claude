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
use App\Models\Portal\Policy;
use App\Models\Portal\PolicyBenefit;
use App\Models\Portal\PolicyDocument;
use App\Models\Portal\ServiceRequest;
use App\Models\Portal\SupportEvent;
use App\Models\Portal\SupportFile;
use App\Models\Portal\SupportTicket;
use App\Models\Setting;
use App\Models\User;
use App\Portal\Features;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use App\Portal\Requests\Documents;
use App\Portal\Requests\RequestTypes;
use App\Portal\Support\SupportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Portal V5.2: one "Insurance Analytics" entry with Overview / Detailed tabs, the compact estimated-consumption line,
 * a neutral claim icon, Life Insurance Claims without the generic card, and three independent WAFA switches
 * (Service Requests, Support Center Tickets, Policy & Benefits Content) — previews always visible, every operation
 * refused on the server while a switch is off. Synthetic data only.
 */
class ClientPortalV52Test extends TestCase
{
    use RefreshDatabase;

    protected Client $client;

    protected Client $other;

    protected Period $policy;

    protected ImportBatch $batch;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flush();
        config(['portal.enabled' => true, 'portal.demo_data' => false]);
        $this->travelTo('2026-12-20 10:00:00');
        InsuranceMonths::flush();
        Storage::fake(Importer::DISK);
        Storage::fake(Documents::DISK);
        Artisan::call('portal:provision-client', ['slug' => 'synthco', 'name' => 'Synthetic Co']);
        Artisan::call('portal:provision-client', ['slug' => 'otherco', 'name' => 'Other Co']);
        $this->client = Client::where('slug', 'synthco')->firstOrFail();
        $this->other = Client::where('slug', 'otherco')->firstOrFail();
        // Synthetic plan catalog (codes and limits are test values, not any client's contract).
        $this->client->forceFill(['member_level_access' => true, 'catalog' => array_merge((array) $this->client->catalog, ['plans' => [
            ['code' => 'ZQ', 'label' => 'Plan ZQ', 'limit' => 12345], ['code' => 'ZR', 'label' => 'Plan ZR', 'limit' => 67890], ['code' => 'ZS', 'label' => 'Plan ZS'], ['code' => 'ZT', 'label' => 'Plan ZT', 'limit' => 500], ['code' => 'ZT+', 'label' => 'Plan ZT+', 'limit' => 500],
        ]])])->save();
        $this->policy = Period::create(['client_id' => $this->client->id, 'name' => 'Synthetic policy', 'starts_on' => '2026-04-25', 'ends_on' => '2027-04-29']);
        $this->batch = ImportBatch::query()->forceCreate(['client_id' => $this->client->id, 'period_id' => $this->policy->id, 'type' => 'consumption',
            'status' => 'published', 'import_mode' => 'incremental', 'months' => [1, 2, 3, 4, 5, 6], 'published_at' => now()]);
    }

    protected function line(string $staff, float $amount, array $over = []): Claim
    {
        return Claim::query()->forceCreate(array_merge([
            'client_id' => $this->client->id, 'batch_id' => $this->batch->id, 'period_id' => $this->policy->id, 'published' => true,
            'month_index' => 1, 'claim_date' => '2026-05-01', 'member_no' => 'M'.$staff, 'staff_no' => $staff, 'member_name' => 'TEST PERSON '.$staff,
            'relation' => 'PRINCIPAL', 'plan' => 'ZQ', 'sub_category' => 'Ambulatory', 'provider' => 'Test Clinic',
            'amount' => $amount, 'row_hash' => sha1('l'.++$this->seq),
        ], $over));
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

    protected function in(ClientUser $u, string $loc)
    {
        return $this->actingAs($u->fresh(), 'client')->withSession(['portal_epoch' => (int) $u->fresh()->session_epoch, 'portal_locale' => $loc]);
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
    }

    protected function flag(string $feature, bool $on): void
    {
        Features::set($feature, $on);
        Setting::flush();
    }

    protected function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('note.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    protected function totals(): array
    {
        $q = Claim::query()->where('client_id', $this->client->id)->where('published', true);

        return [(clone $q)->count(), round((float) (clone $q)->sum('amount'), 4), round((float) (clone $q)->sum('amount_offline'), 4), Member::query()->count()];
    }

    // ------------------------------------------------------------------ navigation and analytics

    public function test_one_insurance_analytics_entry_with_two_tabs_and_the_sidebar_order(): void
    {
        $u = $this->user();
        foreach (['en', 'ar'] as $loc) {
            $s = $this->in($u, $loc);
            $html = $s->get('/client/dashboard')->assertOk()->getContent();
            $nav = substr($html, strpos($html, '<nav'), strpos($html, '</nav>') - strpos($html, '<nav'));
            // One sidebar entry for analytics; the detailed view is a tab, not a second sidebar link.
            $this->assertSame(1, substr_count($nav, 'href="'.route('client.dashboard').'"'));
            $this->assertSame(0, substr_count($nav, 'href="'.route('client.analysis').'"'));
            $order = [route('client.dashboard'), route('client.employees'), route('client.members'), route('client.requests.index'), route('client.support.index'),
                route('client.policies'), route('client.account')];
            $pos = array_map(fn ($r) => strpos($nav, 'href="'.$r.'"'), $order);
            $this->assertNotContains(false, $pos);
            $sorted = $pos;
            sort($sorted);
            $this->assertSame($sorted, $pos, 'sidebar order');
            // Three "Coming soon" modules while every switch is off.
            $this->assertSame(3, substr_count($nav, __('portal.soon_badge', [], $loc)));

            foreach (['/client/dashboard' => route('client.dashboard'), '/client/analysis' => route('client.analysis')] as $page => $current) {
                $p = $s->get($page)->assertOk();
                $p->assertSee('pt-ws__tabs', false)->assertSee(__('portal.ws.overview', [], $loc))->assertSee(__('portal.ws.detail', [], $loc));
                $this->assertMatchesRegularExpression('#href="'.preg_quote($current, '#').'"[^>]*aria-current="page"#', $p->getContent());
                // The analytics parent stays highlighted on both tabs.
                $this->assertMatchesRegularExpression('#<a[^>]*href="'.preg_quote(route('client.dashboard'), '#').'"[^>]*class="[^"]*is-active#', $p->getContent());
            }
        }
    }

    public function test_compact_estimated_line_is_configured_and_amounts_never_change(): void
    {
        $this->line('100', 1000);
        $this->line('200', 2200, ['month_index' => 4, 'claim_date' => '2026-08-30', 'amount_original' => 2000, 'amount_offline' => 200]);
        $before = $this->totals();
        $u = $this->user();
        foreach (['en', 'ar'] as $loc) {
            $html = $this->in($u, $loc)->get('/client/dashboard')->getContent();
            $this->assertStringContainsString(json_encode(__('portal.est.short', [], $loc), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), $html);
        }
        $this->assertSame('Includes estimated offline consumption.', __('portal.est.short', [], 'en'));
        $this->assertSame('يشمل الإجمالي استهلاكات أوفلاين تقديرية.', __('portal.est.short', [], 'ar'));
        // Shown only where the selected totals include an addition (flags from the server).
        $this->assertTrue($this->as($u)->postJson('/client/api/summary', [])->json('kpis.estimated'));
        $this->assertFalse($this->as($u)->postJson('/client/api/summary', ['months' => [1]])->json('kpis.estimated'));
        $this->assertEqualsWithDelta(3200, $this->as($u)->postJson('/client/api/overview')->json('kpis.total'), 0.001);
        // The popover is an accessible disclosure (button + aria-expanded/controls, Escape closes).
        $js = file_get_contents(resource_path('js/portal/core.js'));
        foreach (['class="pt-estinfo"', 'aria-expanded="false"', 'aria-controls=', 'role="note"', "'Escape'"] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }
        $this->assertSame($before, $this->totals());
    }

    public function test_death_claim_icon_is_a_neutral_document_and_no_generic_life_claim_card(): void
    {
        $icon = file_get_contents(resource_path('views/portal/partials/icon.blade.php'));
        $this->assertStringContainsString("'claim_doc'", $icon);
        $this->assertStringNotContainsString('M12 2v20M5 8h14', $icon, 'no cross shape');
        $this->assertSame('claim_doc', RequestTypes::all()['death_claim']['icon']);
        // The generic type stays defined (records and Admin keep working) but is not offered.
        $this->assertArrayHasKey('life_claim', RequestTypes::all());
        $this->assertArrayNotHasKey('life_claim', RequestTypes::enabled($this->client));
        $this->assertSame(['member_addition', 'member_deletion', 'urgent', 'death_claim', 'disability_claim'], array_values(RequestTypes::enabled($this->client)));

        $u = $this->user();
        foreach (['en', 'ar'] as $loc) {
            $html = $this->in($u, $loc)->get('/client/requests')->assertOk()->getContent();
            $this->assertSame(5, substr_count($html, 'pt-service pt-service--'));
            $this->assertStringNotContainsString('pt-service--life_claim', $html);
            $this->assertStringContainsString(__('portal_req.groups.life', [], $loc), $html);
            $this->assertStringContainsString(__('portal.soon_prepared', [], $loc), $html);
            $this->assertSame(5, substr_count($html, 'pt-soon pt-soon--sm'));
        }
        $this->assertSame('هذه الخدمة قيد التجهيز وستتاح قريبًا.', __('portal.soon_prepared', [], 'ar'));
    }

    public function test_request_submissions_are_blocked_while_the_switch_is_off(): void
    {
        $u = $this->user();
        $this->as($u)->post('/client/requests/new/urgent', ['subject' => 'x', 'details' => 'y'])->assertForbidden();
        $this->as($u)->get('/client/requests/new/death_claim')->assertRedirect('/client/requests');
        $this->assertSame(0, ServiceRequest::query()->count());
    }

    // ------------------------------------------------------------------ Support Center

    public function test_support_preview_is_explorable_and_every_operation_is_refused_while_off(): void
    {
        $u = $this->user();
        foreach (['en', 'ar'] as $loc) {
            $html = $this->in($u, $loc)->get('/client/support')->assertOk()->getContent();
            $this->assertSame(7, substr_count($html, '<article class="pt-feature'));
            $this->assertStringContainsString(__('portal.soon_prepared', [], $loc), $html);
            $this->assertStringContainsString('pt-btn--soon" disabled', $html);
            $this->assertStringNotContainsString('<form', substr($html, strpos($html, '<main')));
            $this->assertStringNotContainsString('ST-20', $html);
        }
        foreach (['/client/support/tickets', '/client/support/new', '/client/support/tickets/ST-2026-00001'] as $url) {
            $this->as($u)->get($url)->assertRedirect('/client/support');
            $this->as($u)->getJson($url)->assertForbidden();
        }
        $this->as($u)->post('/client/support/new', ['category' => 'general', 'subject' => 'S', 'description' => 'D'])->assertForbidden();
        $this->as($u)->post('/client/support/tickets/ST-2026-00001/reply', ['body' => 'x'])->assertForbidden();
        $this->as($u)->get('/client/support/tickets/ST-2026-00001/files/1')->assertForbidden();
        try {
            SupportService::open($u->fresh(), ['category' => 'general', 'subject' => 'S', 'description' => 'D']);
            $this->fail('service must refuse');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(0, SupportTicket::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, SupportEvent::query()->withoutGlobalScopes()->count());
    }

    public function test_support_tickets_work_end_to_end_when_switched_on_with_private_notes_and_tenant_isolation(): void
    {
        $this->flag('support', true);
        $admin = $this->admin();
        $u = $this->user();
        $colleague = $this->user('viewer');
        $foreign = $this->user('client_admin', $this->other);

        $this->as($u)->get('/client/support')->assertOk()->assertDontSee('pt-btn--soon', false)->assertSee('/client/support/new', false);
        $this->as($u)->get('/client/support/new')->assertOk();
        $this->as($u)->post('/client/support/new', ['category' => 'general', 'priority' => 'high', 'subject' => 'Synthetic question', 'description' => 'Synthetic description',
            'files' => [$this->pdf()]])->assertSessionHasNoErrors()->assertRedirect();
        $t = SupportTicket::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertMatchesRegularExpression('/^ST-2026-\d{5}$/', $t->reference);
        $this->assertSame($this->client->id, $t->client_id);
        $this->assertSame('new', $t->status);
        $file = SupportFile::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertFalse(str_contains($file->path, 'public'), 'stored privately');
        Storage::disk(Documents::DISK)->assertExists($file->path);

        SupportService::respond($t->fresh(), $admin, 'Visible answer');
        SupportService::respond($t->fresh(), $admin, 'Secret internal note', true);
        SupportService::requestInfo($t->fresh(), $admin, 'Please send more detail');
        $this->assertSame('awaiting_client', $t->fresh()->status);

        $show = $this->as($u)->get('/client/support/tickets/'.$t->reference)->assertOk();
        $show->assertSee('Visible answer')->assertSee('Please send more detail')->assertDontSee('Secret internal note');
        $this->as($u)->post('/client/support/tickets/'.$t->reference.'/reply', ['body' => 'Here is the detail'])->assertRedirect();
        $this->assertSame('open', $t->fresh()->status);
        $this->as($u)->get('/client/support/tickets/'.$t->reference.'/files/'.$file->id)->assertOk();

        // A viewer only sees their own tickets; another client never sees it.
        $this->as($colleague)->get('/client/support/tickets/'.$t->reference)->assertNotFound();
        $this->as($foreign)->get('/client/support/tickets/'.$t->reference)->assertNotFound();
        $this->as($foreign)->get('/client/support/tickets/'.$t->reference.'/files/'.$file->id)->assertNotFound();
        $this->as($foreign)->post('/client/support/tickets/'.$t->reference.'/reply', ['body' => 'x'])->assertNotFound();
        $this->as($foreign)->get('/client/support/tickets')->assertOk()->assertDontSee($t->reference);

        Auth::guard('client')->logout(); // admin actions run outside any client session
        SupportService::close($t->fresh(), $admin);
        $this->as($u)->post('/client/support/tickets/'.$t->reference.'/reply', ['body' => 'late'])->assertStatus(422);
        SupportService::reopen($t->fresh(), $admin);
        $this->assertFalse($t->fresh()->isClosed());
        foreach (['support.opened', 'support.reply', 'support.note', 'support.client_reply'] as $a) {
            $this->assertTrue(AuditLog::query()->where('action', $a)->exists(), $a);
        }
        $this->actingAs($admin, 'web')->get('/admin/portal/support-tickets')->assertOk()->assertSee($t->reference);
        Auth::guard('web')->logout();
        $this->as($u)->get('/admin/portal/support-tickets')->assertRedirect();
    }

    // ------------------------------------------------------------------ Policies & Benefits

    public function test_policies_preview_shows_catalog_plans_and_nothing_invented(): void
    {
        $u = $this->user();
        foreach (['en', 'ar'] as $loc) {
            $html = $this->in($u, $loc)->get('/client/policies')->assertOk()->getContent();
            $this->assertStringContainsString(__('portal.pol.plan', ['code' => 'ZQ'], $loc), $html);
            $this->assertStringContainsString('EGP 12,345', $html);
            $this->assertStringContainsString('EGP 67,890', $html);
            $this->assertStringContainsString(__('portal.pol.limit_tbc', [], $loc), $html);
            $this->assertLessThan(strpos($html, 'data-plan="ZQ"'), strpos($html, 'data-plan="ZR"'), 'highest limit first');
            $this->assertLessThan(strpos($html, 'data-plan="ZT"'), strpos($html, 'data-plan="ZT+"'), 'the + tier before its base plan');
            $this->assertStringContainsString(__('portal.pol.medical', [], $loc), $html);
            $this->assertStringContainsString(__('portal.pol.life', [], $loc), $html);
            $this->assertStringContainsString(__('portal.soon_prepared', [], $loc), $html);
            $this->assertStringNotContainsString('pt-policy__facts', $html);
        }
    }

    public function test_published_policy_content_appears_only_when_switched_on_and_only_published_sections(): void
    {
        $pol = Policy::query()->create(['client_id' => $this->client->id, 'kind' => 'medical', 'name_en' => 'Synthetic medical policy', 'insurer' => 'Synthetic Insurer',
            'overview_en' => 'Synthetic overview text', 'coverage_en' => 'Hidden coverage text', 'visible_sections' => ['overview', 'insurer', 'benefits', 'documents'], 'is_published' => true]);
        $draft = Policy::query()->create(['client_id' => $this->client->id, 'kind' => 'life', 'name_en' => 'Unpublished life policy', 'visible_sections' => ['overview'], 'is_published' => false]);
        PolicyBenefit::query()->create(['policy_id' => $pol->id, 'plan' => 'ZQ', 'kind' => 'covered', 'title_en' => 'Synthetic covered service', 'is_published' => true]);
        PolicyBenefit::query()->create(['policy_id' => $pol->id, 'plan' => 'ZQ', 'kind' => 'covered', 'title_en' => 'Draft benefit', 'is_published' => false]);
        Storage::disk(Documents::DISK)->put('policy-docs/x.pdf', '%PDF-1.4 synthetic');
        $doc = PolicyDocument::query()->create(['policy_id' => $pol->id, 'client_id' => $this->client->id, 'title_en' => 'Synthetic schedule', 'original_name' => 'schedule.pdf',
            'extension' => 'pdf', 'mime' => 'application/pdf', 'size' => 18, 'sha256' => str_repeat('a', 64), 'path' => 'policy-docs/x.pdf', 'is_published' => true]);
        $u = $this->user();
        $foreign = $this->user('client_admin', $this->other);

        // Off: preview only, documents refused.
        $this->as($u)->get('/client/policies')->assertOk()->assertDontSee('Synthetic medical policy')->assertDontSee('Synthetic covered service');
        $this->as($u)->get('/client/policies/documents/'.$doc->id)->assertRedirect('/client/policies');

        $this->flag('policies', true);
        $p = $this->as($u)->get('/client/policies')->assertOk();
        $p->assertSee('Synthetic medical policy')->assertSee('Synthetic Insurer')->assertSee('Synthetic overview text')->assertSee('Synthetic covered service')->assertSee('Synthetic schedule');
        $p->assertDontSee('Hidden coverage text')->assertDontSee('Unpublished life policy')->assertDontSee('Draft benefit');
        $this->as($u)->get('/client/policies/documents/'.$doc->id)->assertOk();
        $this->as($foreign)->get('/client/policies/documents/'.$doc->id)->assertNotFound();
        $this->as($foreign)->get('/client/policies')->assertOk()->assertDontSee('Synthetic medical policy');
        $this->assertTrue(AuditLog::query()->where('action', 'policy.document_downloaded')->exists());
        $this->assertFalse($draft->fresh()->is_published);
    }

    // ------------------------------------------------------------------ switches

    public function test_three_switches_are_independent_audited_and_admin_only(): void
    {
        $admin = $this->admin();
        $this->assertSame(['requests' => false, 'support' => false, 'policies' => false], Features::states());
        $this->actingAs($admin, 'web')->get('/admin/portal-features')->assertOk()
            ->assertSee('Enable Service Requests')->assertSee('Enable Support Center Tickets')->assertSee('Enable Client Policy &amp; Benefits Content', false);

        Livewire::actingAs($admin, 'web')->test(PortalFeatures::class)->set('data.support', true)->call('save')->assertHasNoErrors();
        Setting::flush();
        $this->assertSame(['requests' => false, 'support' => true, 'policies' => false], Features::states());
        $this->assertFalse(RequestTypes::live());
        Livewire::actingAs($admin, 'web')->test(PortalFeatures::class)->set('data.policies', true)->set('data.support', false)->call('save');
        Setting::flush();
        $this->assertSame(['requests' => false, 'support' => false, 'policies' => true], Features::states());
        foreach (['support.enabled', 'support.disabled', 'policies.enabled'] as $a) {
            $this->assertTrue(AuditLog::query()->where('action', $a)->exists(), $a);
        }
        $this->assertFalse(AuditLog::query()->where('action', 'requests.enabled')->exists());

        $u = $this->user();
        Auth::guard('web')->logout();
        $this->as($u)->get('/admin/portal-features')->assertRedirect();
        $this->as($u)->get('/client/support/new')->assertRedirect('/client/support');
        $this->as($u)->post('/client/requests/new/urgent', [])->assertForbidden();
    }

    public function test_member_consumption_details_open_in_a_full_width_workspace_in_both_languages(): void
    {
        $this->line('300', 1500);
        $before = $this->totals();
        $u = $this->user();
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
        foreach (['en', 'ar'] as $loc) {
            $html = $this->in($u, $loc)->get('/client/employees')->assertOk()->getContent();
            foreach (['details_btn', 'back_family', 'membership_no', 'total', 'transactions', 'showing', 'more', 'less'] as $key) {
                $text = __('portal.emp.'.$key, [], $loc);
                $this->assertNotSame('portal.emp.'.$key, $text, "missing $key ($loc)");
                $this->assertStringContainsString(json_encode($text, $flags), $html, "$key not configured ($loc)");
            }
        }
        $this->assertSame('Back to family', __('portal.emp.back_family', [], 'en'));
        $this->assertSame('العودة إلى الأسرة', __('portal.emp.back_family', [], 'ar'));

        // Cards hold summaries only; the details render once, below the cards, as an expandable table
        // that becomes stacked cards on narrow screens.
        $js = file_get_contents(resource_path('js/portal/employees.js'));
        $this->assertStringNotContainsString('pt-claimsbox', $js);
        foreach (['id="pt-claimsws"', 'data-ws-back', 'aria-controls="pt-claimsws"', 'class="pt-txtable"', 'data-tx', 'aria-expanded'] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }
        $css = file_get_contents(resource_path('css/portal.css'));
        $this->assertMatchesRegularExpression('#@media \(max-width:\s*760px\)\s*\{[^@]*\.pt-txtable thead#s', $css);

        $this->assertSame($before, $this->totals());
    }

    public function test_profile_and_password_still_work_and_pages_render_in_both_languages(): void
    {
        $u = $this->user();
        foreach (['en', 'ar'] as $loc) {
            foreach (['/client/dashboard', '/client/analysis', '/client/employees', '/client/active-members', '/client/requests', '/client/support', '/client/policies', '/client/account'] as $page) {
                $html = $this->in($u, $loc)->get($page)->assertOk()->getContent();
                $this->assertStringContainsString($loc === 'ar' ? 'dir="rtl"' : 'dir="ltr"', $html, $page.' '.$loc);
                $this->assertStringNotContainsString('portal.', strip_tags(preg_replace('#<script.*?</script>#s', '', $html)), "untranslated key on $page ($loc)");
            }
        }
        $this->as($u)->get('/client/account')->assertOk();
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Support\Content;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regression checks added at project handover: the built frontend assets, managing social links through
 * the admin form, and the site never exposing private files.
 */
class MaintenanceReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_production_build_contains_the_entry_points_the_layout_loads(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'Run `npm run build` before testing — the site cannot render without it.');
        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        foreach (['resources/css/app.css', 'resources/js/app.js'] as $entry) {
            $this->assertArrayHasKey($entry, $manifest, "{$entry} missing from the build manifest");
            $this->assertFileExists(public_path('build/'.$manifest[$entry]['file']));
        }

        $css = (string) file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));
        $this->assertGreaterThan(20000, strlen($css), 'Built stylesheet looks incomplete');

        foreach (['/', '/ar'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('/build/'.$manifest['resources/css/app.css']['file'], $html);
            $this->assertStringContainsString('/build/'.$manifest['resources/js/app.js']['file'], $html);
        }
    }

    public function test_social_links_can_be_added_updated_and_removed_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $form = Livewire::test(SiteSettings::class);
        $items = $form->get('data.social.items');
        $keys = array_keys($items);
        $this->assertSame(['facebook', 'instagram', 'linkedin', 'youtube'], array_slice(array_column(array_values($items), 'platform'), 0, 4));

        // Add Facebook and YouTube.
        $form->set("data.social.items.{$keys[0]}.url", 'https://www.facebook.com/example-page')
            ->set("data.social.items.{$keys[3]}.url", 'https://www.youtube.com/@example')
            ->call('save')->assertHasNoErrors();
        Setting::flush();
        Content::bust();
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('href="https://www.facebook.com/example-page" target="_blank" rel="noopener noreferrer me"', $html);
        $this->assertStringContainsString('href="https://www.youtube.com/@example"', $html);
        $this->assertStringNotContainsString('instagram.com', $html); // empty platforms stay hidden

        // Update Facebook, remove YouTube.
        $form->set("data.social.items.{$keys[0]}.url", 'https://www.facebook.com/new-page')
            ->set("data.social.items.{$keys[3]}.url", '')
            ->call('save')->assertHasNoErrors();
        Setting::flush();
        Content::bust();
        $html = $this->get('/ar')->getContent();
        $this->assertStringContainsString('href="https://www.facebook.com/new-page"', $html);
        $this->assertStringNotContainsString('example-page', $html);
        $this->assertStringNotContainsString('youtube.com', $html);

        // Switching "Show in footer" off hides a configured profile.
        $form->set("data.social.items.{$keys[0]}.enabled", false)->call('save')->assertHasNoErrors();
        Setting::flush();
        Content::bust();
        $this->assertStringNotContainsString('facebook.com', $this->get('/')->getContent());
    }

    public function test_invalid_or_unsafe_social_urls_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        foreach (['not-a-url', 'http://www.facebook.com/insecure', 'javascript:alert(1)', 'ftp://example.com/x'] as $bad) {
            $form = Livewire::test(SiteSettings::class);
            $key = array_key_first($form->get('data.social.items'));
            $form->set("data.social.items.{$key}.url", $bad)->call('save')
                ->assertHasErrors(["data.social.items.{$key}.url"]);
        }
        Setting::flush();
        $this->assertSame('', (string) (setting('social.items')[0]['url'] ?? ''));
    }

    public function test_an_enquiry_is_stored_with_only_the_submitted_fields(): void
    {
        Mail::fake();
        $this->postJson('/enquiry', [
            'name' => 'Handover Check', 'email' => 'handover@example.com', 'phone' => '+20 100 000 0000',
            'service' => 'Corporate Medical Insurance', 'message' => 'Checking the form.', 'consent' => '1',
            'locale' => 'ar', 'type' => 'contact', '_ts' => Crypt::encryptString((string) (time() - 10)),
            'status' => 'won', 'notes' => 'injected', 'ip_hash' => 'x',
        ])->assertOk()->assertJson(['ok' => true]);
        $lead = Lead::query()->sole();
        $this->assertSame('handover@example.com', $lead->email);
        $this->assertSame('ar', $lead->locale);
        $this->assertSame('new', $lead->status); // other columns cannot be set from the form
        $this->assertNull($lead->notes);
        $this->assertNotSame('x', $lead->ip_hash);
    }

    public function test_private_files_are_never_served(): void
    {
        foreach (['/.env', '/wafa-app/.env', '/storage/logs/laravel.log', '/composer.json', '/.git/config', '/database/database.sqlite'] as $path) {
            $response = $this->get($path);
            $this->assertContains($response->status(), [403, 404, 410], "{$path} answered {$response->status()}");
            $this->assertStringNotContainsString('APP_KEY=', (string) $response->getContent());
        }
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailSettings;
use App\Mail\NewLeadMail;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class EmailSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected const SECRET = 'S3cret-Smtp-Pass!';

    protected User $admin;

    protected User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
        $this->admin = User::factory()->create(['username' => 'boss', 'email' => 'boss@example.com', 'role' => 'super_admin']);
        $this->editor = User::factory()->create(['username' => 'writer', 'role' => 'editor']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function fillSmtp(array $overrides = [])
    {
        $this->actingAs($this->admin);

        $page = Livewire::test(EmailSettings::class);
        foreach (array_merge([
            'enabled' => true, 'notify_email' => 'team@example.com', 'host' => 'smtp.example.com', 'port' => 465,
            'encryption' => 'ssl', 'username' => 'mailer@example.com', 'password' => self::SECRET,
            'from_address' => 'mailer@example.com', 'from_name' => 'WAFA Website',
        ], $overrides) as $k => $v) {
            $page->set("data.$k", $v);
        }

        return $page->call('save')->assertHasNoErrors();
    }

    protected function enquiry(): array
    {
        return [
            'name' => 'Sara Ahmed', 'company' => 'Acme', 'email' => 'sara@example.com', 'phone' => '+971 50 000 0000',
            'service' => 'Corporate Medical Insurance', 'message' => 'Please call me.', 'consent' => '1',
            'locale' => 'en', 'type' => 'contact', '_ts' => Crypt::encryptString((string) (time() - 10)),
        ];
    }

    public function test_only_super_admins_can_open_the_page(): void
    {
        $this->get('/admin/email-settings')->assertRedirect('/admin/login');
        $this->actingAs($this->editor)->get('/admin/email-settings')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/email-settings')->assertOk()
            ->assertSee('Email &amp; SMTP settings', false)->assertSee('SMTP host');
        $this->assertFalse(EmailSettings::canAccess() && auth()->user()->is($this->editor));
    }

    public function test_editors_cannot_save_through_livewire(): void
    {
        $this->actingAs($this->editor);
        Livewire::test(EmailSettings::class)->assertForbidden();
        $this->assertSame([], MailSettings::stored());
    }

    public function test_settings_are_saved_and_password_is_encrypted_at_rest(): void
    {
        $this->fillSmtp();
        Setting::flush();

        $raw = (string) DB::table('settings')->where('key', 'mail')->value('value');
        $this->assertStringNotContainsString(self::SECRET, $raw);
        $this->assertSame(self::SECRET, MailSettings::password());
        $this->assertSame('smtp.example.com', setting('mail.host'));
        $this->assertSame(465, setting('mail.port'));
        $this->assertSame('mailer@example.com', setting('mail.from_address'));
        $this->assertTrue(MailSettings::notificationsEnabled());
    }

    public function test_password_is_never_sent_back_to_the_browser(): void
    {
        $this->fillSmtp();
        $cipher = Setting::group('mail')['password'];

        $this->actingAs($this->admin);
        $page = Livewire::test(EmailSettings::class)->assertSet('data.password', null);
        $html = $page->html();
        $this->assertStringNotContainsString(self::SECRET, $html);
        $this->assertStringNotContainsString($cipher, $html);
        $this->assertStringContainsString('saved — leave blank to keep', $html);

        $response = $this->get('/admin/email-settings')->assertOk();
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        $this->assertStringNotContainsString($cipher, $response->getContent());
    }

    public function test_password_is_kept_when_other_settings_change(): void
    {
        $this->fillSmtp();
        Livewire::test(EmailSettings::class)
            ->set('data.from_name', 'WAFA Consultancy')->set('data.port', 587)->set('data.encryption', 'tls')
            ->call('save')->assertHasNoErrors()->assertSet('data.password', null);
        Setting::flush();

        $this->assertSame(self::SECRET, MailSettings::password());
        $this->assertSame('WAFA Consultancy', setting('mail.from_name'));
        $this->assertSame(587, setting('mail.port'));
    }

    public function test_password_can_be_replaced_or_removed(): void
    {
        $this->fillSmtp();
        Livewire::test(EmailSettings::class)->set('data.password', 'N3w-Password!')->call('save')->assertHasNoErrors();
        Setting::flush();
        $this->assertSame('N3w-Password!', MailSettings::password());

        Livewire::test(EmailSettings::class)->set('data.clear_password', true)->call('save')->assertHasNoErrors();
        Setting::flush();
        $this->assertNull(MailSettings::password());
        $this->assertFalse(MailSettings::hasPassword());
    }

    public function test_validation_rejects_bad_values(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(EmailSettings::class)
            ->set('data.host', 'https://smtp.example.com/x')->set('data.port', 70000)
            ->set('data.from_address', 'not-an-email')->set('data.notify_email', 'nope')
            ->call('save')->assertHasErrors(['data.host', 'data.port', 'data.from_address', 'data.notify_email']);
        $this->assertSame([], MailSettings::stored());
    }

    public function test_saved_settings_override_env_mail_configuration_dynamically(): void
    {
        $this->fillSmtp();
        Setting::flush();
        config(['mail.default' => 'array']);
        MailSettings::apply();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.example.com', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('mailer@example.com', config('mail.mailers.smtp.username'));
        $this->assertSame(self::SECRET, config('mail.mailers.smtp.password'));
        $this->assertSame('mailer@example.com', config('mail.from.address'));
        $this->assertSame('WAFA Website', config('mail.from.name'));

        // The transport is built from these values (no connection is opened here).
        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        $this->assertSame('smtp.example.com', $transport->getStream()->getHost());
        $this->assertSame(465, $transport->getStream()->getPort());
        $this->assertTrue($transport->getStream()->isTLS());

        Livewire::test(EmailSettings::class)->set('data.encryption', 'tls')->set('data.port', 587)->call('save');
        Setting::flush();
        MailSettings::apply(refreshMailers: true);
        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        $this->assertSame(587, $transport->getStream()->getPort());
        $this->assertFalse($transport->getStream()->isTLS());
        $this->assertTrue($transport->isTlsRequired());
    }

    public function test_without_saved_smtp_server_env_configuration_is_untouched(): void
    {
        config(['mail.default' => 'array', 'mail.mailers.smtp.host' => 'env-host.example']);
        MailSettings::apply();
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('env-host.example', config('mail.mailers.smtp.host'));
    }

    public function test_enquiry_notifications_use_the_configured_recipient(): void
    {
        $this->fillSmtp(['notify_email' => 'sales@example.com']);
        Mail::fake();
        auth()->logout();
        $this->postJson('/enquiry', $this->enquiry())->assertOk();
        $this->assertDatabaseHas('leads', ['email' => 'sara@example.com']);
        Mail::assertSent(NewLeadMail::class, fn ($m) => $m->hasTo('sales@example.com'));
    }

    public function test_disabled_notifications_still_save_the_enquiry(): void
    {
        $this->fillSmtp(['enabled' => false]);
        Mail::fake();
        auth()->logout();
        $this->postJson('/enquiry', $this->enquiry())->assertOk()->assertJson(['ok' => true]);
        $this->assertDatabaseHas('leads', ['email' => 'sara@example.com']);
        Mail::assertNothingSent();
    }

    public function test_smtp_failure_still_saves_the_enquiry_and_logs_no_credentials(): void
    {
        // Port 9 on localhost refuses connections, so the SMTP send fails quickly.
        $this->fillSmtp(['host' => '127.0.0.1', 'port' => 9, 'encryption' => 'tls']);
        auth()->logout();
        Log::spy();

        $this->postJson('/enquiry', $this->enquiry())->assertOk()->assertJson(['ok' => true]);
        $this->assertDatabaseHas('leads', ['email' => 'sara@example.com']);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($msg) => str_starts_with($msg, 'Lead notification email failed')
            && ! str_contains($msg, self::SECRET) && ! str_contains($msg, 'mailer@example.com'));
    }

    public function test_send_test_email_reports_success(): void
    {
        $this->fillSmtp();
        Mail::fake();
        Livewire::test(EmailSettings::class)
            ->callAction('sendTestEmail', data: ['to' => 'check@example.com'])
            ->assertHasNoActionErrors()
            ->assertNotified('Test email sent');
    }

    public function test_send_test_email_reports_a_clear_error_without_credentials(): void
    {
        $this->fillSmtp(['host' => '127.0.0.1', 'port' => 9, 'encryption' => 'tls']);
        Log::spy();
        $page = Livewire::test(EmailSettings::class)
            ->callAction('sendTestEmail', data: ['to' => 'check@example.com'])
            ->assertNotified('Test email failed');
        $this->assertStringNotContainsString(self::SECRET, $page->html());
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($msg) => str_starts_with($msg, 'Test email failed') && ! str_contains($msg, self::SECRET));
    }

    public function test_send_test_email_requires_a_sender(): void
    {
        config(['mail.from.address' => null]);
        $this->actingAs($this->admin);
        Livewire::test(EmailSettings::class)
            ->callAction('sendTestEmail', data: ['to' => 'check@example.com'])
            ->assertNotified('Test email not sent');
    }

    public function test_sanitize_hides_credentials(): void
    {
        $this->fillSmtp();
        Setting::flush();
        $msg = MailSettings::sanitize('Failed to authenticate with username "mailer@example.com" and '.self::SECRET.' / AUTH PLAIN AG1haWxlckBleGFtcGxl');
        $this->assertStringNotContainsString(self::SECRET, $msg);
        $this->assertStringNotContainsString('mailer@example.com', $msg);
        $this->assertStringNotContainsString('AG1haWxlckBleGFtcGxl', $msg);
    }

    public function test_corrupted_ciphertext_is_treated_as_no_password(): void
    {
        Setting::put('mail', ['host' => 'smtp.example.com', 'password' => 'not-a-valid-cipher']);
        $this->assertNull(MailSettings::password());
    }
}

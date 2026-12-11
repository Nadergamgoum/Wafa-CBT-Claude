<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Crypt;

/**
 * Outgoing email (SMTP) configuration managed from the admin panel.
 *
 * Values live in the `mail` settings group. The SMTP password is stored
 * encrypted with the application key and is never sent back to the browser.
 * When an SMTP host is saved, it overrides the MAIL_* values from .env at
 * runtime, so no server-side configuration is needed.
 */
class MailSettings
{
    public const GROUP = 'mail';

    public const ENCRYPTIONS = [
        'ssl' => 'SSL (implicit TLS, usually port 465)',
        'tls' => 'TLS / STARTTLS (usually port 587)',
        'none' => 'None (not recommended)',
    ];

    /** @return array<string, mixed> */
    public static function stored(): array
    {
        return Setting::group(self::GROUP);
    }

    /**
     * Whether new-enquiry notification emails should be sent. Before the
     * Email settings are first saved, the previous behaviour (send) applies.
     */
    public static function notificationsEnabled(): bool
    {
        $s = self::stored();

        return array_key_exists('enabled', $s) ? (bool) $s['enabled'] : true;
    }

    /** Where enquiry notifications go: the Email settings recipient, then the legacy form setting, then the contact email. */
    public static function recipient(): ?string
    {
        foreach ([self::stored()['notify_email'] ?? null, setting('forms.notify_email'), Contact::email()] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                return $candidate;
            }
        }

        return null;
    }

    public static function encryptPassword(string $plain): string
    {
        return Crypt::encryptString($plain);
    }

    public static function password(): ?string
    {
        $cipher = self::stored()['password'] ?? null;
        if (! is_string($cipher) || $cipher === '') {
            return null;
        }
        try {
            return Crypt::decryptString($cipher);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function hasPassword(): bool
    {
        return filled(self::stored()['password'] ?? null);
    }

    /** True when an SMTP server has been entered in the admin panel. */
    public static function hasSmtpServer(): bool
    {
        return filled(self::stored()['host'] ?? null);
    }

    /**
     * Apply the saved settings to the runtime mail configuration. Safe to call
     * before the database exists (it then leaves the .env configuration alone).
     */
    public static function apply(bool $refreshMailers = false): void
    {
        try {
            $s = self::stored();
        } catch (\Throwable) {
            return;
        }

        if (filled($s['host'] ?? null)) {
            $encryption = $s['encryption'] ?? 'ssl';
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp' => array_merge((array) config('mail.mailers.smtp'), [
                    'transport' => 'smtp',
                    'url' => null,
                    'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
                    'host' => trim((string) $s['host']),
                    'port' => (int) ($s['port'] ?? ($encryption === 'ssl' ? 465 : 587)),
                    'username' => filled($s['username'] ?? null) ? (string) $s['username'] : null,
                    'password' => self::password(),
                    'auto_tls' => $encryption !== 'none',
                    'require_tls' => $encryption === 'tls',
                    'timeout' => 20,
                ]),
            ]);
        }
        if (filled($s['from_address'] ?? null)) {
            config(['mail.from.address' => trim((string) $s['from_address'])]);
        }
        if (filled($s['from_name'] ?? null)) {
            config(['mail.from.name' => trim((string) $s['from_name'])]);
        }

        if ($refreshMailers && app()->resolved('mail.manager') && ($manager = app('mail.manager')) instanceof MailManager) {
            $manager->forgetMailers();
        }
    }

    /** Remove credentials from an error message before it is shown or logged. */
    public static function sanitize(string $message): string
    {
        $secrets = array_filter([
            self::password(),
            self::stored()['username'] ?? null,
            config('mail.mailers.smtp.password'),
            config('mail.mailers.smtp.username'),
        ], fn ($v) => is_string($v) && strlen($v) >= 3);

        foreach ($secrets as $secret) {
            $message = str_replace([$secret, rawurlencode($secret), urlencode($secret), base64_encode($secret)], '[hidden]', $message);
        }
        // AUTH exchanges can echo base64 credential blobs; never surface them.
        $message = preg_replace('/\b(AUTH\s+\w+)\s+\S+/i', '$1 [hidden]', $message) ?? $message;

        return mb_strimwidth(trim($message), 0, 500, '…');
    }
}

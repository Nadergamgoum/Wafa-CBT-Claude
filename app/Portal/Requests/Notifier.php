<?php

namespace App\Portal\Requests;

use App\Filament\Resources\Portal\ServiceRequests\ServiceRequestResource;
use App\Mail\PortalNoticeMail;
use App\Models\Portal\ClientUser;
use App\Models\Portal\PortalNotification;
use App\Models\Portal\ServiceRequest;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Event-based notifications for service requests.
 *
 *  - Client users: in-portal notification (bell) + email to the account address.
 *  - WAFA staff: Filament database notification (admin bell) to the assignee, or every portal administrator while
 *    unassigned; emails to the configured request recipients (urgent requests also to the urgent list).
 *
 * Emails contain only the request reference, its type and a short event line with a link to sign in: never names,
 * diagnoses, attachments, national IDs or other personal health data. Templates are bilingual and editable
 * (Admin → Client portal → Request notifications). Sending happens after the database transaction commits and never
 * throws: a mail failure is logged (sanitised) and cannot undo or corrupt the request. Repeated identical events for
 * the same recipient within two minutes are sent once.
 */
class Notifier
{
    public const EVENTS = ['submitted', 'urgent', 'documents_requested', 'client_documents', 'status', 'message_to_client', 'message_to_wafa',
        'invite', 'email_verify', 'email_changed', 'password_changed'];

    public const SETTINGS = 'portal_requests';

    public static function settings(): array
    {
        return Setting::group(self::SETTINGS);
    }

    /** Subject and intro line of an event in a locale (admin overrides, else the default lang strings). */
    public static function template(string $event, string $locale): array
    {
        $t = self::settings()['templates'][$event][$locale] ?? [];

        return [
            'subject' => trim((string) ($t['subject'] ?? '')) ?: __('portal_mail.'.$event.'.subject', [], $locale),
            'line' => trim((string) ($t['line'] ?? '')) ?: __('portal_mail.'.$event.'.line', [], $locale),
        ];
    }

    public static function staffEmails(bool $urgent): array
    {
        $s = self::settings();
        $list = array_merge(self::emails($s['notify_emails'] ?? ''), $urgent ? self::emails($s['urgent_emails'] ?? '') : []);
        if (! $list && ($fallback = MailSettings::recipient())) {
            $list = [$fallback];
        }

        return array_values(array_unique($list));
    }

    protected static function emails(string|array $v): array
    {
        $items = is_array($v) ? $v : preg_split('/[\s,;]+/', $v);

        return array_values(array_filter(array_map('trim', $items ?: []), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
    }

    /** Client-side event for the relevant client user(s). */
    public static function toClient(ServiceRequest $r, string $event, ?ClientUser $only = null): void
    {
        $users = $only ? collect([$only]) : ClientUser::query()->withoutGlobalScopes()->whereKey($r->submitted_by)->get();
        foreach ($users as $u) {
            if (! $u || ! $u->is_active || (int) $u->client_id !== (int) $r->client_id || self::duplicate('c'.$u->id, $r->id, $event)) {
                continue;
            }
            PortalNotification::query()->withoutGlobalScopes()->create(['client_id' => $r->client_id, 'client_user_id' => $u->id, 'request_id' => $r->id,
                'kind' => $event, 'data' => ['reference' => $r->reference, 'type' => $r->type, 'status' => $r->status]]);
            self::mail($u->email, $event, $u->locale ?: 'en', ['reference' => $r->reference, 'type' => __('portal.req.types.'.$r->type.'.title', [], $u->locale ?: 'en'),
                'status' => __('portal.req.status.'.$r->status, [], $u->locale ?: 'en')], route('client.requests.show', $r->reference));
        }
    }

    /** WAFA-side event. */
    public static function toWafa(ServiceRequest $r, string $event): void
    {
        $admins = $r->assigned_to ? User::query()->whereKey($r->assigned_to)->get()
            : User::query()->where('role', User::ROLE_SUPER_ADMIN)->where('is_active', true)->get();
        $url = self::adminUrl($r);
        foreach ($admins as $a) {
            if (self::duplicate('a'.$a->id, $r->id, $event)) {
                continue;
            }
            try {
                FilamentNotification::make()->title(__('portal_mail.'.$event.'.subject', ['reference' => $r->reference, 'type' => __('portal.req.types.'.$r->type.'.title', [], 'en')], 'en'))
                    ->body($r->client?->name.' · '.__('portal.req.types.'.$r->type.'.title', [], 'en').($r->isUrgent() ? ' · URGENT' : ''))
                    ->icon($r->isUrgent() ? 'heroicon-o-bolt' : 'heroicon-o-inbox')->iconColor($r->isUrgent() ? 'danger' : 'info')
                    ->actions($url ? [Action::make('open')->label('Open request')->url($url)] : [])
                    ->sendToDatabase($a);
            } catch (\Throwable $e) {
                Log::warning('Admin notification failed ('.class_basename($e).')');
            }
        }
        if (! in_array($event, ['submitted', 'urgent', 'client_documents', 'message_to_wafa'], true)) {
            return;
        }
        $to = $r->assigned_to ? array_filter([User::query()->find($r->assigned_to)?->email]) : self::staffEmails($r->isUrgent());
        foreach (array_unique($to) as $email) {
            if (! self::duplicate('e'.$email, $r->id, $event)) {
                self::mail($email, $event, 'en', ['reference' => $r->reference, 'type' => __('portal.req.types.'.$r->type.'.title', [], 'en'),
                    'status' => __('portal.req.status.'.$r->status, [], 'en')], $url, true);
            }
        }
    }

    public static function adminUrl(ServiceRequest $r): ?string
    {
        try {
            return ServiceRequestResource::getUrl('view', ['record' => $r]);
        } catch (\Throwable) {
            return null;
        }
    }

    protected static function duplicate(string $who, int $requestId, string $event): bool
    {
        return ! Cache::add('portal-notify:'.$who.':'.$requestId.':'.$event, 1, 120);
    }

    /** Sends after commit; never throws. $vars are non-personal (reference, type, status). */
    public static function mail(?string $to, string $event, string $locale, array $vars, ?string $url, bool $staff = false): void
    {
        if (! $to || ! filter_var($to, FILTER_VALIDATE_EMAIL) || ! MailSettings::notificationsEnabled()) {
            return;
        }
        $send = function () use ($to, $event, $locale, $vars, $url, $staff) {
            try {
                $tpl = self::template($event, $locale);
                $subject = strtr($tpl['subject'], self::placeholders($vars));
                $line = strtr($tpl['line'], self::placeholders($vars));
                Mail::to($to)->send(new PortalNoticeMail($subject, $line, $url, $locale, $staff, $vars['reference'] ?? null));
            } catch (\Throwable $e) {
                Log::warning('Portal notification email failed ('.class_basename($e).'): '.MailSettings::sanitize($e->getMessage()));
            }
        };
        DB::afterCommit($send);
    }

    protected static function placeholders(array $vars): array
    {
        $out = [];
        foreach ($vars as $k => $v) {
            $out[':'.$k] = (string) $v;
        }

        return $out;
    }
}

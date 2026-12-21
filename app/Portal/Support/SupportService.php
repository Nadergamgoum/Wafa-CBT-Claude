<?php

namespace App\Portal\Support;

use App\Filament\Resources\Portal\SupportTickets\SupportTicketResource;
use App\Models\Portal\AuditLog;
use App\Models\Portal\ClientUser;
use App\Models\Portal\SupportEvent;
use App\Models\Portal\SupportFile;
use App\Models\Portal\SupportTicket;
use App\Models\User;
use App\Portal\Features;
use App\Portal\Requests\Documents;
use App\Portal\Requests\Notifier;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * V5.2: Support Center ticket workflow, shared by the client portal and WAFA Admin.
 *
 * Client actions (open, reply) are refused unless WAFA has switched Support Center Tickets on AND the user holds the
 * "support" permission; the client routes are additionally blocked by middleware. WAFA actions (respond, internal
 * note, request information, status, assignment, close, reopen) are audited. Attachments reuse the validated private
 * document storage of service requests. E-mails carry only the reference and status.
 */
class SupportService
{
    public const FOLDER = 'support-tickets';

    public static function guard(ClientUser $user): void
    {
        abort_unless(Features::on('support') && $user->may('support'), 403);
    }

    /** @param array<int, UploadedFile> $files */
    public static function open(ClientUser $user, array $input, array $files = []): SupportTicket
    {
        self::guard($user);
        $cats = array_keys(SupportDesk::categories(true));
        $v = Validator::make($input, [
            'category' => ['required', 'string', 'in:'.implode(',', $cats)],
            'priority' => ['nullable', 'string', 'in:'.implode(',', SupportDesk::PRIORITIES)],
            'subject' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:4000'],
        ])->validate();
        self::checkFiles($files);
        $priority = SupportDesk::clientPriority() ? ($v['priority'] ?? 'normal') : 'normal';

        $ticket = DB::transaction(function () use ($user, $v, $priority, $files) {
            $t = self::newTicket($user, $v['category'], $priority, strip_tags($v['subject']));
            $e = self::event($t, 'client', $user->id, 'opened', strip_tags($v['description']));
            self::attach($t, $e, $files, 'client', $user->id);
            AuditLog::record('support.opened', $t->client_id, ['ticket' => $t->id, 'reference' => $t->reference, 'by' => $user->id, 'files' => count($files)]);

            return $t;
        });
        self::toWafa($ticket, 'support_opened');

        return $ticket;
    }

    /** @param array<int, UploadedFile> $files */
    public static function reply(ClientUser $user, SupportTicket $ticket, string $body, array $files = []): SupportEvent
    {
        self::guard($user);
        abort_unless(SupportTicket::query()->visibleTo($user)->whereKey($ticket->id)->exists(), 404);
        abort_if($ticket->isClosed(), 422, __('portal.support.closed_reply'));
        $body = trim(strip_tags($body));
        if ($body === '' && ! $files) {
            throw ValidationException::withMessages(['body' => __('portal.support.errors.empty')]);
        }
        Validator::make(['body' => $body], ['body' => ['max:4000']])->validate();
        self::checkFiles($files);

        $event = DB::transaction(function () use ($user, $ticket, $body, $files) {
            $e = self::event($ticket, 'client', $user->id, 'message', $body);
            self::attach($ticket, $e, $files, 'client', $user->id);
            $changes = ['client_updated_at' => now()];
            if (SupportDesk::statuses()[$ticket->status]['client_action'] ?? false) {
                $changes['status'] = SupportDesk::activeStatus();
            }
            $ticket->forceFill($changes)->save();
            AuditLog::record('support.client_reply', $ticket->client_id, ['ticket' => $ticket->id, 'by' => $user->id, 'files' => count($files)]);

            return $e;
        });
        self::toWafa($ticket, 'support_client_reply');

        return $event;
    }

    // ---- WAFA Admin ----

    /** Reply to the client, or a private internal note. @param array<int, UploadedFile> $files */
    public static function respond(SupportTicket $ticket, User $admin, string $body, bool $internal = false, array $files = []): SupportEvent
    {
        $body = trim(strip_tags($body));
        abort_if($body === '' && ! $files, 422);
        self::checkFiles($files);
        $event = DB::transaction(function () use ($ticket, $admin, $body, $internal, $files) {
            $e = self::event($ticket, 'admin', $admin->id, $internal ? 'note' : 'message', $body, $internal ? 'internal' : 'client');
            self::attach($ticket, $e, $files, 'admin', $admin->id, $internal ? 'internal' : 'client');
            if (! $internal) {
                $ticket->forceFill(['client_updated_at' => now()] + ($ticket->status === 'new' ? ['status' => SupportDesk::activeStatus()] : []))->save();
            }
            AuditLog::record($internal ? 'support.note' : 'support.reply', $ticket->client_id, ['ticket' => $ticket->id, 'admin' => $admin->id, 'files' => count($files)]);

            return $e;
        });
        if (! $internal) {
            self::toClient($ticket, 'support_reply');
        }

        return $event;
    }

    public static function requestInfo(SupportTicket $ticket, User $admin, string $body): void
    {
        $body = trim(strip_tags($body));
        abort_if($body === '', 422);
        DB::transaction(function () use ($ticket, $admin, $body) {
            self::event($ticket, 'admin', $admin->id, 'info_requested', $body);
            $ticket->forceFill(['status' => SupportDesk::awaitingStatus(), 'client_updated_at' => now(), 'closed_at' => null])->save();
            AuditLog::record('support.info_requested', $ticket->client_id, ['ticket' => $ticket->id, 'admin' => $admin->id]);
        });
        self::toClient($ticket, 'support_info');
    }

    public static function setStatus(SupportTicket $ticket, User $admin, string $status, ?string $kind = null): void
    {
        abort_unless(isset(SupportDesk::statuses()[$status]), 422);
        if ($status === $ticket->status) {
            return;
        }
        $from = $ticket->status;
        $closed = SupportDesk::isClosed($status);
        DB::transaction(function () use ($ticket, $admin, $status, $from, $closed, $kind) {
            self::event($ticket, 'admin', $admin->id, $kind ?? ($closed ? 'closed' : 'status'), null, 'client', ['from' => $from, 'to' => $status]);
            $ticket->forceFill(['status' => $status, 'client_updated_at' => now(), 'closed_at' => $closed ? now() : null])->save();
            AuditLog::record('support.status', $ticket->client_id, ['ticket' => $ticket->id, 'admin' => $admin->id, 'from' => $from, 'to' => $status]);
        });
        self::toClient($ticket, 'support_status');
    }

    public static function close(SupportTicket $ticket, User $admin): void
    {
        self::setStatus($ticket, $admin, 'closed', 'closed');
    }

    public static function reopen(SupportTicket $ticket, User $admin): void
    {
        abort_unless($ticket->isClosed(), 422);
        self::setStatus($ticket, $admin, SupportDesk::activeStatus(), 'reopened');
    }

    public static function assign(SupportTicket $ticket, User $admin, ?int $userId): void
    {
        abort_if($userId !== null && ! User::query()->whereKey($userId)->where('is_active', true)->exists(), 422);
        DB::transaction(function () use ($ticket, $admin, $userId) {
            self::event($ticket, 'admin', $admin->id, 'assigned', null, 'internal', ['to' => $userId]);
            $ticket->forceFill(['assigned_to' => $userId])->save();
            AuditLog::record('support.assigned', $ticket->client_id, ['ticket' => $ticket->id, 'admin' => $admin->id, 'to' => $userId]);
        });
    }

    /** Streams an attachment (callers authorise: client visibility or WAFA Admin). */
    public static function download(SupportFile $file, string $actor): StreamedResponse
    {
        AuditLog::record('support.file_downloaded', $file->client_id, ['ticket' => $file->ticket_id, 'file' => $file->id, 'by' => $actor]);

        return Documents::streamPrivate($file->path, $file->original_name, $file->mime);
    }

    // ---- internals ----

    /** @param array<int, UploadedFile> $files */
    protected static function checkFiles(array $files): void
    {
        if (count($files) > (int) config('portal.requests.max_files', 10)) {
            throw ValidationException::withMessages(['files' => __('portal.req.file_errors.count', ['n' => (int) config('portal.requests.max_files', 10)])]);
        }
        foreach ($files as $f) {
            if (! $f instanceof UploadedFile) {
                throw ValidationException::withMessages(['files' => __('portal.req.file_errors.upload')]);
            }
            try {
                Documents::check($f);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['files' => __($e->getMessage())]);
            }
        }
    }

    /** @param array<int, UploadedFile> $files */
    protected static function attach(SupportTicket $t, SupportEvent $e, array $files, string $who, ?int $id, string $visibility = 'client'): void
    {
        foreach ($files as $f) {
            SupportFile::query()->withoutGlobalScopes()->create(Documents::storePrivate($f, self::FOLDER, $t->client_id) + [
                'ticket_id' => $t->id, 'client_id' => $t->client_id, 'event_id' => $e->id,
                'uploader_type' => $who, 'uploader_id' => $id, 'visibility' => $visibility,
            ]);
        }
    }

    protected static function event(SupportTicket $t, string $actor, ?int $actorId, string $kind, ?string $body, string $visibility = 'client', ?array $data = null): SupportEvent
    {
        return SupportEvent::query()->withoutGlobalScopes()->create(['ticket_id' => $t->id, 'client_id' => $t->client_id, 'actor_type' => $actor,
            'actor_id' => $actorId, 'kind' => $kind, 'visibility' => $visibility, 'body' => $body, 'data' => $data]);
    }

    protected static function newTicket(ClientUser $user, string $category, string $priority, string $subject): SupportTicket
    {
        for ($try = 0; $try < 5; $try++) {
            $year = now(config('portal.timezone'))->format('Y');
            $last = SupportTicket::query()->withoutGlobalScopes()->where('reference', 'like', "ST-$year-%")->orderByDesc('reference')->value('reference');
            $n = ($last ? (int) substr($last, -5) : 0) + 1 + $try;
            try {
                return SupportTicket::query()->create(['client_id' => $user->client_id, 'reference' => sprintf('ST-%s-%05d', $year, $n),
                    'category' => $category, 'priority' => $priority, 'status' => 'new', 'subject' => mb_substr($subject, 0, 160),
                    'opened_by' => $user->id, 'client_updated_at' => now()]);
            } catch (QueryException $e) {
                if ($try === 4) {
                    throw $e;
                }
            }
        }
        throw new RuntimeException('Could not allocate a reference');
    }

    protected static function toClient(SupportTicket $t, string $event): void
    {
        $u = ClientUser::query()->withoutGlobalScopes()->find($t->opened_by);
        if (! $u || ! $u->is_active || (int) $u->client_id !== (int) $t->client_id || ! Cache::add("support-notify:c{$u->id}:{$t->id}:$event", 1, 120)) {
            return;
        }
        $loc = $u->locale ?: 'en';
        Notifier::mail($u->email, $event, $loc, ['reference' => $t->reference, 'status' => SupportDesk::statusLabel($t->status, $loc)],
            Features::on('support') ? route('client.support.show', $t->reference) : null);
    }

    protected static function toWafa(SupportTicket $t, string $event): void
    {
        $admins = $t->assigned_to ? User::query()->whereKey($t->assigned_to)->get()
            : User::query()->where('role', User::ROLE_SUPER_ADMIN)->where('is_active', true)->get();
        try {
            $url = SupportTicketResource::getUrl('view', ['record' => $t]);
        } catch (\Throwable) {
            $url = null;
        }
        foreach ($admins as $a) {
            try {
                FilamentNotification::make()->title(__('portal_mail.'.$event.'.subject', ['reference' => $t->reference], 'en'))
                    ->body($t->client?->name.' · '.SupportDesk::categoryLabel($t->category, 'en').($t->priority === 'urgent' ? ' · URGENT' : ''))
                    ->icon('heroicon-o-lifebuoy')->iconColor($t->priority === 'urgent' ? 'danger' : 'info')
                    ->actions($url ? [Action::make('open')->label('Open ticket')->url($url)] : [])
                    ->sendToDatabase($a);
            } catch (\Throwable $e) {
                Log::warning('Admin notification failed ('.class_basename($e).')');
            }
        }
        $to = $t->assigned_to ? array_filter([User::query()->find($t->assigned_to)?->email]) : Notifier::staffEmails($t->priority === 'urgent');
        foreach (array_unique($to) as $email) {
            if (Cache::add("support-notify:e$email:{$t->id}:$event", 1, 120)) {
                Notifier::mail($email, $event, 'en', ['reference' => $t->reference, 'status' => SupportDesk::statusLabel($t->status, 'en')], $url, true);
            }
        }
    }
}

<?php

namespace App\Portal\Requests;

use App\Models\Portal\AuditLog;
use App\Models\Portal\ClientUser;
use App\Models\Portal\Member;
use App\Models\Portal\ServiceRequest;
use App\Models\Portal\ServiceRequestEvent;
use App\Models\Portal\ServiceRequestFile;
use App\Models\User;
use App\Portal\Catalog;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Service-request workflow. A request NEVER changes membership, coverage or consumption data: a deletion request does
 * not remove anyone from the Active Members list, and a completed request is never presented as an insurer approval
 * unless WAFA records an insurer outcome backed by an attached insurer document. Every step is audited (ids and keys
 * only) and appears on the request timeline (client-visible or internal).
 */
class RequestService
{
    // ------------------------------------------------------------------ member picker tokens

    public static function memberToken(Member $m): string
    {
        return Crypt::encryptString(json_encode(['c' => $m->client_id, 'id' => $m->id]));
    }

    /** Current (published) Active Members row for a picker token of this client, else null. */
    public static function memberFromToken(?string $token, int $clientId): ?Member
    {
        if (! $token || strlen($token) > 1000) {
            return null;
        }
        try {
            $d = json_decode(Crypt::decryptString($token), true, 4, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        if (($d['c'] ?? null) !== $clientId) {
            return null;
        }

        return Member::query()->forClient($clientId)->published()->whereKey((int) ($d['id'] ?? 0))->first();
    }

    /** Active Members search for pickers (current list only; status never returned). */
    public static function searchMembers(ClientUser $user, string $q): array
    {
        $q = trim(mb_substr($q, 0, 80));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';

        return Member::query()->forClient($user->client_id)->published()
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('member_no', 'like', $like)->orWhere('staff_no', 'like', $like))
            ->orderBy('name')->limit(12)->get()
            ->map(fn (Member $m) => ['token' => self::memberToken($m), 'name' => $m->name, 'member_no' => $m->member_no,
                'staff_no' => Catalog::cleanId($m->staff_no) ?: null, 'relation' => $m->relation ? __('portal.v.'.strtoupper($m->relation)) : null])->all();
    }

    // ------------------------------------------------------------------ client side

    /** Creates or updates a draft and optionally submits it. $files: [[UploadedFile, label]]. */
    public static function save(ClientUser $user, string $type, array $data, array $files, bool $submit, ?ServiceRequest $request = null): ServiceRequest
    {
        abort_unless($user->may('requests') && RequestTypes::live(), 403);
        abort_unless(RequestTypes::exists($type) && in_array($type, RequestTypes::enabled($user->client), true), 404);
        if ($request && (! $request->canClientEdit() || (int) $request->submitted_by !== (int) $user->id)) {
            throw new RuntimeException('portal.req.errors.not_editable');
        }
        $data = self::clean($type, $data);
        $v = Validator::make(['data' => $data], RequestTypes::rules($user->client, $type, $data, $submit), [], self::attributeNames($type));
        $v->validate();
        $subject = self::subject($user, $type, $data, $submit);
        if (count($files) > (int) config('portal.requests.max_files', 10)) {
            throw ValidationException::withMessages(['files' => __('portal.req.file_errors.count', ['n' => config('portal.requests.max_files', 10)])]);
        }
        foreach ($files as $i => [$file]) {
            try {
                Documents::check($file);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(["files.$i" => __($e->getMessage()).' ('.Documents::displayName($file->getClientOriginalName(), strtolower($file->getClientOriginalExtension()) ?: 'file').')']);
            }
        }
        $settings = RequestTypes::settings($user->client, $type);
        if ($submit && $settings['require_documents'] && ! $files && ! ($request && $request->files()->where('status', 'active')->exists())) {
            throw ValidationException::withMessages(['files' => __('portal.req.errors.documents_required')]);
        }
        if ($submit) {
            self::guardDuplicate($user, $type, $data, $subject, $request?->id);
        }

        return DB::transaction(function () use ($user, $type, $data, $files, $submit, $request, $subject) {
            $isNew = ! $request;
            $request ??= self::newRequest($user, $type);
            $request->fill($subject + ['data' => $data, 'description' => $data['details'] ?? ($data['notes'] ?? null),
                'priority' => $type === 'urgent' ? 'urgent' : 'normal',
                'required_by' => $type === 'urgent' && ! empty($data['required_by']) ? Carbon::parse($data['required_by'], config('portal.timezone'))->utc() : null,
                'period_id' => $user->client->periods()->value('id')]);
            $request->save();
            if ($isNew) {
                self::event($request, 'client', $user->id, 'created', 'internal');
            }
            foreach ($files as [$file, $label]) {
                Documents::store($file, $request, 'client', $user->id, $label);
            }
            if ($submit) {
                $request->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'client_updated_at' => now()])->save();
                self::event($request, 'client', $user->id, 'submitted', 'client', null, ['files' => count($files)]);
                AuditLog::record('request.submitted', $request->client_id, ['request' => $request->id, 'type' => $type, 'priority' => $request->priority]);
                Notifier::toWafa($request, $request->isUrgent() ? 'urgent' : 'submitted');
            } else {
                AuditLog::record($isNew ? 'request.draft_created' : 'request.draft_saved', $request->client_id, ['request' => $request->id, 'type' => $type]);
            }

            return $request;
        });
    }

    protected static function newRequest(ClientUser $user, string $type): ServiceRequest
    {
        for ($try = 0; $try < 5; $try++) {
            $year = now(config('portal.timezone'))->format('Y');
            $last = ServiceRequest::query()->withoutGlobalScopes()->where('reference', 'like', "SR-$year-%")->orderByDesc('reference')->value('reference');
            $n = $last ? ((int) substr($last, -5)) + 1 + $try : 1 + $try;
            try {
                return ServiceRequest::query()->create(['client_id' => $user->client_id, 'reference' => sprintf('SR-%s-%05d', $year, $n),
                    'type' => $type, 'status' => 'draft', 'submitted_by' => $user->id]);
            } catch (QueryException $e) {
                if ($try === 4) {
                    throw $e;
                }
            }
        }
        throw new RuntimeException('Could not allocate a reference');
    }

    /** Keeps only the fields of the type, trimmed, with HTML removed. */
    protected static function clean(string $type, array $data): array
    {
        $out = [];
        foreach (RequestTypes::fields($type) as $key => $def) {
            foreach ($def[0] === 'member' ? [$key, $key.'_name', $key.'_staff_no'] : [$key] as $k) {
                if (array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== '') {
                    $out[$k] = is_string($data[$k]) ? trim(strip_tags($data[$k])) : null;
                }
            }
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '');
    }

    public static function attributeNames(string $type): array
    {
        $out = [];
        foreach (array_keys(RequestTypes::fields($type)) as $k) {
            $out["data.$k"] = __('portal.req.fields.'.$k);
            $out["data.{$k}_name"] = __('portal.req.fields.manual_name');
        }

        return $out;
    }

    /** Related person (snapshot): picked member, manual entry, or the person being added. */
    protected static function subject(ClientUser $user, string $type, array &$data, bool $submit): array
    {
        $fields = RequestTypes::fields($type);
        foreach (['member', 'principal'] as $key) {
            if (! isset($fields[$key]) || ! RequestTypes::visible($fields[$key], $data) || empty($data[$key])) {
                continue;
            }
            $m = self::memberFromToken($data[$key], $user->client_id);
            if (! $m) {
                throw ValidationException::withMessages(["data.$key" => __('portal.req.errors.member_not_found')]);
            }
            $data[$key.'_label'] = trim($m->name.' · '.($m->member_no ?? ''));
            if ($key === 'member') {
                return ['subject_name' => $m->name, 'subject_member_no' => $m->member_no, 'subject_staff_no' => Catalog::cleanId($m->staff_no) ?: null];
            }
        }
        if (! empty($data['member_name'])) {
            return ['subject_name' => $data['member_name'], 'subject_member_no' => null, 'subject_staff_no' => $data['member_staff_no'] ?? null];
        }
        if (! empty($data['full_name'])) {
            return ['subject_name' => $data['full_name'], 'subject_member_no' => null, 'subject_staff_no' => $data['staff_no'] ?? null];
        }

        return ['subject_name' => null, 'subject_member_no' => null, 'subject_staff_no' => null];
    }

    /** One open request per person and service (additions: same name + date of birth). */
    protected static function guardDuplicate(ClientUser $user, string $type, array $data, array $subject, ?int $except): void
    {
        $base = $type === 'urgent' ? ($data['underlying'] ?? 'other') : $type;
        $open = ServiceRequest::query()->withoutGlobalScopes()->where('client_id', $user->client_id)->open()->when($except, fn ($q) => $q->whereKeyNot($except));
        $dup = null;
        if ($base === 'member_addition' && ! empty($data['full_name']) && ! empty($data['date_of_birth'])) {
            $name = mb_strtolower(preg_replace('/\s+/u', ' ', $data['full_name']));
            $dup = $open->whereIn('type', ['member_addition', 'urgent'])->get()->first(fn ($r) => mb_strtolower(preg_replace('/\s+/u', ' ', (string) ($r->data['full_name'] ?? ''))) === $name
                && ($r->data['date_of_birth'] ?? null) === $data['date_of_birth']);
        } elseif (in_array($base, ['member_deletion', 'death_claim', 'life_claim', 'disability_claim', 'insurance_approval'], true) && $subject['subject_member_no']) {
            $dup = $open->where('subject_member_no', $subject['subject_member_no'])->get()
                ->first(fn ($r) => ($r->type === 'urgent' ? ($r->data['underlying'] ?? '') : $r->type) === $base);
        }
        if ($dup) {
            throw ValidationException::withMessages(['duplicate' => __('portal.req.errors.duplicate', ['reference' => $dup->reference])]);
        }
    }

    public static function cancel(ServiceRequest $r, ClientUser $user, ?string $reason): void
    {
        abort_unless(RequestTypes::live(), 403);
        if (! $r->canClientCancel() || (int) $r->submitted_by !== (int) $user->id && ! $user->may('requests_all')) {
            throw new RuntimeException('portal.req.errors.not_cancellable');
        }
        DB::transaction(function () use ($r, $user, $reason) {
            $wasDraft = $r->isDraft();
            $r->forceFill(['status' => 'cancelled', 'closed_at' => now(), 'client_updated_at' => now(), 'client_action' => null])->save();
            self::event($r, 'client', $user->id, 'cancelled', 'client', $reason ? mb_substr(strip_tags($reason), 0, 1000) : null);
            AuditLog::record('request.cancelled', $r->client_id, ['request' => $r->id]);
            if (! $wasDraft) {
                Notifier::toWafa($r, 'message_to_wafa');
            }
        });
    }

    /** Client follow-up message and/or documents. While WAFA awaits information, a response moves the request back to review. */
    public static function clientReply(ServiceRequest $r, ClientUser $user, ?string $body, array $files): void
    {
        abort_unless(RequestTypes::live(), 403);
        if (! $r->canClientReply()) {
            throw new RuntimeException('portal.req.errors.closed');
        }
        $body = $body !== null ? trim(mb_substr(strip_tags($body), 0, 4000)) : '';
        if ($body === '' && ! $files) {
            throw ValidationException::withMessages(['body' => __('portal.req.errors.empty_reply')]);
        }
        foreach ($files as $i => [$file]) {
            try {
                Documents::check($file);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(["files.$i" => __($e->getMessage())]);
            }
        }
        DB::transaction(function () use ($r, $user, $body, $files) {
            $e = self::event($r, 'client', $user->id, $files && $body === '' ? 'file' : 'message', 'client', $body ?: null, ['files' => count($files)]);
            foreach ($files as [$file, $label]) {
                Documents::store($file, $r, 'client', $user->id, $label, 'client', $e->id);
            }
            $changes = ['client_updated_at' => now()];
            if ($r->status === 'info_required') {
                $changes += ['status' => 'under_review', 'client_action' => null];
                self::event($r, 'system', null, 'status', 'client', null, ['from' => 'info_required', 'to' => 'under_review', 'auto' => true]);
            }
            $r->forceFill($changes)->save();
            AuditLog::record('request.client_reply', $r->client_id, ['request' => $r->id, 'files' => count($files)]);
            Notifier::toWafa($r, $files ? 'client_documents' : 'message_to_wafa');
        });
    }

    // ------------------------------------------------------------------ WAFA admin side

    public static function reply(ServiceRequest $r, User $admin, string $body, array $files = [], bool $internal = false): void
    {
        DB::transaction(function () use ($r, $admin, $body, $files, $internal) {
            $vis = $internal ? 'internal' : 'client';
            $e = self::event($r, 'admin', $admin->id, $internal ? 'note' : 'message', $vis, trim(mb_substr($body, 0, 4000)) ?: null, ['files' => count($files)]);
            foreach ($files as [$file, $label]) {
                Documents::store($file, $r, 'admin', $admin->id, $label, $vis, $e->id);
            }
            if (! $internal) {
                $r->forceFill(['client_updated_at' => now()])->save();
            }
            AuditLog::record($internal ? 'request.note' : 'request.reply', $r->client_id, ['request' => $r->id, 'files' => count($files)]);
            if (! $internal) {
                Notifier::toClient($r, 'message_to_client');
            }
        });
    }

    public static function requestDocuments(ServiceRequest $r, User $admin, string $what): void
    {
        $what = trim(mb_substr(strip_tags($what), 0, 500));
        if ($what === '') {
            throw new RuntimeException('Describe what the client needs to provide.');
        }
        DB::transaction(function () use ($r, $admin, $what) {
            $from = $r->status;
            $r->forceFill(['status' => 'info_required', 'client_action' => $what, 'client_updated_at' => now()])->save();
            self::event($r, 'admin', $admin->id, 'documents_requested', 'client', $what, ['from' => $from, 'to' => 'info_required']);
            AuditLog::record('request.documents_requested', $r->client_id, ['request' => $r->id]);
            Notifier::toClient($r, 'documents_requested');
        });
    }

    /** Status change with an optional client-visible message; completion records an outcome (insurer outcomes need evidence). */
    public static function setStatus(ServiceRequest $r, User $admin, string $status, ?string $message = null, ?string $outcome = null, ?string $reason = null): void
    {
        if (! in_array($status, RequestTypes::statuses($r->type), true) || $status === $r->status) {
            throw new RuntimeException('Choose a different, valid status.');
        }
        if ($status === 'info_required') {
            self::requestDocuments($r, $admin, (string) $message);

            return;
        }
        if ($status === 'completed') {
            if (! $outcome || ! in_array($outcome, RequestTypes::outcomes($r->type), true)) {
                throw new RuntimeException('Choose the outcome of the request.');
            }
            if (RequestTypes::OUTCOMES[$outcome] && ! $r->files()->where('uploader_type', 'admin')->where('status', 'active')->exists()) {
                throw new RuntimeException('An insurer outcome needs the insurer\'s document attached first (Upload response document).');
            }
        }
        if ($status === 'rejected' && trim((string) $reason) === '') {
            throw new RuntimeException('Give the reason shown to the client.');
        }
        DB::transaction(function () use ($r, $admin, $status, $message, $outcome, $reason) {
            $from = $r->status;
            $closed = in_array($status, RequestTypes::CLOSED, true);
            $r->forceFill(['status' => $status, 'client_updated_at' => now(), 'client_action' => null,
                'outcome' => $status === 'completed' ? $outcome : ($status === 'rejected' ? null : $r->outcome),
                'outcome_reason' => $reason !== null && trim($reason) !== '' ? mb_substr(strip_tags($reason), 0, 1000) : ($closed ? $r->outcome_reason : null),
                'closed_at' => $closed ? now() : null])->save();
            self::event($r, 'admin', $admin->id, 'status', 'client', $message !== null && trim($message) !== '' ? mb_substr(strip_tags($message), 0, 4000) : null,
                array_filter(['from' => $from, 'to' => $status, 'outcome' => $status === 'completed' ? $outcome : null, 'reason' => $reason ?: null]));
            AuditLog::record('request.status', $r->client_id, ['request' => $r->id, 'from' => $from, 'to' => $status, 'outcome' => $outcome]);
            Notifier::toClient($r, 'status');
        });
    }

    public static function assign(ServiceRequest $r, User $admin, ?int $userId): void
    {
        $to = $userId ? User::query()->whereKey($userId)->where('is_active', true)->first() : null;
        DB::transaction(function () use ($r, $admin, $to) {
            $r->forceFill(['assigned_to' => $to?->id])->save();
            self::event($r, 'admin', $admin->id, 'assigned', 'internal', null, ['to' => $to?->id, 'name' => $to?->name]);
            AuditLog::record('request.assigned', $r->client_id, ['request' => $r->id, 'to' => $to?->id]);
            if ($to && $to->id !== $admin->id) {
                Notifier::toWafa($r, 'assigned');
            }
        });
    }

    public static function uploadResponse(ServiceRequest $r, User $admin, array $files, ?string $label, bool $internal, ?string $message = null): void
    {
        if (! $files) {
            throw new RuntimeException('Attach at least one document.');
        }
        self::reply($r, $admin, (string) ($message ?: ''), array_map(fn ($f) => [$f, $label], $files), $internal);
    }

    public static function event(ServiceRequest $r, string $actorType, ?int $actorId, string $kind, string $visibility, ?string $body = null, array $data = []): ServiceRequestEvent
    {
        return ServiceRequestEvent::query()->withoutGlobalScopes()->create(['request_id' => $r->id, 'client_id' => $r->client_id,
            'actor_type' => $actorType, 'actor_id' => $actorId, 'kind' => $kind, 'visibility' => $visibility, 'body' => $body, 'data' => $data ?: null]);
    }

    // ------------------------------------------------------------------ client views

    /** Client-visible timeline (internal notes, assignments and internal files are never included). */
    public static function clientTimeline(ServiceRequest $r): array
    {
        $files = $r->files()->where('visibility', 'client')->get()->groupBy('event_id');

        return $r->events()->where('visibility', 'client')->get()->map(fn (ServiceRequestEvent $e) => [
            'event' => $e, 'files' => $files[$e->id] ?? collect(),
        ])->all();
    }

    /** Submitted answers for display, per step: [label, value, multiline]. Picker tokens are replaced by the stored person label. */
    public static function answers(ServiceRequest $r): array
    {
        $out = [];
        $data = $r->data ?? [];
        foreach (RequestTypes::get($r->type)['steps'] as $step => $fields) {
            foreach ($fields as $key => $def) {
                if (! RequestTypes::visible($def, $data)) {
                    continue;
                }
                $v = match ($def[0]) {
                    'member' => $data[$key.'_label'] ?? (isset($data[$key.'_name']) ? trim($data[$key.'_name'].(isset($data[$key.'_staff_no']) ? ' · '.$data[$key.'_staff_no'] : '')) : null),
                    'select', 'plan', 'region' => isset($data[$key]) ? (RequestTypes::options($r->client, $key, $def)[$data[$key]] ?? $data[$key]) : null,
                    'datetime' => isset($data[$key]) ? Carbon::parse($data[$key])->format('Y-m-d H:i') : null,
                    default => $data[$key] ?? null,
                };
                if ($v !== null && $v !== '') {
                    $out[$step][] = [__('portal.req.fields.'.$key), $v, $def[0] === 'textarea'];
                }
            }
        }

        return $out;
    }

    public static function summary(ClientUser $user): array
    {
        if (! $user->may('requests') || ! RequestTypes::live()) {
            return [];
        }
        $q = fn () => ServiceRequest::query()->visibleTo($user);

        return [
            'open' => $q()->open()->count(),
            'awaiting_you' => $q()->where('status', 'info_required')->count(),
            'urgent' => $q()->open()->where('priority', 'urgent')->count(),
            'drafts' => $q()->where('status', 'draft')->where('submitted_by', $user->id)->count(),
            'recent' => $q()->where('status', '!=', 'draft')->orderByDesc('client_updated_at')->limit(4)->get(),
        ];
    }

    public static function file(ServiceRequest $r, int $fileId, bool $client): ?ServiceRequestFile
    {
        return $r->files()->whereKey($fileId)->when($client, fn ($q) => $q->where('visibility', 'client'))->first();
    }
}

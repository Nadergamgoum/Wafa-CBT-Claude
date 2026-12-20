@php
    /** @var \App\Models\Portal\ServiceRequest $r */
    $r = $getRecord();
    $prev = app()->getLocale();
    app()->setLocale('en');
    $answers = \App\Portal\Requests\RequestService::answers($r);
    $events = $r->events()->get();
    $files = $r->files()->get();
    $byEvent = $files->groupBy(fn ($f) => $f->event_id ?: 0);
    $settings = \App\Portal\Requests\RequestTypes::settings($r->client, $r->type);
    $statuses = \App\Filament\Resources\Portal\ServiceRequests\ServiceRequestResource::statusOptions();
    $actor = function ($e) {
        return match ($e->actor_type) {
            'client' => (\App\Models\Portal\ClientUser::query()->withoutGlobalScopes()->find($e->actor_id)?->name ?? 'Client user').' (client)',
            'admin' => (\App\Models\User::query()->find($e->actor_id)?->name ?? 'WAFA staff').' (WAFA)',
            default => 'System',
        };
    };
    $kind = fn ($e) => match ($e->kind) {
        'created' => 'Draft created', 'submitted' => 'Submitted', 'message' => 'Message', 'file' => 'Documents added', 'note' => 'Internal note',
        'status' => 'Status: '.($statuses[$e->data['from'] ?? ''] ?? ($e->data['from'] ?? '')).' → '.($statuses[$e->data['to'] ?? ''] ?? ($e->data['to'] ?? '')),
        'documents_requested' => 'Documents requested', 'assigned' => 'Assigned to '.($e->data['name'] ?? 'nobody'), 'cancelled' => 'Cancelled by client',
        default => ucfirst(str_replace('_', ' ', $e->kind)),
    };
@endphp
<style>
.wsr{display:grid;gap:1rem;font-size:.875rem}.wsr .g{display:grid;gap:.75rem;grid-template-columns:minmax(0,1fr)}@media(min-width:900px){.wsr .g4{grid-template-columns:repeat(4,minmax(0,1fr))}.wsr .g2{grid-template-columns:minmax(0,3fr) minmax(0,2fr)}}
.wsr .bx{border:1px solid rgba(127,127,127,.25);border-radius:.75rem;padding:1rem;background:rgba(127,127,127,.03);min-width:0}.wsr .mut{color:rgb(107 114 128)}.wsr .b{font-weight:600}.wsr .h{font-weight:600;margin-bottom:.6rem;font-size:.95rem}
.wsr dl{display:grid;grid-template-columns:minmax(8rem,auto) 1fr;gap:.35rem .9rem;margin:0}.wsr dt{color:rgb(107 114 128)}.wsr dd{margin:0;white-space:pre-line;overflow-wrap:anywhere}
.wsr .warn{background:#fff7e6;border-color:#f3c46b;color:#6b4a00}.wsr .urg{background:#fdecec;border-color:#f1a3a3;color:#7a1c1c}
.wsr .tl{list-style:none;margin:0;padding:0;display:grid;gap:.6rem}.wsr .tl li{border-inline-start:3px solid #0DA7B2;padding:.4rem .75rem;background:rgba(13,167,178,.05);border-radius:.4rem}
.wsr .tl li.int{border-color:#a16207;background:rgba(161,98,7,.07)}.wsr .tag{display:inline-block;font-size:.7rem;font-weight:700;padding:.05rem .4rem;border-radius:.3rem;background:#a16207;color:#fff;margin-inline-start:.35rem}
.wsr .f{display:flex;gap:.5rem;align-items:center;justify-content:space-between;padding:.35rem 0;border-bottom:1px solid rgba(127,127,127,.15)}.wsr .f:last-child{border:0}
.wsr button.dl{font-weight:600;color:#075475;text-decoration:underline;cursor:pointer;background:none;border:0;padding:0}.dark .wsr button.dl{color:#5fd3db}
</style>
<div class="wsr">
    @if ($r->isUrgent() && ! $r->isClosed())
        <div class="bx urg"><span class="b">Urgent request</span> — {{ __('portal.req.options.'.($r->data['underlying'] ?? 'other')) }}
            @if ($r->required_by) · required by <span class="b">{{ $r->required_by->timezone(config('portal.timezone'))->format('d M Y H:i') }}</span>@endif
            @if ($r->data['urgency_reason'] ?? null)<div style="margin-top:.35rem;white-space:pre-line">{{ $r->data['urgency_reason'] }}</div>@endif
            <div class="mut" style="margin-top:.35rem">No turnaround or insurer approval is promised to the client.</div></div>
    @endif
    @if ($r->status === 'info_required' && $r->client_action)
        <div class="bx warn"><span class="b">Waiting for the client:</span> {{ $r->client_action }}</div>
    @endif
    <div class="g g4">
        <div class="bx"><div class="mut">Client · submitted by</div><div class="b">{{ $r->client?->name }}</div><div class="mut">{{ $r->submitter?->name }} · {{ \Illuminate\Support\Str::mask((string) $r->submitter?->email, '*', 2, max(0, strpos((string) $r->submitter?->email, '@') - 2)) }}</div></div>
        <div class="bx"><div class="mut">Status</div><div class="b">{{ $statuses[$r->status] ?? $r->status }}</div>
            <div class="mut">@if ($r->outcome){{ __('portal.req.outcome.'.$r->outcome) }}@else{{ $r->assignee?->name ? 'Assigned to '.$r->assignee->name : 'Unassigned' }}@endif</div></div>
        <div class="bx"><div class="mut">Submitted · last update</div><div class="b">{{ $r->submitted_at?->timezone(config('portal.timezone'))->format('d M Y H:i') ?? '—' }}</div><div class="mut">{{ $r->client_updated_at?->diffForHumans() }}</div></div>
        <div class="bx"><div class="mut">Employee / member</div><div class="b">{{ $r->subject_name ?? '—' }}</div><div class="mut">{{ collect([$r->subject_member_no ? 'Membership '.$r->subject_member_no : null, $r->subject_staff_no ? 'Staff '.$r->subject_staff_no : null])->filter()->implode(' · ') ?: 'Not in the Active Members list' }}</div></div>
    </div>
    <div class="g g2">
        <div class="bx"><div class="h">Submitted information</div>
            @forelse ($answers as $step => $rows)
                <div class="mut b" style="margin:.4rem 0 .3rem">{{ __('portal.req.steps.'.$step) }}</div>
                <dl>@foreach ($rows as [$label, $value]) <dt>{{ $label }}</dt><dd>{{ $value }}</dd> @endforeach</dl>
            @empty <p class="mut">No answers.</p> @endforelse
            @if ($r->type === 'member_deletion' || ($r->data['underlying'] ?? null) === 'member_deletion')
                <p class="mut" style="margin-top:.6rem">A deletion request never removes anyone from the Active Members list; the list changes only through a verified members import.</p>
            @endif
            @if ($r->period)<p class="mut" style="margin-top:.6rem">Policy: {{ $r->period->name }}</p>@endif
        </div>
        <div class="bx"><div class="h">Files ({{ $files->where('status', 'active')->count() }})</div>
            @forelse ($files as $f)
                <div class="f"><span style="min-width:0;overflow-wrap:anywhere">{{ $f->original_name }} <span class="mut">· {{ $f->label ?: ($f->uploader_type === 'admin' ? 'WAFA' : 'Client') }} · {{ $f->sizeLabel() }}</span>
                    @if ($f->visibility === 'internal')<span class="tag">INTERNAL</span>@endif</span>
                    @if ($f->available())<button type="button" class="dl" wire:click="downloadFile({{ $f->id }})">Download</button>@else<span class="mut">Removed</span>@endif</div>
            @empty <p class="mut">No files.</p> @endforelse
            <div class="mut" style="margin-top:.6rem">Expected documents: {{ implode(', ', $settings['documents']) }}</div>
        </div>
    </div>
    <div class="bx"><div class="h">Timeline &amp; conversation</div>
        <ol class="tl">
            @foreach ($events->sortByDesc('id') as $e)
                <li @class(['int' => $e->visibility === 'internal'])>
                    <div><span class="b">{{ $kind($e) }}</span>@if ($e->visibility === 'internal')<span class="tag">INTERNAL</span>@endif
                        <span class="mut"> · {{ $actor($e) }} · {{ $e->created_at?->timezone(config('portal.timezone'))->format('d M Y H:i') }}</span></div>
                    @if ($e->body)<div style="white-space:pre-line;margin-top:.25rem;overflow-wrap:anywhere">{{ $e->body }}</div>@endif
                    @if ($e->kind === 'status' && ($e->data['reason'] ?? null))<div class="mut">Reason: {{ $e->data['reason'] }}</div>@endif
                    @foreach ($byEvent[$e->id] ?? [] as $f)<div class="mut">📎 {{ $f->original_name }}</div>@endforeach
                </li>
            @endforeach
        </ol>
    </div>
</div>
@php app()->setLocale($prev); @endphp

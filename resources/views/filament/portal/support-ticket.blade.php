@php
    /** @var \App\Models\Portal\SupportTicket $t */
    $t = $getRecord();
    $events = $t->events()->withoutGlobalScopes()->get();
    $files = $t->files()->withoutGlobalScopes()->get()->groupBy(fn ($f) => $f->event_id ?: 0);
    $statuses = \App\Filament\Resources\Portal\SupportTickets\SupportTicketResource::statusOptions();
    $actor = fn ($e) => match ($e->actor_type) {
        'client' => (\App\Models\Portal\ClientUser::query()->withoutGlobalScopes()->find($e->actor_id)?->name ?? 'Client user').' (client)',
        'admin' => (\App\Models\User::query()->find($e->actor_id)?->name ?? 'WAFA staff').' (WAFA)',
        default => 'System',
    };
    $kind = fn ($e) => match ($e->kind) {
        'opened' => 'Ticket opened', 'message' => 'Message', 'note' => 'Internal note', 'info_requested' => 'Information requested',
        'status', 'closed', 'reopened' => ucfirst($e->kind === 'status' ? 'status' : $e->kind).': '.($statuses[$e->data['from'] ?? ''] ?? ($e->data['from'] ?? '')).' → '.($statuses[$e->data['to'] ?? ''] ?? ($e->data['to'] ?? '')),
        'assigned' => 'Assigned to '.(\App\Models\User::query()->find($e->data['to'] ?? 0)?->name ?? 'nobody'),
        default => ucfirst(str_replace('_', ' ', $e->kind)),
    };
@endphp
<style>
.wst{display:grid;gap:1rem;font-size:.875rem}.wst .bx{border:1px solid rgba(127,127,127,.25);border-radius:.75rem;padding:1rem;background:rgba(127,127,127,.03);min-width:0}
.wst .mut{color:rgb(107 114 128)}.wst .h{font-weight:600;margin-bottom:.6rem;font-size:.95rem}.wst dl{display:grid;grid-template-columns:minmax(8rem,auto) 1fr;gap:.35rem .9rem;margin:0}
.wst dt{color:rgb(107 114 128)}.wst dd{margin:0}.wst ol{list-style:none;margin:0;padding:0;display:grid;gap:.6rem}.wst li{border:1px solid rgba(127,127,127,.2);border-radius:.6rem;padding:.7rem .85rem}
.wst li.int{background:#fff7e6;border-color:#f3c46b}.wst .body{white-space:pre-line;overflow-wrap:anywhere;margin-top:.3rem}.wst .dl{color:#0a7a84;text-decoration:underline;cursor:pointer;background:none;border:0;padding:0}
</style>
<div class="wst">
    <div class="bx"><dl>
        <dt>Client</dt><dd>{{ $t->client?->name }}</dd>
        <dt>Opened by</dt><dd>{{ \App\Models\Portal\ClientUser::query()->withoutGlobalScopes()->find($t->opened_by)?->name ?? '—' }}</dd>
        <dt>Category</dt><dd>{{ \App\Portal\Support\SupportDesk::categoryLabel($t->category, 'en') }}</dd>
        <dt>Priority</dt><dd>{{ ucfirst($t->priority) }}</dd>
        <dt>Status</dt><dd>{{ $statuses[$t->status] ?? $t->status }}</dd>
        <dt>Assigned to</dt><dd>{{ $t->assignee?->name ?? 'Unassigned' }}</dd>
        <dt>Opened</dt><dd>{{ $t->created_at?->format('d M Y H:i') }}</dd>
    </dl></div>
    <div class="bx"><div class="h">Timeline</div>
        <ol>
            @foreach ($events as $e)
                <li @class(['int' => $e->visibility === 'internal'])>
                    <div class="mut">{{ $e->created_at?->format('d M Y H:i') }} · {{ $actor($e) }} · <strong>{{ $kind($e) }}</strong>@if ($e->visibility === 'internal') · internal (never shown to the client)@endif</div>
                    @if ($e->body)<div class="body">{{ $e->body }}</div>@endif
                    @foreach ($files[$e->id] ?? [] as $f)
                        <div>{{ $f->original_name }} <span class="mut">({{ $f->sizeLabel() }}{{ $f->visibility === 'internal' ? ', internal' : '' }})</span>
                            <button type="button" class="dl" wire:click="downloadFile({{ $f->id }})">Download</button></div>
                    @endforeach
                </li>
            @endforeach
        </ol>
    </div>
</div>

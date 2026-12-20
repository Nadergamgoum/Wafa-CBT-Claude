<x-filament-panels::page>
@php($money = fn ($v) => number_format((float) $v, 2))
<style>
.pm{display:grid;gap:1rem;font-size:.875rem}.pm table{width:100%;border-collapse:collapse}.pm th,.pm td{padding:.5rem .6rem;border-bottom:1px solid rgba(127,127,127,.18);text-align:start;vertical-align:middle}
.pm th{color:rgb(107 114 128);font-weight:500;white-space:nowrap}.pm .r{text-align:end}.pm .mono{font-family:ui-monospace,monospace}.pm .mut{color:rgb(107 114 128)}
.pm .pill{display:inline-block;padding:.1rem .55rem;border-radius:999px;font-size:.75rem;font-weight:600}.pm .ok{background:#e3f4ea;color:#1d6b3c}.pm .wait{background:#eef3f6;color:#33424e}.pm .warn{background:#fff0d9;color:#7a4b00}
.pm .acts{display:flex;flex-wrap:wrap;gap:.35rem;justify-content:flex-end}.pm .acts a{font-weight:600;color:#075475;white-space:nowrap}.pm .scroll{overflow:auto}.pm .good{color:#15803d;font-weight:600}.pm .bad{color:#b91c1c;font-weight:600}
</style>
<div class="pm">
    <x-filament::section>
        <x-slot name="heading">{{ $policy->label() }}</x-slot>
        <x-slot name="description">Insurance months run from the policy anniversary day. Every claim belongs to the month of its claim date; months never shift once data exists. Renewals are separate policies.</x-slot>
        <div class="scroll"><table>
            <thead><tr><th>Month</th><th>Dates</th><th>Status</th><th class="r">Actual (published)</th><th class="r">Offline estimates</th><th>Source imports</th><th class="r">Actions</th></tr></thead>
            <tbody>
            @foreach ($months as $m)
                <tr>
                    <td><strong>Month {{ $m['index'] }}</strong></td>
                    <td class="mono">{{ \Illuminate\Support\Carbon::parse($m['start'])->format('d M Y') }} – {{ \Illuminate\Support\Carbon::parse($m['end'])->format('d M Y') }}</td>
                    <td>
                        @if ($m['published'])<span class="pill ok">Published</span>
                        @elseif (! $m['started'])<span class="pill wait">Future</span>
                        @else<span class="pill warn">Not yet published</span>@endif
                        @if ($m['staged'])<div class="mut">Staged: @foreach ($m['staged'] as $id)<a href="{{ \App\Filament\Resources\Portal\ImportBatches\ImportBatchResource::getUrl('view', ['record' => $id]) }}">#{{ $id }}</a> @endforeach</div>@endif
                    </td>
                    <td class="r mono">{{ $m['state'] ? number_format($m['state']['actual_lines']).' · '.$money($m['state']['actual_amount']) : '—' }}</td>
                    <td class="r mono">{{ $m['state'] && $m['state']['estimate_lines'] ? number_format($m['state']['estimate_lines']).' · '.$money($m['state']['estimate_amount']) : '—' }}</td>
                    <td>@if ($m['state'])@foreach (array_unique($m['state']['batches']) as $id)<a href="{{ \App\Filament\Resources\Portal\ImportBatches\ImportBatchResource::getUrl('view', ['record' => $id]) }}">#{{ $id }}</a> @endforeach @endif</td>
                    <td><div class="acts">
                        @if ($m['started'])
                            @if ($m['published'])<a href="{{ $m['replace_url'] }}">Replace</a> · <a href="{{ $m['offline_url'] }}">Offline</a>
                            @else<a href="{{ $m['add_url'] }}">Add data</a>@endif
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Annual limits &amp; exception pool</x-slot>
        <x-slot name="description">Internal reporting only. The exception pool is separate from Offline: nothing is attributed to it automatically and no balance is stated until verified approvals are recorded.</x-slot>
        <table><tbody>
            <tr><th>Exception pool</th><td class="r mono">{{ $pool['pool'] !== null ? 'EGP '.$money($pool['pool']) : 'Not configured (edit the policy)' }}</td></tr>
            <tr><th>Members whose actual consumption exceeds their annual plan limit</th><td class="r mono">{{ number_format($pool['over_limit_people']) }}@if ($pool['over_limit_by_plan']) <span class="mut">({{ collect($pool['over_limit_by_plan'])->map(fn ($n, $c) => $c.': '.$n)->implode(', ') }})</span>@endif</td></tr>
            <tr><th>Consumption above the limits (actual, preserved as recorded)</th><td class="r mono">EGP {{ $money($pool['over_limit_excess']) }}</td></tr>
            <tr><th>Attributed to the exception pool</th><td class="r mono">Not attributed — no verified approvals recorded</td></tr>
            <tr><th>Offline estimates pushing anyone over a limit</th><td class="r mono {{ $pool['estimates_over_limit'] ? 'bad' : 'good' }}">{{ number_format($pool['estimates_over_limit']) }}</td></tr>
        </tbody></table>
        @if ($pool['notes'])<p class="mut">{{ $pool['notes'] }}</p>@endif
    </x-filament::section>

    @if ($prepared)
    <x-filament::section>
        <x-slot name="heading">Reconciliation — adjusted workbook v{{ $prepared->version }} (Month {{ implode(', ', $prepared->months) }})</x-slot>
        <table><tbody>
            <tr><td>Published actual consumption (database)</td><td class="r mono">{{ $money($prepared->actual_total) }}</td></tr>
            <tr><td>Published offline estimates (database)</td><td class="r mono">{{ $money($prepared->estimate_total) }}</td></tr>
            <tr><td><strong>Workbook amount column total</strong></td><td class="r mono"><strong>{{ $money($prepared->workbook_total) }}</strong></td></tr>
            <tr><td>Rows: original lines kept in original order / rows added for estimates</td><td class="r mono">{{ number_format($prepared->rows - $prepared->added_rows) }} / {{ number_format($prepared->added_rows) }}</td></tr>
            <tr><td>Check: actual + estimates = workbook, and every published line present</td><td class="r {{ $prepared->reconciles ? 'good' : 'bad' }}">{{ $prepared->reconciles ? 'Reconciles' : 'Does not reconcile — do not use' }}</td></tr>
            <tr><td>Basis</td><td class="r mut">Imports @foreach ($prepared->basis['batches'] ?? [] as $bb)#{{ $bb['id'] }} ({{ $bb['source'] }}) @endforeach· {{ count($prepared->basis['adjustments'] ?? []) }} offline adjustment(s) · SHA-256 {{ substr($prepared->file_sha256, 0, 12) }}…</td></tr>
        </tbody></table>
        <div style="margin-top:.75rem"><x-filament::button wire:click="download({{ $prepared->id }})" icon="heroicon-o-arrow-down-tray" color="success">Download workbook v{{ $prepared->version }}</x-filament::button></div>
    </x-filament::section>
    @endif

    <x-filament::section collapsible>
        <x-slot name="heading">Adjusted workbook history (admin only)</x-slot>
        @if ($exports->isEmpty())<p class="mut">No workbook prepared yet.</p>@else
        <div class="scroll"><table><thead><tr><th>Version</th><th>Months</th><th class="r">Rows</th><th class="r">Workbook total</th><th>Reconciles</th><th>Prepared</th><th class="r">Downloads</th><th></th></tr></thead><tbody>
        @foreach ($exports as $e)
            <tr><td>v{{ $e->version }}</td><td>M{{ implode(', M', $e->months) }}</td><td class="r mono">{{ number_format($e->rows) }}</td><td class="r mono">{{ $money($e->workbook_total) }}</td>
                <td class="{{ $e->reconciles ? 'good' : 'bad' }}">{{ $e->reconciles ? 'Yes' : 'No' }}</td><td class="mut">{{ $e->created_at->timezone(config('portal.timezone'))->format('d M Y H:i') }}</td>
                <td class="r mono">{{ $e->downloads }}</td><td class="r"><x-filament::link tag="button" wire:click="download({{ $e->id }})" icon="heroicon-m-arrow-down-tray">Download</x-filament::link></td></tr>
        @endforeach
        </tbody></table></div>@endif
    </x-filament::section>
</div>
</x-filament-panels::page>

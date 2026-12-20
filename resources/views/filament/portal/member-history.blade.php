<x-filament-panels::page>
<style>
.mh{display:grid;gap:1rem;font-size:.875rem}.mh table{width:100%;border-collapse:collapse}.mh th,.mh td{padding:.45rem .6rem;border-bottom:1px solid rgba(127,127,127,.18);text-align:start}
.mh th{color:rgb(107 114 128);font-weight:500;white-space:nowrap}.mh .r{text-align:end}.mh .mono{font-family:ui-monospace,monospace}.mh .mut{color:rgb(107 114 128)}.mh .scroll{overflow:auto}
.mh .pill{display:inline-block;padding:.1rem .55rem;border-radius:999px;font-size:.75rem;font-weight:600}.mh .ok{background:#e3f4ea;color:#1d6b3c}.mh .old{background:#eef3f6;color:#33424e}
.mh .row{display:flex;flex-wrap:wrap;gap:.75rem;align-items:end}.mh select,.mh input{border:1px solid rgba(127,127,127,.35);border-radius:.5rem;padding:.45rem .6rem;background:transparent;min-width:14rem}
.mh .g{display:grid;gap:1rem}@media(min-width:1000px){.mh .g3{grid-template-columns:repeat(3,minmax(0,1fr))}}
</style>
<div class="mh">
    <x-filament::section>
        <div class="row">
            <label>Client<br><select wire:model.live="clientId">@foreach ($this->clients() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
            <label>Reference search (name, membership or staff number)<br><input type="search" wire:model.live.debounce.400ms="q" placeholder="At least 3 characters"></label>
        </div>
        <p class="mut" style="margin-top:.6rem">Historical members are kept for reference and principal-name / region linkage only. They are never counted or shown as active members in the client portal. Searches are audited.</p>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Active Members snapshots</x-slot>
        <x-slot name="description">Every published list is retained when a newer one replaces it (provenance: source file, effective date, publication time).</x-slot>
        <div class="scroll"><table>
            <thead><tr><th>Batch</th><th>Effective (as of)</th><th>Status</th><th>Source file</th><th>Published</th><th class="r">Rows</th></tr></thead>
            <tbody>
            @forelse ($this->snapshots() as $s)
                <tr><td class="mono">#{{ $s['id'] }}</td><td>{{ $s['as_of'] ?? '—' }}</td>
                    <td><span class="pill {{ $s['status'] === 'published' ? 'ok' : 'old' }}">{{ $s['status'] === 'published' ? 'Current' : 'Historical' }}</span></td>
                    <td>{{ $s['file'] ?? '—' }}</td><td>{{ $s['published_at'] ?? '—' }}</td><td class="r mono">{{ number_format($s['rows']) }}</td></tr>
            @empty
                <tr><td colspan="6" class="mut">No members list published yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if (count($this->snapshots()) < 2)<p class="mut" style="margin-top:.5rem">Only the current list exists, so there is no historical snapshot yet. Older lists (for example of leavers) can be imported later; they will be retained here when superseded.</p>@endif
    </x-filament::section>

    @if (mb_strlen(trim($q)) >= 3)
    <x-filament::section>
        <x-slot name="heading">Search results</x-slot>
        <div class="scroll"><table>
            <thead><tr><th>Name</th><th>Membership no.</th><th>Staff no.</th><th>Relation</th><th>Plan (raw)</th><th>Region</th><th>Snapshot</th><th>List</th></tr></thead>
            <tbody>
            @forelse ($this->results() as $r)
                <tr><td>{{ $r['name'] }}</td><td class="mono">{{ $r['member_no'] }}</td><td class="mono">{{ $r['staff_no'] }}</td><td>{{ $r['relation'] }}</td><td>{{ $r['plan'] }}</td>
                    <td>{{ $r['region'] }}</td><td class="mut">{{ $r['snapshot'] }}</td><td><span class="pill {{ $r['current'] ? 'ok' : 'old' }}">{{ $r['current'] ? 'Current' : 'Historical (reference)' }}</span></td></tr>
            @empty
                <tr><td colspan="8" class="mut">No match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Linkage coverage</x-slot>
        <x-slot name="description">How principal names, regions and plans are resolved for the published data. Exact identifiers only; never name similarity.</x-slot>
        @if (! $showCoverage)
            <x-filament::button wire:click="loadCoverage" color="gray" icon="heroicon-o-chart-bar">Calculate coverage</x-filament::button>
        @else
            @php $c = $this->coverage(); @endphp
            <div class="g g3">
                <div><h3 style="font-weight:600;margin-bottom:.4rem">Principal names ({{ number_format($c['principal']['families']) }} families)</h3>
                    <table><tbody>
                        <tr><td>Named in the consumption data</td><td class="r mono">{{ number_format($c['principal']['claims']) }}</td></tr>
                        <tr><td>Via principal number — current list</td><td class="r mono">{{ number_format($c['principal']['members']) }}</td></tr>
                        <tr><td>Via principal number — historical list</td><td class="r mono">{{ number_format($c['principal']['history']) }}</td></tr>
                        <tr><td>Via staff-number linkage</td><td class="r mono">{{ number_format($c['principal']['staff']) }}</td></tr>
                        <tr><td>Unresolved (shown as a family reference)</td><td class="r mono">{{ number_format($c['principal']['unresolved']) }}</td></tr>
                    </tbody></table></div>
                <div><h3 style="font-weight:600;margin-bottom:.4rem">Region linkage of claim lines</h3>
                    <table><thead><tr><th>Source</th><th class="r">Lines</th><th class="r">Amount</th></tr></thead><tbody>
                        @foreach ($c['regions'] as $r)
                            <tr><td>{{ ['member' => 'Membership no. (current list)', 'staff' => 'Staff no. (current list)', 'history' => 'Historical list', 'file' => 'Region written on the claim line', 'family' => 'Verified family', 'none' => 'Unlinked'][$r['source']] ?? $r['source'] }}</td>
                                <td class="r mono">{{ number_format($r['lines']) }}</td><td class="r mono">{{ number_format($r['total'], 2) }}</td></tr>
                        @endforeach
                    </tbody></table></div>
                <div><h3 style="font-weight:600;margin-bottom:.4rem">Current members without a mapped plan</h3>
                    <table><thead><tr><th>Raw plan text</th><th class="r">Members</th></tr></thead><tbody>
                        @forelse ($c['plans'] as $p)<tr><td class="mono">“{{ $p['plan'] }}”</td><td class="r mono">{{ number_format($p['members']) }}</td></tr>
                        @empty<tr><td colspan="2" class="mut">All mapped.</td></tr>@endforelse
                    </tbody></table>
                    <p class="mut" style="margin-top:.4rem">Map or keep for review under Client portal → Value mappings. Ambiguous values are never assigned a tier.</p></div>
            </div>
        @endif
    </x-filament::section>
</div>
</x-filament-panels::page>

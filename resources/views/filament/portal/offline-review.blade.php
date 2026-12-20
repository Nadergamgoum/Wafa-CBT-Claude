@php
    $a = $getRecord();
    $p = $a->preview ?? [];
    $c = $a->calculation ?? [];
    $money = fn ($v) => number_format((float) $v, 2);
    $rule = \App\Portal\Offline\OfflineAdjustments::strategy($a->strategy);
    $criteria = array_filter($a->criteria ?? []);
@endphp
<style>
.wor{display:grid;gap:1rem;font-size:.875rem}.wor .g{display:grid;gap:.75rem;grid-template-columns:minmax(0,1fr)}@media(min-width:768px){.wor .g4{grid-template-columns:repeat(4,minmax(0,1fr))}.wor .g2{grid-template-columns:repeat(2,minmax(0,1fr))}}
.wor .bx{border:1px solid rgba(127,127,127,.25);border-radius:.75rem;padding:1rem;background:rgba(127,127,127,.03);min-width:0}.wor .mut{color:rgb(107 114 128)}.wor .b{font-weight:600}.wor .h{font-weight:600;margin-bottom:.5rem;font-size:.95rem}
.wor table{width:100%;border-collapse:collapse}.wor td,.wor th{padding:.35rem .6rem .35rem 0;border-bottom:1px solid rgba(127,127,127,.15);text-align:start}.wor .r{text-align:end}.wor .mono{font-family:ui-monospace,monospace}.wor .warn{background:#fff7e6;border-color:#f3c46b}
</style>
<div class="wor">
    @unless ($rule)
        <div class="bx warn"><div class="b">Draft — awaiting calculation-rule configuration</div>
            <div>No Offline-consumption distribution methodology has been approved and configured. This request is recorded with its scope and intended impact only. It cannot be calculated or published, and the client sees nothing from it.</div></div>
    @endunless
    <div class="g g4">
        <div class="bx"><div class="mut">Client · policy</div><div class="b">{{ $a->client?->name }}</div><div class="mut">{{ $a->period?->label() }}</div></div>
        <div class="bx"><div class="mut">Status</div><div class="b">{{ \App\Models\Portal\OfflineAdjustment::STATUSES[$a->status] ?? $a->status }}</div><div class="mut">Months: {{ implode(', ', $a->monthList()) }}</div></div>
        <div class="bx"><div class="mut">Method</div><div class="b">{{ \App\Models\Portal\OfflineAdjustment::METHODS[$a->method] ?? $a->method }}</div><div class="mut">{{ $a->method === 'fixed' ? 'EGP '.$money($a->value) : rtrim(rtrim(number_format((float) $a->value, 4), '0'), '.').' %' }}</div></div>
        <div class="bx"><div class="mut">Calculation rule</div><div class="b">{{ $rule?->label() ?? 'Not configured' }}</div></div>
    </div>
    <div class="g g2">
        <div class="bx"><div class="h">Preview — affected actual records</div>
            @if ($p)
            <table><tbody>
                <tr><td>Claim lines</td><td class="r mono">{{ number_format($p['lines'] ?? 0) }}</td></tr>
                <tr><td>Members</td><td class="r mono">{{ number_format($p['members'] ?? 0) }}</td></tr>
                <tr><td>Actual consumption (base)</td><td class="r mono">{{ $money($p['base_amount'] ?? 0) }}</td></tr>
                <tr><td class="b">Intended impact</td><td class="r mono b">{{ $money($p['intended_impact'] ?? 0) }}</td></tr>
                <tr><td>Before → after (these filters)</td><td class="r mono">{{ $money($p['base_amount'] ?? 0) }} → {{ $money($p['after_amount'] ?? 0) }}</td></tr>
                <tr><td>Other estimates already published in these months</td><td class="r mono">{{ $money($p['other_published_estimates'] ?? 0) }}</td></tr>
            </tbody></table>
            <div class="mut" style="margin-top:.4rem">Filters: {{ $criteria ? collect($criteria)->map(fn ($v, $k) => $k.' = '.implode(' / ', (array) $v))->implode('; ') : 'none (all records of the months)' }}</div>
            @else <div class="mut">No preview yet.</div> @endif
        </div>
        <div class="bx"><div class="h">By insurance month / sub-category (base)</div>
            <table><tbody>
            @foreach ($p['by_month'] ?? [] as $m)<tr><td>Month {{ $m['month'] }}</td><td class="r mono">{{ number_format($m['lines']) }} · {{ $money($m['total']) }}</td></tr>@endforeach
            @foreach (array_slice($p['by_sub_category'] ?? [], 0, 12) as $s)<tr><td>{{ $s['label'] }}</td><td class="r mono">{{ number_format($s['lines']) }} · {{ $money($s['total']) }}</td></tr>@endforeach
            </tbody></table>
        </div>
    </div>
    @php $e = $p['eligibility'] ?? null; $rep = $c['report'] ?? []; $reasons = ['eligible' => 'Eligible', 'no_deletion_date' => 'No deletion date (in service)', 'deleted_later' => 'Deleted after the last selected month', 'inconsistent_dates' => 'Inconsistent deletion dates (excluded)', 'unknown_plan' => 'Plan unmapped / ambiguous (excluded)', 'no_service' => 'No consumption in the target services', 'at_limit' => 'At or above the annual limit']; @endphp
    @if ($e)
    <div class="bx"><div class="h">Eligibility (internal — never shown to clients)</div>
        <div class="mut" style="margin-bottom:.4rem">{{ $e['rule'] }}. Services mapped: {{ $e['sub_categories'] ? implode(', ', $e['sub_categories']) : 'none — approve service mappings first' }}</div>
        <table><tbody>
            <tr><td>People in the filtered months</td><td class="r mono">{{ number_format($e['counts']['people'] ?? 0) }}</td></tr>
            @foreach ($reasons as $k => $label)<tr><td>{{ $label }}</td><td class="r mono">{{ number_format($e['counts'][$k] ?? 0) }}</td></tr>@endforeach
        </tbody></table>
        @if (! empty($rep['people']) || ! empty($e['people']))
        <details style="margin-top:.5rem"><summary class="b">Who qualifies (up to 500)</summary>
            <table><thead><tr><th>Member</th><th>Deletion date</th><th>Plan</th><th class="r">Limit</th><th class="r">Policy actual + estimates</th><th class="r">Headroom</th><th class="r">Allocated</th><th>Status</th></tr></thead><tbody>
            @foreach (array_slice($rep['people'] ?? $e['people'], 0, 500) as $x)
                <tr><td class="mono">{{ $x['key'] }} {{ $x['name'] }}</td><td class="mono">{{ $x['deletion_date'] }}</td><td>{{ $x['plan'] ?? '—' }}</td>
                    <td class="r mono">{{ $x['limit'] !== null ? $money($x['limit']) : '—' }}</td><td class="r mono">{{ $money($x['actual_policy'] + $x['estimates_policy']) }}</td>
                    <td class="r mono">{{ $money($x['headroom']) }}</td><td class="r mono">{{ isset($x['allocated']) ? $money($x['allocated']) : '—' }}</td><td>{{ $reasons[$x['reason'] ?? 'eligible'] ?? $x['reason'] }}</td></tr>
            @endforeach
            </tbody></table></details>
        @endif
    </div>
    @endif
    @if (! empty($rep['months']))
    <div class="bx {{ ! empty($c['blocked']) ? 'warn' : '' }}"><div class="h">Monthly reconciliation</div>
        <table><thead><tr><th>Month</th><th class="r">Actual (all lines)</th><th class="r">Target</th><th class="r">Allocated</th><th class="r">Unallocated</th><th class="r">People</th></tr></thead><tbody>
        @foreach ($rep['months'] as $m)<tr><td>Month {{ $m['month'] }}</td><td class="r mono">{{ $money($m['actual']) }}</td><td class="r mono">{{ $money($m['target']) }}</td><td class="r mono">{{ $money($m['allocated']) }}</td><td class="r mono">{{ $money($m['unallocated']) }}</td><td class="r mono">{{ number_format($m['people']) }}</td></tr>@endforeach
        <tr><td class="b">Total</td><td></td><td class="r mono b">{{ $money($rep['requested'] ?? 0) }}</td><td class="r mono b">{{ $money($rep['allocated'] ?? 0) }}</td><td class="r mono b">{{ $money($rep['unallocated'] ?? 0) }}</td><td class="r mono">{{ number_format($rep['capped_people'] ?? 0) }} capped</td></tr>
        </tbody></table>
        @if (! empty($c['blocked']))<div class="b" style="margin-top:.4rem">Publication blocked: EGP {{ $money($c['unallocated']) }} cannot be allocated within the annual individual limits of the eligible members.</div>@endif
    </div>
    @endif
    @if ($c)
    <div class="bx"><div class="h">Calculation ({{ $c['strategy_label'] ?? '' }})</div>
        <table><tbody>
            <tr><td>Estimate rows (one per source line)</td><td class="r mono">{{ number_format($c['rows'] ?? 0) }}</td></tr>
            <tr><td>Members</td><td class="r mono">{{ number_format($c['members'] ?? 0) }}</td></tr>
            <tr><td class="b">Total estimate</td><td class="r mono b">{{ $money($c['total'] ?? 0) }}</td></tr>
            @foreach (array_slice($c['by_sub_category'] ?? [], 0, 12, true) as $k => $v)<tr><td>{{ $k }}</td><td class="r mono">{{ $money($v) }}</td></tr>@endforeach
        </tbody></table>
    </div>
    @endif
    <div class="bx"><div class="h">Audit</div>
        <div class="mut">Created {{ $a->created_at?->timezone(config('portal.timezone'))->format('d M Y H:i') }}
            @if ($a->approved_at) · approved {{ $a->approved_at->timezone(config('portal.timezone'))->format('d M Y H:i') }} @endif
            @if ($a->published_at) · published {{ $a->published_at->timezone(config('portal.timezone'))->format('d M Y H:i') }} (internal batch #{{ $a->batch_id }}) @endif</div>
        @if ($a->notes)<div style="margin-top:.35rem">Notes: {{ $a->notes }}</div>@endif
    </div>
</div>

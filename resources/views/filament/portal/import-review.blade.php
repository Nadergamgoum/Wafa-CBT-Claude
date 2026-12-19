@php
    $b = $getRecord();
    $s = $b->stats ?? [];
    $fields = \App\Portal\Import\Fields::for($b->type);
    $map = $b->column_map ?? [];
    $issues = $b->issues ?? [];
    $model = $b->type === 'members' ? \App\Models\Portal\Member::class : \App\Models\Portal\Claim::class;
    $preview = $model::query()->where('batch_id', $b->id)->orderBy('source_row')->limit(10)->get();
    $cols = array_values(array_intersect(array_keys($fields), array_keys($map)));
    $money = fn ($v) => number_format((float) $v, 2);
    $box = 'rounded-xl border border-gray-200 dark:border-white/10 p-4';
    $tz = config('portal.timezone');
    $checks = \App\Portal\Import\Importer::dateChecks($b);
    $rowsQ = fn () => $model::query()->where('batch_id', $b->id);
    $affected = [];
    if ($b->type === 'consumption' && $preview->isNotEmpty()) {
        foreach (['class' => 'Class', 'relation' => 'Relation', 'medical_category' => 'Medical category', 'sub_category' => 'Sub-category', 'diagnosis' => 'Diagnosis (top 8)'] as $col => $lab) {
            $affected[$lab] = $rowsQ()->toBase()->selectRaw("COALESCE($col, '(blank)') as v, COUNT(*) as n, SUM(amount) as a")->groupBy($col)->orderByDesc('a')->limit(8)->get();
        }
        $empCount = $rowsQ()->distinct()->count('staff_no');
    }
    $reconciles = abs(($s['amount_source_total'] ?? 0) - ($s['amount_staged'] ?? 0) - ($s['amount_excluded'] ?? 0)) < 0.01;
@endphp
<style>
.wir{display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;font-size:.875rem;min-width:0}.wir .g{display:grid;grid-template-columns:minmax(0,1fr);gap:.75rem}.wir .bx{min-width:0}@media(min-width:768px){.wir .g4{grid-template-columns:repeat(4,minmax(0,1fr))}.wir .g2{grid-template-columns:repeat(2,minmax(0,1fr))}.wir .g3{grid-template-columns:repeat(3,minmax(0,1fr))}}
.wir .bx{border:1px solid rgba(127,127,127,.25);border-radius:.75rem;padding:1rem;background:rgba(127,127,127,.03)}.wir .mut{color:rgb(107 114 128)}.wir .b{font-weight:600}.wir .h{font-weight:600;margin-bottom:.5rem;font-size:.95rem}
.wir table{width:100%;border-collapse:collapse}.wir td,.wir th{padding:.35rem .6rem .35rem 0;border-bottom:1px solid rgba(127,127,127,.15);text-align:start;vertical-align:top}.wir th{color:rgb(107 114 128);font-weight:500;white-space:nowrap}
.wir .r{text-align:end}.wir .mono{font-family:ui-monospace,monospace}.wir .ok{color:#15803d}.wir .bad{color:#b91c1c}.wir .scroll{overflow:auto;max-height:22rem}.wir .nw td{white-space:nowrap}.wir .brk{word-break:break-all}.wir .xs{font-size:.75rem}
</style>
<div class="wir">
    <div class="g g4">
        <div class="bx"><div class="mut">Client / type</div><div class="b">{{ $b->client?->name }} — {{ \App\Models\Portal\ImportBatch::TYPES[$b->type] ?? $b->type }}</div><div class="mut">{{ $b->period?->name ?? 'No period' }}</div></div>
        <div class="bx"><div class="mut">Status</div><div class="b">{{ \App\Models\Portal\ImportBatch::STATUSES[$b->status] ?? $b->status }}</div><div class="mut">{{ $b->published_at ? 'Published '.$b->published_at->diffForHumans() : 'Uploaded '.$b->created_at->diffForHumans() }}</div></div>
        <div class="bx"><div class="mut">File</div><div class="b brk">{{ $b->original_name }}</div><div class="mut">Detected format: {{ strtoupper((string) $b->file_format) ?: '—' }} · SHA-256 {{ substr((string) $b->file_sha256, 0, 12) }}…</div></div>
        <div class="bx"><div class="mut">Rows</div><div class="b">{{ number_format($s['rows_valid'] ?? 0) }} valid of {{ number_format($s['rows_total'] ?? 0) }}</div><div class="mut">{{ number_format($s['rows_invalid'] ?? 0) }} invalid · {{ number_format($s['rows_already_published'] ?? 0) }} already published · {{ number_format($s['duplicates_in_file'] ?? 0) }} repeated in file</div></div>
    </div>


    <div class="g g2">
        <div class="bx">
            <div class="h">Reporting dates</div>
            <table><tbody>
            @if ($b->type === 'consumption')
                <tr><td>Insurance policy</td><td class="r">{{ $b->period?->name ?? '—' }}{{ $b->period?->policy_number ? ' · '.$b->period->policy_number : '' }}</td></tr>
                <tr><td>Policy dates</td><td class="r">{{ $b->period?->starts_on?->format('d M Y') ?? '—' }} – {{ $b->period?->ends_on?->format('d M Y') ?? '—' }}</td></tr>
                <tr><td>Reporting period</td><td class="r">{{ $b->reporting_start?->format('d M Y') ?? '—' }} – {{ $b->reporting_end?->format('d M Y') ?? '—' }}</td></tr>
                <tr><td class="b">Consumption data through</td><td class="r b">{{ $b->data_through?->format('d M Y') ?? 'Not set' }}</td></tr>
                <tr><td>Upload type</td><td class="r">{{ $b->import_mode === 'replace' ? 'Replacement / correction' : 'Incremental' }}</td></tr>
                <tr><td>Claim dates in this file</td><td class="r">{{ $checks['claim_min'] ?? '—' }} → {{ $checks['claim_max'] ?? '—' }}</td></tr>
            @else
                <tr><td class="b">Members list as of</td><td class="r b">{{ $b->as_of?->format('d M Y') ?? 'Not set' }}</td></tr>
            @endif
                <tr><td>File received / uploaded at</td><td class="r">{{ $b->source_uploaded_at?->timezone($tz)->format('d M Y H:i') ?? '—' }}</td></tr>
                <tr><td>Published at</td><td class="r">{{ $b->published_at?->timezone($tz)->format('d M Y H:i') ?? 'Not published' }}</td></tr>
                @if ($b->status === 'published' && ($s['replaced_rows'] ?? 0))<tr><td>Replaced published claims</td><td class="r">{{ number_format($s['replaced_rows']) }} lines · {{ $money($s['replaced_amount'] ?? 0) }}</td></tr>@endif
            </tbody></table>
            @if ($b->notes)<div class="mut" style="margin-top:.5rem">Notes: {{ $b->notes }}</div>@endif
            <div class="mut xs" style="margin-top:.5rem">Times in {{ $tz }}. Use “Edit reporting dates” to correct these values; every change is audited.</div>
        </div>
        <div class="bx">
            <div class="h">Date checks</div>
            @if (! $checks['blocking'] && ! $checks['warnings'])<div class="ok b">All dates are consistent.</div>@endif
            @foreach ($checks['blocking'] as $m)<div class="bad" style="margin-bottom:.35rem">⛔ {{ $m }}</div>@endforeach
            @foreach ($checks['warnings'] as $m)<div style="color:#b45309;margin-bottom:.35rem">⚠ {{ $m }}</div>@endforeach
            @if ($checks['blocking'])<div class="mut xs">Publication is blocked until these are resolved.</div>@endif
        </div>
    </div>
    @if ($b->type === 'consumption')
    <div class="bx">
        <div class="h">Reconciliation ({{ $b->client?->currency ?? 'EGP' }})</div>
        <table><tbody>
            <tr><td>Total amount in file (readable values)</td><td class="r mono">{{ $money($s['amount_source_total'] ?? 0) }}</td></tr>
            <tr><td>Staged for publication</td><td class="r mono">{{ $money($s['amount_staged'] ?? 0) }}</td></tr>
            <tr><td>Excluded (invalid rows or already published)</td><td class="r mono">{{ $money($s['amount_excluded'] ?? 0) }}</td></tr>
            <tr><td class="b">Check: file total = staged + excluded</td><td class="r b {{ $reconciles ? 'ok' : 'bad' }}">{{ $reconciles ? 'Reconciles' : 'Does not reconcile' }}</td></tr>
        </tbody></table>
        <div class="mut" style="margin-top:.5rem">Claim dates {{ $s['date_min'] ?? '—' }} → {{ $s['date_max'] ?? '—' }} · {{ number_format($s['distinct_members'] ?? 0) }} distinct members</div>
        @if (! empty($s['by_sub_category']))
            <div class="g g3" style="margin-top:.75rem;gap:.25rem 1.5rem">@foreach ($s['by_sub_category'] as $k => $v)<div style="display:flex;justify-content:space-between;gap:.5rem;border-bottom:1px solid rgba(127,127,127,.15);padding:.25rem 0"><span>{{ $k ?: '(blank)' }}</span><span class="font-mono">{{ number_format(is_array($v) ? ($v[0] ?? 0) : 0) }} lines · {{ $money(is_array($v) ? ($v[1] ?? 0) : $v) }}</span></div>@endforeach</div>
        @endif
    </div>
    @endif


    @if ($affected)
    <div class="bx">
        <div class="h">Affected data review — {{ number_format($s['distinct_members'] ?? 0) }} members, {{ number_format($empCount ?? 0) }} staff numbers</div>
        <div class="g g3">
        @foreach ($affected as $lab => $rows)
            <div><div class="b" style="margin-bottom:.25rem">{{ $lab }}</div><table><tbody>
            @foreach ($rows as $r)<tr><td>{{ \Illuminate\Support\Str::limit($r->v, 38) }}</td><td class="r mono">{{ number_format($r->n) }}</td><td class="r mono">{{ $money($r->a) }}</td></tr>@endforeach
            </tbody></table></div>
        @endforeach
        </div>
    </div>
    @endif
    <div class="g g2">
        <div class="bx">
            <div class="h">Column mapping</div>
            <table><tbody>
            @foreach ($fields as $key => $f)
                <tr><td>{{ $f[0] }}@if ($f[2])<span class="bad"> *</span>@endif</td>
                <td class="r">{!! isset($map[$key]) ? e($b->headers[$map[$key]] ?? '?') : '<span class="mut">not mapped</span>' !!}</td></tr>
            @endforeach
            </tbody></table>
        </div>
        <div class="bx" style="display:grid;gap:.75rem">
            <div><div class="b">Headers not imported</div><div class="mut">{{ implode(', ', $s['unmapped_headers'] ?? []) ?: 'None' }}</div></div>
            <div><div class="b">Sensitive columns deliberately ignored</div><div class="mut">{{ implode(', ', $s['ignored_sensitive_headers'] ?? []) ?: 'None' }}</div>
                <div class="mut xs">National IDs, phone numbers, full dates of birth and similar identifiers are never stored.</div></div>
        </div>
    </div>

    <div class="bx">
        <div class="h">Validation issues ({{ count($issues) }}{{ count($issues)>= 300 ? '+ — first 300 shown' : '' }})</div>
        @if ($issues)
            <div class="scroll"><table><thead><tr><th>Row</th><th>Field</th><th>Problem</th></tr></thead><tbody>
            @foreach (array_slice($issues, 0, 300) as $i)<tr><td class="mono">{{ $i['row'] ?? '—' }}</td><td>{{ $i['field'] ?? '—' }}</td><td>{{ $i['message'] ?? '' }}</td></tr>@endforeach
            </tbody></table></div>
        @else <div class="mut">No issues found.</div> @endif
    </div>

    <div class="bx">
        <div class="h">Preview — first {{ $preview->count() }} {{ $b->status === 'published' ? 'published' : 'staged' }} rows (as they will be stored)</div>
        @if ($preview->isNotEmpty() && $cols)
            <div class="scroll"><table class="nw"><thead><tr><th>Row</th>@foreach ($cols as $c)<th>{{ $fields[$c][0] }}</th>@endforeach</tr></thead><tbody>
            @foreach ($preview as $r)<tr><td class="mono">{{ $r->source_row }}</td>@foreach ($cols as $c)@php $val = $r->getAttribute($c); @endphp<td>{{ $val instanceof \DateTimeInterface ? $val->format('Y-m-d') : (is_bool($val) ? ($val ? 'Yes' : 'No') : $val) }}</td>@endforeach</tr>@endforeach
            </tbody></table></div>
        @else <div class="mut">No rows staged.</div> @endif
    </div>
</div>

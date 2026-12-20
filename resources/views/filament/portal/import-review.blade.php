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
    $comparison = $b->type === 'consumption' ? \App\Portal\Import\Importer::comparison($b) : [];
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
                <tr><td>Upload type</td><td class="r">{{ $b->import_mode === 'replace' ? 'Replace published month(s)' : 'Add new month(s)' }}</td></tr>
                @if ($b->monthList())<tr><td class="b">Insurance month(s)</td><td class="r b">Month {{ implode(', ', $b->monthList()) }}</td></tr>@endif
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
    @if ($comparison)
    <div class="bx">
        <div class="h">Insurance months — before / after publication ({{ $b->client?->currency ?? 'EGP' }})</div>
        <div class="scroll"><table class="nw"><thead><tr><th>Month</th><th>Dates</th><th class="r">Published now (actual)</th><th class="r">Offline estimates now</th>
            <th class="r">{{ $b->import_mode === 'replace' ? 'Superseded batches' : '' }}</th><th class="r">This file</th><th class="r">After publication</th><th class="r">Change</th></tr></thead><tbody>
        @foreach ($comparison as $m)
            <tr><td class="b">Month {{ $m['month'] }}</td><td>{{ $m['start'] ? \Illuminate\Support\Carbon::parse($m['start'])->format('d M') : '' }} – {{ $m['end'] ? \Illuminate\Support\Carbon::parse($m['end'])->format('d M Y') : '' }}</td>
                <td class="r mono">{{ number_format($m['before_actual_lines']) }} · {{ $money($m['before_actual_amount']) }}</td>
                <td class="r mono">{{ $m['before_estimate_lines'] ? number_format($m['before_estimate_lines']).' · '.$money($m['before_estimate_amount']) : '—' }}</td>
                <td class="r mono">{{ $m['superseded_batches'] ? '#'.implode(', #', $m['superseded_batches']) : '' }}</td>
                <td class="r mono">{{ number_format($m['new_lines']) }} · {{ $money($m['new_amount']) }}</td>
                <td class="r mono b">{{ number_format($m['after_lines']) }} · {{ $money($m['after_amount']) }}</td>
                <td class="r mono {{ $m['change_amount'] < 0 ? 'bad' : 'ok' }}">{{ $m['change_amount'] >= 0 ? '+' : '' }}{{ $money($m['change_amount']) }}</td></tr>
        @endforeach
        </tbody></table></div>
        <div class="mut xs" style="margin-top:.5rem">{{ $b->import_mode === 'replace'
            ? 'Replace: everything currently published for these months (actual lines and any offline estimates) is superseded by this file on publication. Other months, and claims of other months reported late, are not touched. Roll back restores the previous state exactly.'
            : 'Add: these months have nothing published yet; other published months are not touched.' }}</div>
        @if (! empty($s['excluded_other_months']) || ($s['excluded_outside_policy']['lines'] ?? 0))
            <div class="h" style="margin-top:.75rem">Lines NOT imported (dated outside the selected months)</div>
            <table><tbody>
            @foreach ($s['excluded_other_months'] ?? [] as $mi => $v)<tr><td>Month {{ $mi }}</td><td class="r mono">{{ number_format($v[0]) }} lines · {{ $money($v[1]) }}</td></tr>@endforeach
            @if ($s['excluded_outside_policy']['lines'] ?? 0)<tr><td>Outside the policy coverage</td><td class="r mono">{{ number_format($s['excluded_outside_policy']['lines']) }} lines · {{ $money($s['excluded_outside_policy']['amount']) }}</td></tr>@endif
            </tbody></table>
            <div class="mut xs">Late claims are never moved into another month or deleted. To include them, select (or replace) the month they belong to.</div>
        @endif
        @if ($s['ambiguous_duplicates']['groups'] ?? 0)
            <div class="h" style="margin-top:.75rem;color:#b45309">⚠ {{ number_format($s['ambiguous_duplicates']['groups']) }} group(s) of identical-looking lines ({{ number_format($s['ambiguous_duplicates']['lines']) }} lines)</div>
            <div class="mut xs">The insurer file has no reliable claim ID, so identical rows may be genuine separate claims (e.g. two identical items) or a duplication. They are KEPT as separate claims. Check them in the original file before publishing; publication asks you to confirm this review.</div>
            <div class="mono xs" style="margin-top:.35rem">File rows: @foreach ($s['ambiguous_duplicates']['rows'] as $g)[{{ implode(', ', $g) }}] @endforeach{{ $s['ambiguous_duplicates']['groups'] > count($s['ambiguous_duplicates']['rows']) ? '…' : '' }}</div>
        @endif
    </div>
    @endif

    @if ($b->type === 'consumption')
    <div class="bx">
        <div class="h">Reconciliation ({{ $b->client?->currency ?? 'EGP' }})</div>
        <table><tbody>
            <tr><td>Total amount in file (readable values)</td><td class="r mono">{{ $money($s['amount_source_total'] ?? 0) }}</td></tr>
            <tr><td>Staged for publication</td><td class="r mono">{{ $money($s['amount_staged'] ?? 0) }}</td></tr>
            <tr><td>Excluded (invalid rows, other months or already published)</td><td class="r mono">{{ $money($s['amount_excluded'] ?? 0) }}</td></tr>
            @if (! empty($s['breakdown']))
            <tr><td colspan="2" class="mut" style="padding-top:.75rem">Prepared workbook (admin only — clients see the final amount only)</td></tr>
            <tr><td>Original insurer amount (staged)</td><td class="r mono">{{ number_format($s['breakdown']['original'] ?? 0, 4) }}</td></tr>
            <tr><td>Offline addition (staged · {{ number_format($s['breakdown']['lines_with_offline'] ?? 0) }} lines)</td><td class="r mono">{{ number_format($s['breakdown']['offline'] ?? 0, 4) }}</td></tr>
            <tr><td>Final adjusted amount (staged)</td><td class="r mono">{{ number_format($s['breakdown']['final'] ?? 0, 4) }}</td></tr>
            @endif
            <tr><td class="b">Check: file total = staged + excluded</td><td class="r b {{ $reconciles ? 'ok' : 'bad' }}">{{ $reconciles ? 'Reconciles' : 'Does not reconcile' }}</td></tr>
        </tbody></table>
        <div class="mut" style="margin-top:.5rem">Claim dates {{ $s['date_min'] ?? '—' }} → {{ $s['date_max'] ?? '—' }} · {{ number_format($s['distinct_members'] ?? 0) }} distinct members</div>
        @if (! empty($s['by_sub_category']))
            <div class="g g3" style="margin-top:.75rem;gap:.25rem 1.5rem">@foreach ($s['by_sub_category'] as $k => $v)<div style="display:flex;justify-content:space-between;gap:.5rem;border-bottom:1px solid rgba(127,127,127,.15);padding:.25rem 0"><span>{{ $k ?: '(blank)' }}</span><span class="font-mono">{{ number_format(is_array($v) ? ($v[0] ?? 0) : 0) }} lines · {{ $money(is_array($v) ? ($v[1] ?? 0) : $v) }}</span></div>@endforeach</div>
        @endif
    </div>
    @endif

    @if (! empty($s['catalog']))
    <div class="bx">
        <div class="h">Mapping validation (plans · regions · medical services) — before acceptance</div>
        <table><thead><tr><th>Field</th><th class="r">Rows mapped</th><th class="r">Rows unmapped</th><th>Unmapped values (rows)</th></tr></thead><tbody>
        @foreach ($s['catalog'] as $kind => $c)
            <tr><td>{{ \App\Portal\Catalog::KINDS[$kind] ?? $kind }}</td><td class="r mono">{{ number_format($c['mapped']) }}</td><td class="r mono {{ $c['unmapped'] ? 'bad' : 'ok' }}">{{ number_format($c['unmapped']) }}</td>
                <td>{{ collect($c['values'])->map(fn ($n, $v) => $v.' ('.number_format($n).')')->implode(' · ') ?: '—' }}</td></tr>
        @endforeach
        </tbody></table>
        <div class="mut" style="margin-top:.4rem">Unmapped values stay as they are in the file and are never guessed. Approve them under Client portal → Value mappings (before or after publication); amounts are never affected.</div>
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

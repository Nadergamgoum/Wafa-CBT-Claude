@extends('portal.layout')
@section('title', __('portal.nav.'.$mode))
@section('content')
@php
    $identity = $user->may('member_identity');
    $filterKeys = ['plan', 'class', 'sub_category', 'coverage', 'medical_category', 'diagnosis', 'icd', 'provider', 'status', 'relation', 'member_status', 'gender'];
@endphp
<div class="pt-head">
    <div>
        <p class="pt-eyebrow">{{ $client->displayName() }} · {{ __('portal.title') }}</p>
        <h1>{{ __('portal.nav.'.$mode) }}</h1>
        <div class="pt-coverage" data-coverage>
            <div class="pt-coverage__main">
                <span class="pt-coverage__label">{{ __('portal.data_through') }}</span>
                <strong data-cov="data_through_label">{{ $coverage['data_through_label'] ?? __('portal.not_published') }}</strong>
            </div>
            <dl class="pt-coverage__meta">
                <div><dt>{{ __('portal.reporting_period') }}</dt><dd data-cov="period_label">{{ $coverage['period_label'] ?? '—' }}</dd></div>
                <div><dt>{{ __('portal.last_updated') }}</dt><dd data-cov="updated_label">{{ $coverage['updated_label'] ?? '—' }}</dd></div>
            </dl>
            <span class="pt-pill pt-pill--lock"><svg aria-hidden="true" viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M18 8h-1V6a5 5 0 0 0-10 0v2H6a2 2 0 0 0-2 2v10c0 1.1.9 2 2 2h12a2 2 0 0 0 2-2V10a2 2 0 0 0-2-2zM9 6a3 3 0 0 1 6 0v2H9V6zm9 14H6V10h12v10z"/></svg>{{ __('portal.view_only') }}</span>
        </div>
    </div>
</div>

<section class="pt-filters" data-filters aria-label="{{ __('portal.filters') }}">
    <div class="pt-filters__row">
        <label class="pt-field pt-field--inline"><span>{{ __('portal.period') }}</span>
            <select data-f="period"><option value="">{{ __('portal.all_periods') }}</option>
                @foreach ($periods as $p)<option value="{{ $p->id }}">{{ $p->name }}@if($p->starts_on) ({{ $p->starts_on->format('M Y') }} – {{ $p->ends_on?->format('M Y') }})@endif</option>@endforeach
            </select></label>
        <label class="pt-field pt-field--inline"><span>{{ __('portal.from') }}</span><input type="date" data-f="from"></label>
        <label class="pt-field pt-field--inline"><span>{{ __('portal.to') }}</span><input type="date" data-f="to"></label>
        <label class="pt-field pt-field--inline pt-field--grow"><span>{{ __('portal.search') }}</span>
            <input type="search" data-f="q" maxlength="80" placeholder="{{ $identity ? __('portal.search_ph_identity') : __('portal.search_ph') }}"></label>
        <div class="pt-filters__actions">
            <button type="button" class="pt-btn pt-btn--soft" data-toggle-more aria-expanded="false" aria-controls="pt-more">
                <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M3 17v2h6v-2H3zM3 5v2h10V5H3zm10 16v-2h8v-2h-8v-2h-2v6h2zM7 9v2H3v2h4v2h2V9H7zm14 4v-2H11v2h10zm-6-4h2V7h4V5h-4V3h-2v6z"/></svg>
                {{ __('portal.more_filters') }} <span class="pt-count" data-more-count hidden></span></button>
            <button type="button" class="pt-btn pt-btn--ghost" data-reset>{{ __('portal.reset') }}</button>
        </div>
    </div>
    <div class="pt-more" id="pt-more" data-more hidden>
        <div class="pt-more__grid">
            @foreach ($filterKeys as $k)
                <label class="pt-field"><span>{{ __('portal.f.'.$k) }}</span><select data-f="{{ $k }}" data-options="{{ $k }}"><option value="">{{ __('portal.any') }}</option></select></label>
            @endforeach
            <label class="pt-field"><span>{{ __('portal.f.emergency') }}</span><select data-f="emergency"><option value="">{{ __('portal.any') }}</option><option value="yes">{{ __('portal.yes') }}</option><option value="no">{{ __('portal.no') }}</option></select></label>
            <label class="pt-field"><span>{{ __('portal.f.chronic') }}</span><select data-f="chronic"><option value="">{{ __('portal.any') }}</option><option value="yes">{{ __('portal.yes') }}</option><option value="no">{{ __('portal.no') }}</option></select></label>
            <label class="pt-field"><span>{{ __('portal.f.min') }}</span><input type="number" min="0" step="1" inputmode="decimal" data-f="min"></label>
            <label class="pt-field"><span>{{ __('portal.f.max') }}</span><input type="number" min="0" step="1" inputmode="decimal" data-f="max"></label>
            @if ($identity)
                <label class="pt-field"><span>{{ __('portal.f.employee') }}</span><input type="text" data-f="employee" maxlength="80"></label>
                <label class="pt-field"><span>{{ __('portal.f.staff') }}</span><input type="text" data-f="staff" maxlength="40" dir="ltr"></label>
            @endif
        </div>
        <div class="pt-more__foot"><button type="button" class="pt-btn pt-btn--primary" data-close-more>{{ __('portal.apply') }}</button></div>
    </div>
    <div class="pt-chips" data-chips aria-live="polite"></div>
</section>

<div class="pt-state" data-state hidden></div>

<section class="pt-nodata" data-nodata @if($coverage['has_data']) hidden @endif>
    <svg aria-hidden="true" viewBox="0 0 24 24" width="40" height="40"><path fill="currentColor" d="M19 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2zm0 16H5V5h14v14zM7 12h2v5H7v-5zm4-5h2v10h-2V7zm4 7h2v3h-2v-3z"/></svg>
    <h2>{{ __('portal.no_data_title') }}</h2>
    <p>{{ __('portal.no_data_text') }}</p>
</section>

<div class="pt-hasdata" data-hasdata @unless($coverage['has_data']) hidden @endunless>
<section class="pt-kpis" data-kpis aria-live="polite">
    @foreach (['total', 'lines', 'members', 'avg_member'] as $k)
        <article class="pt-kpi pt-kpi--skeleton" data-kpi="{{ $k }}"><span class="pt-kpi__label">{{ __('portal.kpi.'.$k) }}</span><strong class="pt-kpi__value">&nbsp;</strong><span class="pt-kpi__sub">&nbsp;</span></article>
    @endforeach
</section>
<section class="pt-kpis pt-kpis--minor" data-kpis-minor>
    @foreach (['avg_line', 'employees', 'principal', 'dependent', 'inpatient', 'chronic'] as $k)
        <article class="pt-kpi pt-kpi--minor" data-kpi="{{ $k }}"><span class="pt-kpi__label">{{ __('portal.kpi.'.$k) }}</span><strong class="pt-kpi__value">&nbsp;</strong><span class="pt-kpi__sub">&nbsp;</span></article>
    @endforeach
</section>

@if ($mode === 'dashboard')
<section class="pt-grid" data-charts>
    <article class="pt-card pt-card--wide"><header><h2>{{ __('portal.charts.monthly') }}</h2><p>{{ __('portal.charts.monthly_sub') }}</p></header><div class="pt-chart pt-chart--tall"><canvas data-chart="monthly" role="img" aria-label="{{ __('portal.charts.monthly') }}"></canvas></div></article>
    <article class="pt-card"><header><h2>{{ __('portal.charts.sub_category') }}</h2><p>{{ __('portal.charts.click_hint') }}</p></header><div class="pt-chart"><canvas data-chart="sub_category" role="img" aria-label="{{ __('portal.charts.sub_category') }}"></canvas></div></article>
    <article class="pt-card"><header><h2>{{ __('portal.charts.provider') }}</h2><p>{{ __('portal.charts.click_hint') }}</p></header><div class="pt-chart pt-chart--tall"><canvas data-chart="provider" role="img" aria-label="{{ __('portal.charts.provider') }}"></canvas></div></article>
    <article class="pt-card">
        <header class="pt-card__head-row"><div><h2 data-dx-title>{{ __('portal.charts.diagnosis_cost') }}</h2><p>{{ __('portal.charts.click_hint') }}</p></div>
            <div class="pt-seg" role="group"><button type="button" class="is-on" data-dx="diagnosis_cost">{{ __('portal.charts.amount') }}</button><button type="button" data-dx="diagnosis_freq">{{ __('portal.charts.lines') }}</button></div></header>
        <div class="pt-chart pt-chart--tall"><canvas data-chart="diagnosis" role="img" aria-label="{{ __('portal.charts.diagnosis_cost') }}"></canvas></div><p class="pt-note" data-note="diagnosis" hidden></p></article>
    <article class="pt-card"><header><h2>{{ __('portal.charts.medical_category') }}</h2><p>{{ __('portal.charts.click_hint') }}</p></header><div class="pt-chart"><canvas data-chart="medical_category" role="img" aria-label="{{ __('portal.charts.medical_category') }}"></canvas></div><p class="pt-note" data-note="medical_category" hidden></p></article>
    <article class="pt-card"><header><h2>{{ __('portal.charts.plan') }}</h2><p>{{ __('portal.charts.click_hint') }}</p></header><div class="pt-chart pt-chart--short"><canvas data-chart="plan" role="img" aria-label="{{ __('portal.charts.plan') }}"></canvas></div></article>
    <article class="pt-card pt-card--trio">
        <div><h2>{{ __('portal.charts.relation') }}</h2><div class="pt-chart pt-chart--donut"><canvas data-chart="relation" role="img" aria-label="{{ __('portal.charts.relation') }}"></canvas></div></div>
        <div><h2>{{ __('portal.charts.status') }}</h2><div class="pt-chart pt-chart--donut"><canvas data-chart="status" role="img" aria-label="{{ __('portal.charts.status') }}"></canvas></div></div>
        <div><h2>{{ __('portal.charts.class') }}</h2><div class="pt-chart pt-chart--donut"><canvas data-chart="class" role="img" aria-label="{{ __('portal.charts.class') }}"></canvas></div></div>
    </article>
    <article class="pt-card"><header><h2>{{ __('portal.charts.icd') }}</h2><p>{{ __('portal.charts.click_hint') }}</p></header><div class="pt-chart"><canvas data-chart="icd" role="img" aria-label="{{ __('portal.charts.icd') }}"></canvas></div><p class="pt-note" data-note="icd" hidden></p></article>
    <article class="pt-card"><header><h2>{{ __('portal.charts.coverage') }}</h2><p>{{ __('portal.charts.click_hint') }}</p></header><div class="pt-chart"><canvas data-chart="coverage" role="img" aria-label="{{ __('portal.charts.coverage') }}"></canvas></div></article>
    @if ($identity)
    <article class="pt-card pt-card--wide"><header><h2>{{ __('portal.charts.top_members') }}</h2></header><div class="pt-tablewrap"><table class="pt-table" data-top-members><thead><tr><th>{{ __('portal.col.member') }}</th><th>{{ __('portal.col.staff_no') }}</th><th>{{ __('portal.col.relation') }}</th><th class="num">{{ __('portal.col.lines') }}</th><th class="num">{{ __('portal.col.amount') }}</th></tr></thead><tbody></tbody></table></div></article>
    @endif
</section>
@else
<section class="pt-card pt-card--flat" data-explorer>
    <header class="pt-card__head-row"><div><h2>{{ __('portal.explorer') }}</h2><p>{{ __('portal.charts.click_hint') }}</p></div>
        <label class="pt-field pt-field--inline"><span>{{ __('portal.explorer_by') }}</span>
            <select data-explorer-dim>
                @foreach (['sub_category', 'provider', 'diagnosis_cost', 'icd', 'medical_category', 'plan', 'class', 'coverage', 'status', 'relation', 'member_status'] as $d)
                    <option value="{{ $d }}">{{ __('portal.charts.'.$d) }}</option>
                @endforeach
            </select></label></header>
    <div class="pt-tablewrap"><table class="pt-table pt-table--bars"><thead><tr><th>{{ __('portal.col.label') }}</th><th class="num">{{ __('portal.col.amount') }}</th><th class="num">{{ __('portal.col.share') }}</th><th class="num">{{ __('portal.col.lines') }}</th><th class="num">{{ __('portal.col.members') }}</th></tr></thead><tbody></tbody></table></div>
    <p class="pt-note" data-explorer-note hidden></p>
</section>
<section class="pt-card pt-card--flat"><header><h2>{{ __('portal.charts.monthly') }}</h2></header><div class="pt-chart pt-chart--tall"><canvas data-chart="monthly" role="img" aria-label="{{ __('portal.charts.monthly') }}"></canvas></div></section>
@endif

@if ($user->may('claim_lines'))
<section class="pt-card pt-card--flat" id="records" data-records>
    <header class="pt-card__head-row"><div><h2>{{ __('portal.records') }}</h2><p data-records-sub>&nbsp;</p></div>
        <label class="pt-field pt-field--inline"><span class="pt-sr">Sort</span><select data-sort>@foreach (__('portal.sort') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label></header>
    @unless ($identity)<p class="pt-note">{{ __('portal.records_identity_off') }}</p>@endunless
    <div class="pt-tablewrap"><table class="pt-table pt-table--records"><thead><tr>
        <th>{{ __('portal.col.date') }}</th>
        @if ($identity)<th>{{ __('portal.col.member') }}</th><th>{{ __('portal.col.staff_no') }}</th>@endif
        <th>{{ __('portal.col.relation') }}</th><th>{{ __('portal.col.plan') }}</th><th>{{ __('portal.col.sub_category') }}</th>
        @if ($identity)<th>{{ __('portal.col.diagnosis') }}</th>@endif
        <th>{{ __('portal.col.provider') }}</th><th>{{ __('portal.col.status') }}</th><th class="num">{{ __('portal.col.amount') }}</th>
    </tr></thead><tbody></tbody></table></div>
    <div class="pt-pager" data-pager><button type="button" class="pt-btn pt-btn--soft" data-page="prev">{{ __('portal.prev') }}</button><span data-page-label></span><button type="button" class="pt-btn pt-btn--soft" data-page="next">{{ __('portal.next') }}</button></div>
</section>
@endif
</div>
@endsection

@push('config')
@php($portalConfig = [
    'mode' => $mode,
    'locale' => app()->getLocale(),
    'currency' => $client->currency,
    'identity' => $identity,
    'claimLines' => $user->may('claim_lines'),
    'endpoints' => ['summary' => route('client.api.summary'), 'options' => route('client.api.options'), 'claims' => route('client.api.claims')],
    'i18n' => ['kpi' => __('portal.kpi'), 'charts' => __('portal.charts'), 'f' => __('portal.f'), 'col' => __('portal.col'),
        'loading' => __('portal.loading'), 'not_published' => __('portal.not_published'), 'empty' => __('portal.empty'), 'error' => __('portal.error'), 'retry' => __('portal.retry'),
        'suppressed_title' => __('portal.suppressed_title'), 'suppressed_text' => __('portal.suppressed_text'), 'records_sub' => __('portal.records_sub'),
        'page_of' => __('portal.page_of'), 'v' => __('portal.v'), 'yes' => __('portal.yes'), 'no' => __('portal.no'), 'any' => __('portal.any')],
])
<script type="application/json" id="portal-config">{!! json_encode($portalConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

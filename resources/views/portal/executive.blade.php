@extends('portal.layout')
@section('title', __('portal.nav.dashboard'))
@section('body_class', 'pt--exec')
@section('content')
@php
    $fa = $client->fields();
@endphp
<section class="pt-hero" data-hero>
    <div class="pt-hero__glow" aria-hidden="true"></div>
    <div class="pt-hero__main">
        <p class="pt-hero__eyebrow">{{ $client->displayName() }} · {{ __('portal.exec.eyebrow') }}</p>
        <h1 class="pt-hero__title">{{ __('portal.exec.title') }}</h1>
        <div class="pt-hero__total">
            <span class="pt-hero__label">{{ __('portal.exec.total') }}</span>
            <strong class="pt-hero__value" data-x="total"><span class="pt-skel pt-skel--xl"></span></strong>
            <span class="pt-hero__exact" data-x="total_exact">&nbsp;</span>
        </div>
        <ul class="pt-hero__report" aria-label="{{ __('portal.reporting.period') }}">
            <li><svg aria-hidden="true" viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 16H5V10h14v10zM5 8V6h14v2H5z"/></svg>
                <span>{{ __('portal.coverage_through', ['date' => $coverage['data_through_label'] ?? __('portal.not_published')]) }}</span><span class="pt-hero__months" data-x="months_span"></span></li>
            @if ($membersInfo['as_of_label'] ?? null)<li><svg aria-hidden="true" viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>{{ __('portal.reporting.members_as_of', ['date' => $membersInfo['as_of_label']]) }}</li>@endif
        </ul>
    </div>
    <div class="pt-hero__side">
        <div class="pt-hero__spark"><canvas data-chart="spark" aria-hidden="true"></canvas></div>
        <dl class="pt-hero__stats">
            <div><dt>{{ __('portal.exec.paid_lines') }}</dt><dd data-x="paid_lines">—</dd></div>
            <div><dt>{{ __('portal.exec.claimants') }}</dt><dd data-x="claimants">—</dd><small>{{ __('portal.exec.avg_member_hint') }}</small></div>
        </dl>
    </div>
</section>

<div class="pt-state" data-state hidden></div>
@include('portal.partials.nodata')

<div data-hasdata @unless($coverage['has_data']) hidden @endunless>
<section class="pt-kpis" aria-label="{{ __('portal.exec.eyebrow') }}">
    <article class="pt-kpi" data-k="avg_line"><span class="pt-kpi__icon pt-kpi__icon--navy" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 2.19 1.76 3.42 3.68 3.83V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z"/></svg></span>
        <span class="pt-kpi__label">{{ __('portal.exec.avg_line') }}</span><strong class="pt-kpi__value">—</strong><span class="pt-kpi__sub">&nbsp;</span></article>
    <article class="pt-kpi" data-k="avg_member"><span class="pt-kpi__icon pt-kpi__icon--teal" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg></span>
        <span class="pt-kpi__label">{{ __('portal.exec.avg_member') }}</span><strong class="pt-kpi__value">—</strong><span class="pt-kpi__sub">{{ __('portal.exec.avg_member_hint') }}</span></article>
    @if ($fa->allows('consumption', 'sub_category', 'visible'))
    <article class="pt-kpi" data-k="top_service"><span class="pt-kpi__icon pt-kpi__icon--amber" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-2 10h-4v4h-2v-4H7v-2h4V7h2v4h4v2z"/></svg></span>
        <span class="pt-kpi__label">{{ __('portal.exec.top_service') }}</span><strong class="pt-kpi__value pt-kpi__value--text">—</strong><span class="pt-kpi__sub">&nbsp;</span><span class="pt-kpi__bar"><i></i></span></article>
    @endif
    @if ($fa->allows('consumption', 'plan', 'visible'))
    <article class="pt-kpi" data-k="top_plan"><span class="pt-kpi__icon pt-kpi__icon--sky" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M12 1 3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm-2 16-4-4 1.41-1.41L10 14.17l6.59-6.59L18 9l-8 8z"/></svg></span>
        <span class="pt-kpi__label">{{ __('portal.exec.top_plan') }}</span><strong class="pt-kpi__value pt-kpi__value--text">—</strong><span class="pt-kpi__sub">&nbsp;</span><span class="pt-kpi__bar"><i></i></span></article>
    @endif
    @if ($fa->allows('consumption', 'relation', 'visible'))
    <article class="pt-kpi pt-kpi--split" data-k="split"><span class="pt-kpi__label">{{ __('portal.exec.split') }}</span>
        <div class="pt-split"><span class="pt-split__a"></span><span class="pt-split__b"></span></div>
        <dl class="pt-split__legend"><div><dt><i class="pt-dot pt-dot--navy"></i>{{ __('portal.exec.principal') }}</dt><dd data-s="principal">—</dd></div>
            <div><dt><i class="pt-dot pt-dot--teal"></i>{{ __('portal.exec.dependents') }}</dt><dd data-s="dependent">—</dd></div></dl></article>
    @endif
    <article class="pt-kpi" data-k="inpatient"><span class="pt-kpi__icon pt-kpi__icon--rose" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M7 13c1.66 0 3-1.34 3-3S8.66 7 7 7s-3 1.34-3 3 1.34 3 3 3zm12-6h-8v7H3V5H1v15h2v-3h18v3h2v-9c0-2.21-1.79-4-4-4z"/></svg></span>
        <span class="pt-kpi__label">{{ __('portal.exec.inpatient') }}</span><strong class="pt-kpi__value">—</strong><span class="pt-kpi__sub">&nbsp;</span></article>
    @if ($client->familyEnabled())
    <article class="pt-kpi" data-k="families"><span class="pt-kpi__icon pt-kpi__icon--navy" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg></span>
        <span class="pt-kpi__label">{{ __('portal.exec.families') }}</span><strong class="pt-kpi__value">—</strong><span class="pt-kpi__sub">{{ __('portal.exec.families_sub') }}</span></article>
    @endif
    <article class="pt-kpi" data-k="zero_lines"><span class="pt-kpi__icon pt-kpi__icon--sky" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zm-3-8a3 3 0 1 0 6 0 3 3 0 0 0-6 0z"/></svg></span>
        <span class="pt-kpi__label">{{ __('portal.exec.zero_lines') }}</span><strong class="pt-kpi__value">—</strong><span class="pt-kpi__sub">{{ __('portal.exec.zero_lines_sub') }}</span></article>
</section>

@if ($user->may('requests'))
    @include('portal.requests.partials.dash', ['summary' => \App\Portal\Requests\RequestService::summary($user), 'types' => \App\Portal\Requests\RequestTypes::enabled($client)])
@endif

<section class="pt-insights" aria-label="{{ __('portal.exec.insights') }}">
    <h2 class="pt-section-title">{{ __('portal.exec.insights') }}</h2>
    <ol class="pt-insights__list" data-insights></ol>
</section>

<section class="pt-grid">
    <article class="pt-card pt-span-8">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.trend') }}</h2><p>{{ __('portal.exec.trend_sub') }}</p></div>
            <a class="pt-link" href="{{ route('client.analysis') }}">{{ __('portal.open_analysis') }}</a></header>
        <div class="pt-chart pt-chart--h320"><canvas data-chart="trend" role="img" aria-label="{{ __('portal.exec.trend') }}"></canvas></div>
    </article>
    <article class="pt-card pt-span-4">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.compare') }}</h2><p>{{ __('portal.exec.compare_sub') }}</p></div></header>
        <div class="pt-months-cmp" data-compare></div>
    </article>

    @if ($fa->allows('consumption', 'sub_category', 'visible'))
    <article class="pt-card pt-span-7">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.services') }}</h2><p>{{ __('portal.exec.services_sub') }}</p></div></header>
        <div class="pt-rank" data-rank="services"></div>
    </article>
    <article class="pt-card pt-span-5">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.mix') }}</h2><p>{{ __('portal.exec.mix_sub') }}</p></div></header>
        <div class="pt-mix">
            <div class="pt-chart pt-chart--donut"><canvas data-chart="mix" role="img" aria-label="{{ __('portal.exec.mix') }}"></canvas><div class="pt-donut-center" data-donut-center="mix"></div></div>
            <div class="pt-mix__legend" data-mix-legend></div>
        </div>
    </article>
    @endif

    @if ($fa->allows('consumption', 'provider', 'visible'))
    <article class="pt-card pt-span-7">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.providers') }}</h2><p>{{ __('portal.exec.providers_sub') }}</p></div></header>
        <div class="pt-chart pt-chart--h360"><canvas data-chart="providers" role="img" aria-label="{{ __('portal.exec.providers') }}"></canvas></div>
    </article>
    <article class="pt-card pt-span-5">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.concentration') }}</h2><p>{{ __('portal.exec.concentration_sub') }}</p></div></header>
        <dl class="pt-stats4" data-conc></dl>
        <div class="pt-chart pt-chart--h200"><canvas data-chart="pareto" role="img" aria-label="{{ __('portal.exec.concentration') }}"></canvas></div>
    </article>
    @endif

    @if ($fa->allows('consumption', 'plan', 'visible'))
    <article class="pt-card pt-span-6">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.plans') }}</h2><p>{{ __('portal.exec.plans_sub') }}</p></div></header>
        <div class="pt-chart pt-chart--h260"><canvas data-chart="plans" role="img" aria-label="{{ __('portal.exec.plans') }}"></canvas></div>
    </article>
    @endif
    @if ($fa->allows('consumption', 'region', 'visible'))
    <article class="pt-card pt-span-6">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.regions') }}</h2><p>{{ __('portal.exec.regions_sub') }}</p></div></header>
        <div class="pt-chart pt-chart--h260"><canvas data-chart="regions" role="img" aria-label="{{ __('portal.exec.regions') }}"></canvas></div>
        <p class="pt-note" data-note="regions" hidden></p>
    </article>
    @endif
    @if ($fa->allows('consumption', 'relation', 'visible'))
    <article class="pt-card pt-span-5">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.relation') }}</h2><p>{{ __('portal.exec.relation_sub') }}</p></div></header>
        <div class="pt-mix">
            <div class="pt-chart pt-chart--donut"><canvas data-chart="relation" role="img" aria-label="{{ __('portal.exec.relation') }}"></canvas><div class="pt-donut-center" data-donut-center="relation"></div></div>
            <div class="pt-mix__legend" data-relation-legend></div>
        </div>
    </article>
    @endif

    @if ($fa->allows('consumption', 'diagnosis', 'visible'))
    <article class="pt-card pt-span-7">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.diagnoses') }}</h2><p>{{ __('portal.exec.diagnoses_sub') }}</p></div></header>
        <div class="pt-rank pt-rank--compact" data-rank="diagnoses"></div>
        <p class="pt-note" data-note="diagnoses" hidden></p>
    </article>
    @endif
    <article class="pt-card pt-span-4">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.claimant_conc') }}</h2><p>{{ __('portal.exec.claimant_conc_sub') }}</p></div></header>
        <div class="pt-conc" data-claimant-conc></div>
    </article>
    <article class="pt-card pt-span-8">
        <header class="pt-card__head"><div><h2>{{ __('portal.exec.bands') }}</h2><p>{{ __('portal.exec.bands_sub') }}</p></div></header>
        <div class="pt-chart pt-chart--h260"><canvas data-chart="bands" role="img" aria-label="{{ __('portal.exec.bands') }}"></canvas></div>
    </article>
</section>
<p class="pt-defs">{{ __('portal.exec.definitions', ['cur' => $client->currency ?: 'EGP']) }}</p>
</div>
@endsection
@push('config')
    @include('portal.partials.config', ['mode' => 'executive'])
@endpush

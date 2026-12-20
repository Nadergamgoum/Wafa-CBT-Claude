@extends('portal.layout')
@section('title', __('portal.nav.zero'))
@section('content')
@php $identity = $user->may('member_identity'); @endphp
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }} · {{ __('portal.zero.eyebrow') }}</p>
    <h1>{{ __('portal.zero.title') }}</h1>
    <p class="pt-head__intro">{{ __('portal.zero.intro') }}</p>
</header>
@include('portal.partials.nodata')
<div data-hasdata @unless($coverage['has_data']) hidden @endunless>
@if ($identity)
    @include('portal.partials.person-search', ['label' => __('portal.zero.person_title')])
@endif
@include('portal.partials.filters', ['withAdvanced' => false])
<div class="pt-state" data-state hidden></div>
<section class="pt-agg" data-agg>
    <div class="pt-kpis pt-kpis--4" data-zero-kpis></div>
    <div class="pt-grid">
        <article class="pt-card pt-span-6"><header class="pt-card__head"><div><h2>{{ __('portal.zero.by_month') }}</h2></div></header>
            <div class="pt-chart pt-chart--h260"><canvas data-chart="z-monthly" role="img" aria-label="{{ __('portal.zero.by_month') }}"></canvas></div></article>
        <article class="pt-card pt-span-6" data-agg-card="sub_category"><header class="pt-card__head"><div><h2>{{ __('portal.zero.by_service') }}</h2></div></header><div class="pt-rank pt-rank--compact" data-arank="sub_category"></div></article>
        <article class="pt-card pt-span-7" data-agg-card="provider"><header class="pt-card__head"><div><h2>{{ __('portal.zero.by_provider') }}</h2></div></header><div class="pt-rank pt-rank--compact" data-arank="provider"></div></article>
        <article class="pt-card pt-span-5" data-agg-card="plan"><header class="pt-card__head"><div><h2>{{ __('portal.zero.by_plan') }}</h2></div></header><div class="pt-rank pt-rank--compact" data-arank="plan"></div></article>
    </div>
</section>
@if ($identity)
    @include('portal.partials.person', ['claimsTitle' => __('portal.an.zero_claims')])
@endif
</div>
@endsection
@push('config')
    @include('portal.partials.config', ['mode' => 'zero'])
@endpush

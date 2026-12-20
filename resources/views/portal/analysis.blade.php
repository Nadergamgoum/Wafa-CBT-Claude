@extends('portal.layout')
@section('title', __('portal.nav.analysis'))
@section('content')
@php $identity = $user->may('member_identity'); @endphp
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }} · {{ __('portal.an.eyebrow') }}</p>
    <h1>{{ __('portal.an.title') }}</h1>
</header>
@include('portal.partials.nodata')
<div data-hasdata @unless($coverage['has_data']) hidden @endunless>
@if ($identity)
    @include('portal.partials.person-search')
@else
    <p class="pt-note pt-note--card">{{ __('portal.an.search_off') }}</p>
@endif
@include('portal.partials.filters')
<p class="pt-estimates" data-estimates-note hidden>{{ __('portal.estimates_note') }}</p>
<div class="pt-state" data-state hidden></div>

<section class="pt-agg" data-agg>
    <header class="pt-subhead"><h2>{{ __('portal.an.aggregated') }}</h2><p>{{ __('portal.an.aggregated_sub') }}</p></header>
    <div class="pt-kpis pt-kpis--5" data-agg-kpis></div>
    <div class="pt-grid">
        <article class="pt-card pt-span-12"><header class="pt-card__head"><div><h2>{{ __('portal.an.charts.monthly') }}</h2></div></header>
            <div class="pt-chart pt-chart--h260"><canvas data-chart="a-monthly" role="img" aria-label="{{ __('portal.an.charts.monthly') }}"></canvas></div></article>
        @foreach (['sub_category' => 6, 'provider' => 6, 'plan' => 6, 'diagnosis' => 6] as $k => $span)
            <article class="pt-card pt-span-{{ $span }}" data-agg-card="{{ $k }}" hidden><header class="pt-card__head"><div><h2>{{ __('portal.an.charts.'.$k) }}</h2></div></header>
                <div class="pt-rank pt-rank--compact" data-arank="{{ $k }}"></div><p class="pt-note" data-anote="{{ $k }}" hidden></p></article>
        @endforeach
    </div>
    @if ($identity && $client->familyEnabled())
    <section class="pt-card pt-card--flush" data-families>
        <header class="pt-card__head"><div><h2>{{ __('portal.an.families') }}</h2><p>{{ __('portal.an.families_sub') }}</p></div></header>
        <div class="pt-famlist" data-family-list></div>
        <div class="pt-pager" data-fpager hidden><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-fpage="prev">{{ __('portal.prev') }}</button><span data-fpage-label></span><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-fpage="next">{{ __('portal.next') }}</button></div>
    </section>
    @endif
</section>
@if ($identity)
    @include('portal.partials.person')
@endif
</div>
@endsection
@push('config')
    @include('portal.partials.config', ['mode' => 'analysis'])
@endpush

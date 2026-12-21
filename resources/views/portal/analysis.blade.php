@extends('portal.layout')
@section('title', __('portal.ws.detail'))
@section('content')
@php $identity = $user->may('member_identity'); @endphp
@include('portal.partials.analytics-tabs')
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }} · {{ __('portal.an.eyebrow') }}</p>
    <h1>{{ __('portal.an.title') }}</h1>
</header>
@include('portal.partials.nodata')
<div data-hasdata @unless($coverage['has_data']) hidden @endunless>
@if ($identity)
    {{-- V5.1: employee and family look-ups live in Employees & Families only. --}}
    <a class="pt-crosslink" href="{{ route('client.employees') }}">@include('portal.partials.icon', ['name' => 'employees', 'size' => 20])<span><strong>{{ __('portal.an.people_link') }}</strong><small>{{ __('portal.an.people_link_sub') }}</small></span><span aria-hidden="true">{{ app()->getLocale() === 'ar' ? '←' : '→' }}</span></a>
@endif
@include('portal.partials.filters')
<div class="pt-state" data-state hidden></div>

<section class="pt-agg" data-agg>
    <header class="pt-subhead"><h2>{{ __('portal.an.aggregated') }}</h2><p>{{ __('portal.an.aggregated_sub') }}</p></header>
    <div class="pt-kpis pt-kpis--5" data-agg-kpis></div>
    <div data-est hidden></div>
    <div class="pt-grid">
        <article class="pt-card pt-span-12"><header class="pt-card__head"><div><h2>{{ __('portal.an.charts.monthly') }}</h2></div></header>
            <div class="pt-chart pt-chart--h260"><canvas data-chart="a-monthly" role="img" aria-label="{{ __('portal.an.charts.monthly') }}"></canvas></div></article>
        @foreach (['sub_category' => 6, 'provider' => 6, 'plan' => 6, 'region' => 6, 'diagnosis' => 12] as $k => $span)
            <article class="pt-card pt-span-{{ $span }}" data-agg-card="{{ $k }}" hidden><header class="pt-card__head"><div><h2>{{ __('portal.an.charts.'.$k) }}</h2></div></header>
                <div class="pt-rank pt-rank--compact" data-arank="{{ $k }}"></div><p class="pt-note" data-anote="{{ $k }}" hidden></p></article>
        @endforeach
    </div>
</section>
</div>
@endsection
@push('config')
    @include('portal.partials.config', ['mode' => 'analysis'])
@endpush

@extends('portal.layout')
@section('title', __('portal.members_title'))
@section('content')
@php $published = (bool) $client->lastPublished('members'); @endphp
<header class="pt-head pt-head--row">
    <div>
        <p class="pt-eyebrow">{{ $client->displayName() }} · {{ __('portal.members_sub') }}</p>
        <h1>{{ __('portal.members_title') }}</h1>
        @if ($published && ($membersInfo['as_of_label'] ?? null))<p class="pt-head__intro">{{ __('portal.members_as_of') }} <strong>{{ $membersInfo['as_of_label'] }}</strong></p>@endif
    </div>
    @if ($published && $user->may('members_export'))
        <form method="post" action="{{ route('client.members.export') }}" class="pt-head__actions" data-export>@csrf
            <button class="pt-btn pt-btn--primary" type="submit"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M5 20h14v-2H5v2zM19 9h-4V3H9v6H5l7 7 7-7z"/></svg>{{ __('portal.export') }}</button>
            <small class="pt-muted">{{ __('portal.export_note') }}</small></form>
    @endif
</header>
@if (! $published)
    <section class="pt-empty">
        <span class="pt-empty__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="34" height="34"><path fill="currentColor" d="M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg></span>
        <h2>{{ __('portal.members_empty_title') }}</h2>
        <p>{{ __('portal.members_empty_text') }}</p>
    </section>
@else
<section class="pt-kpis pt-kpis--4" data-mstats>
    <article class="pt-kpi"><span class="pt-kpi__label">{{ __('portal.members_total') }}</span><strong class="pt-kpi__value" data-ms="total">—</strong></article>
    <article class="pt-kpi"><span class="pt-kpi__label">{{ __('portal.principals') }}</span><strong class="pt-kpi__value" data-ms="principals">—</strong></article>
    <article class="pt-kpi"><span class="pt-kpi__label">{{ __('portal.dependents') }}</span><strong class="pt-kpi__value" data-ms="dependents">—</strong></article>
    <article class="pt-kpi"><span class="pt-kpi__label">{{ __('portal.f.plan') }}</span><div class="pt-minibars" data-ms="by_plan"></div></article>
</section>
<section class="pt-filters" data-mfilters>
    <div class="pt-filters__grid">
        <label class="pt-field pt-field--wide"><span>{{ __('portal.an.filters') }}</span><input type="search" data-m="q" maxlength="80" placeholder="{{ __('portal.members_search') }}"></label>
        @foreach (['class', 'plan', 'branch', 'relation', 'gender'] as $k)
            <label class="pt-field" data-mf="{{ $k }}" hidden><span>{{ __('portal.f.'.$k) }}</span><select data-m="{{ $k }}"><option value="">{{ __('portal.any') }}</option></select></label>
        @endforeach
    </div>
    <div class="pt-filters__foot">
        <div class="pt-seg" data-mviews role="group" hidden>
            <button type="button" class="is-on" data-mview="list" aria-pressed="true">{{ __('portal.members_view.list') }}</button>
            <button type="button" data-mview="family" aria-pressed="false">{{ __('portal.members_view.family') }}</button>
        </div>
        <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-mreset>{{ __('portal.reset') }}</button>
    </div>
</section>
<div class="pt-state" data-state hidden></div>
<section class="pt-card pt-card--flush">
    <p class="pt-note" data-munlinked hidden></p>
    <div class="pt-tablewrap"><table class="pt-table pt-table--members" data-mtable><thead><tr></tr></thead><tbody></tbody></table></div>
    <div class="pt-pager" data-pager hidden><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-page="prev">{{ __('portal.prev') }}</button><span data-page-label></span><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-page="next">{{ __('portal.next') }}</button></div>
</section>
@endif
@endsection
@push('config')
    @include('portal.partials.config', ['mode' => 'members'])
@endpush

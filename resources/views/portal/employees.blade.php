@extends('portal.layout')
@section('title', __('portal.emp.title'))
@section('body_class', 'pt--emp')
@section('content')
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }}</p>
    <h1>{{ __('portal.emp.title') }}</h1>
    <p class="pt-head__intro">{{ __('portal.emp.sub') }}</p>
</header>
@include('portal.partials.nodata')
<div data-hasdata @unless($coverage['has_data']) hidden @endunless>
<section class="pt-empsearch" role="search">
    <label for="emp-q" class="pt-empsearch__label">{{ __('portal.emp.search_label') }}</label>
    <div class="pt-empsearch__box">
        @include('portal.partials.icon', ['name' => 'employees', 'size' => 22])
        <input id="emp-q" type="search" autocomplete="off" placeholder="{{ __('portal.emp.search_ph') }}" data-emp-q aria-describedby="emp-hint">
        <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-emp-clear hidden>{{ __('portal.reset') }}</button>
    </div>
    <small id="emp-hint" class="pt-hint">{{ __('portal.emp.hint') }} {{ __('portal.an.search_hint') }}</small>
</section>
<div class="pt-state" data-state hidden></div>
<section data-emp-results hidden aria-live="polite">
    <h2 class="pt-section-title">{{ __('portal.emp.results') }}</h2>
    <div class="pt-personcards" data-emp-list></div>
</section>
<section data-emp-detail hidden aria-live="polite">
    <button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-emp-back>{{ app()->getLocale() === 'ar' ? '→' : '←' }} {{ __('portal.emp.back_results') }}</button>
    <div data-emp-body></div>
</section>
<section data-emp-start>
    <p class="pt-hint">{{ __('portal.emp.start') }}</p>
    @if ($client->familyEnabled())
        <h2 class="pt-section-title">{{ __('portal.emp.top_families') }}</h2>
        <div class="pt-famcards" data-emp-families><div class="pt-skel pt-skel--card"></div><div class="pt-skel pt-skel--card"></div><div class="pt-skel pt-skel--card"></div></div>
        <nav class="pt-pager" data-emp-fampager hidden></nav>
    @endif
</section>
</div>
@endsection
@push('config')
@include('portal.partials.config', ['mode' => 'employees', 'extra' => ['i18n' => array_merge(['emp' => __('portal.emp'), 'est' => __('portal.est')], [
    'an' => __('portal.an'), 'f' => __('portal.f'), 'col' => __('portal.col'), 'v' => __('portal.v'), 'sort' => __('portal.sort'), 'loading' => __('portal.loading'),
    'error' => __('portal.error'), 'retry' => __('portal.retry'), 'prev' => __('portal.prev'), 'next' => __('portal.next'), 'page_of' => __('portal.page_of'),
    'search_none' => __('portal.an.search_none'), 'exec' => __('portal.exec'), 'empty' => __('portal.empty'), 'member_cols' => __('portal.member_cols')])]])
@endpush

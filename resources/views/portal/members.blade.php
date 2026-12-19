@extends('portal.layout')
@section('title', __('portal.members_title'))
@section('content')
<div class="pt-head">
    <div>
        <p class="pt-eyebrow">{{ $client->displayName() }} · {{ __('portal.members_sub') }}</p>
        <h1>{{ __('portal.members_title') }}</h1>
        <div class="pt-coverage"><div class="pt-coverage__main"><span class="pt-coverage__label">{{ __('portal.members_as_of') }}</span><strong>{{ $membersInfo['as_of_label'] ?? __('portal.not_published') }}</strong></div></div>
    </div>
    @if ($user->may('members_export'))
        <div class="pt-head__actions"><form method="post" action="{{ route('client.members.export') }}" data-export>@csrf
            <button class="pt-btn pt-btn--primary" type="submit"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M5 20h14v-2H5v2zM19 9h-4V3H9v6H5l7 7 7-7z"/></svg>{{ __('portal.export') }}</button></form>
            <small class="pt-muted">{{ __('portal.export_note') }}</small></div>
    @endif
</div>
<section class="pt-kpis" data-mstats>
    <article class="pt-kpi"><span class="pt-kpi__label">{{ __('portal.members_total') }}</span><strong class="pt-kpi__value" data-ms="total">&nbsp;</strong></article>
    <article class="pt-kpi"><span class="pt-kpi__label">{{ __('portal.principals') }}</span><strong class="pt-kpi__value" data-ms="principals">&nbsp;</strong></article>
    <article class="pt-kpi"><span class="pt-kpi__label">{{ __('portal.dependents') }}</span><strong class="pt-kpi__value" data-ms="dependents">&nbsp;</strong></article>
    <article class="pt-kpi pt-kpi--plans"><span class="pt-kpi__label">{{ __('portal.f.plan') }}</span><div class="pt-minibars" data-ms="by_plan"></div></article>
</section>
<section class="pt-filters" data-mfilters>
    <div class="pt-filters__row">
        <label class="pt-field pt-field--inline pt-field--grow"><span>{{ __('portal.search') }}</span><input type="search" data-m="q" maxlength="80" placeholder="{{ __('portal.members_search') }}"></label>
        <div class="pt-seg" data-mviews role="group" aria-label="{{ __('portal.members_view.list') }}" hidden>
            <button type="button" class="pt-seg__btn is-on" data-mview="list" aria-pressed="true">{{ __('portal.members_view.list') }}</button>
            <button type="button" class="pt-seg__btn" data-mview="family" aria-pressed="false">{{ __('portal.members_view.family') }}</button>
        </div>
        @foreach (['plan', 'class', 'relation', 'gender', 'branch'] as $k)
            <label class="pt-field pt-field--inline"><span>{{ __('portal.f.'.$k) }}</span><select data-m="{{ $k }}"><option value="">{{ __('portal.any') }}</option></select></label>
        @endforeach
        <div class="pt-filters__actions"><button type="button" class="pt-btn pt-btn--ghost" data-mreset>{{ __('portal.reset') }}</button></div>
    </div>
</section>
<div class="pt-state" data-state hidden></div>
<section class="pt-card pt-card--flat">
    <p class="pt-note" data-munlinked hidden></p>
    <div class="pt-tablewrap"><table class="pt-table pt-table--members" data-mtable><thead><tr></tr></thead><tbody></tbody></table></div>
    <div class="pt-pager" data-pager><button type="button" class="pt-btn pt-btn--soft" data-page="prev">{{ __('portal.prev') }}</button><span data-page-label></span><button type="button" class="pt-btn pt-btn--soft" data-page="next">{{ __('portal.next') }}</button></div>
</section>
@endsection
@push('config')
@php($portalConfig = [
    'mode' => 'members', 'locale' => app()->getLocale(), 'endpoints' => ['members' => route('client.api.members'), 'export' => route('client.members.export')],
    'i18n' => ['loading' => __('portal.loading'), 'empty' => __('portal.no_members'), 'error' => __('portal.error'), 'retry' => __('portal.retry'), 'page_of' => __('portal.page_of'), 'any' => __('portal.any'), 'v' => __('portal.v'),
        'cols' => __('portal.member_cols'), 'family_size' => __('portal.family.size'), 'show_dependents' => __('portal.show_dependents'), 'unlinked' => __('portal.members_unlinked')],
])
<script type="application/json" id="portal-config">{!! json_encode($portalConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

{{-- Selected employee / member (authorised users only; rendered by the script from /api/person). No status is ever shown. --}}
<section class="pt-person" data-person hidden>
    <button type="button" class="pt-back" data-clear-person><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/></svg>{{ __('portal.an.clear_person') }}</button>
    <header class="pt-profile" data-profile></header>
    <div class="pt-kpis pt-kpis--5" data-person-kpis></div>
    <div class="pt-grid">
        <article class="pt-card pt-span-12" data-family-panel hidden>
            <header class="pt-card__head"><div><h2>{{ __('portal.an.family') }}</h2><p data-family-sub></p></div></header>
            <div class="pt-family" data-family></div>
        </article>
        <article class="pt-card pt-span-6"><header class="pt-card__head"><div><h2>{{ __('portal.an.by_service') }}</h2></div></header><div class="pt-rank pt-rank--compact" data-prank="sub_category"></div></article>
        <article class="pt-card pt-span-6"><header class="pt-card__head"><div><h2>{{ __('portal.an.by_provider') }}</h2></div></header><div class="pt-rank pt-rank--compact" data-prank="provider"></div></article>
        <article class="pt-card pt-span-12" data-pdiag-card><header class="pt-card__head"><div><h2>{{ __('portal.an.by_diagnosis') }}</h2></div></header><div class="pt-rank pt-rank--compact" data-prank="diagnosis"></div></article>
        <article class="pt-card pt-span-12" data-claims-card>
            <header class="pt-card__head"><div><h2 data-claims-title>{{ $claimsTitle ?? __('portal.an.claims') }}</h2><p data-claims-sub>&nbsp;</p></div>
                <label class="pt-field pt-field--inline"><span class="pt-sr">Sort</span><select data-sort>@foreach (__('portal.sort') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label></header>
            <div class="pt-tablewrap"><table class="pt-table pt-table--cards" data-claims><thead><tr></tr></thead><tbody></tbody></table></div>
            <div class="pt-pager" data-pager hidden><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-page="prev">{{ __('portal.prev') }}</button><span data-page-label></span><button type="button" class="pt-btn pt-btn--soft pt-btn--sm" data-page="next">{{ __('portal.next') }}</button></div>
        </article>
    </div>
</section>

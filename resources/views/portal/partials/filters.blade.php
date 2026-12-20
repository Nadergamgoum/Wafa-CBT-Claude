{{-- Client business filters (V4): insurance months / dates, canonical plan and region, medical service, provider; diagnosis under Advanced. --}}
@php $fa = $client->fields(); $ok = fn ($f) => $fa->allows('consumption', $f, 'filterable'); @endphp
<section class="pt-filters" data-filters aria-label="{{ __('portal.an.filters') }}">
    <div class="pt-filters__grid">
        <label class="pt-field" data-policy-field hidden><span>{{ __('portal.policy_year') }}</span><select data-f="period"></select></label>
        <div class="pt-field pt-months" data-months-field hidden><span>{{ __('portal.months') }}</span>
            <details class="pt-months__dd" data-months-dd><summary data-months-summary>{{ __('portal.all_months') }}</summary>
                <div class="pt-months__list" data-months-list role="group" aria-label="{{ __('portal.months') }}"></div></details></div>
        <label class="pt-field"><span>{{ __('portal.from') }}</span><input type="date" data-f="from"></label>
        <label class="pt-field"><span>{{ __('portal.to') }}</span><input type="date" data-f="to"></label>
        @foreach (['plan', 'region', 'sub_category'] as $k)
            @if ($ok($k))<label class="pt-field" data-opt-field="{{ $k }}" hidden><span>{{ __('portal.f.'.$k) }}</span><select data-f="{{ $k }}"><option value="">{{ __('portal.any') }}</option></select></label>@endif
        @endforeach
        @if ($ok('provider'))
            <div class="pt-field pt-typeahead" data-lookup="provider"><span>{{ __('portal.f.provider') }}</span>
                <input type="search" maxlength="80" autocomplete="off" placeholder="{{ __('portal.an.provider_ph') }}" aria-autocomplete="list" role="combobox" aria-expanded="false">
                <ul class="pt-typeahead__list" role="listbox" hidden></ul></div>
        @endif
        @if (($withAdvanced ?? true) && $ok('diagnosis'))
            <details class="pt-advanced">
                <summary>{{ __('portal.an.advanced') }}</summary>
                <div class="pt-field pt-typeahead" data-lookup="diagnosis"><span>{{ __('portal.f.diagnosis') }}</span>
                    <input type="search" maxlength="80" autocomplete="off" placeholder="{{ __('portal.an.diagnosis_ph') }}" aria-autocomplete="list" role="combobox" aria-expanded="false">
                    <ul class="pt-typeahead__list" role="listbox" hidden></ul></div>
            </details>
        @endif
    </div>
    <div class="pt-filters__foot"><div class="pt-chips" data-chips aria-live="polite"></div><button type="button" class="pt-btn pt-btn--ghost pt-btn--sm" data-reset hidden>{{ __('portal.reset') }}</button></div>
</section>

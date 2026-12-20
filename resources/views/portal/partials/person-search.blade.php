<section class="pt-search" data-person-search>
    <label class="pt-search__label" for="pt-person-q">{{ $label ?? __('portal.an.search_label') }}</label>
    <div class="pt-search__box">
        <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg>
        <input id="pt-person-q" type="search" maxlength="80" autocomplete="off" spellcheck="false" placeholder="{{ __('portal.an.search_ph') }}" role="combobox" aria-expanded="false" aria-controls="pt-person-list" aria-autocomplete="list">
        <span class="pt-search__spin" data-spin hidden aria-hidden="true"></span>
    </div>
    <ul class="pt-search__list" id="pt-person-list" role="listbox" hidden></ul>
    <p class="pt-search__hint">{{ __('portal.an.search_hint') }}</p>
</section>

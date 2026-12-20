<section class="pt-empty" data-nodata @if($coverage['has_data']) hidden @endif>
    <span class="pt-empty__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="34" height="34"><path fill="currentColor" d="M19 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2zm0 16H5V5h14v14zM7 12h2v5H7v-5zm4-5h2v10h-2V7zm4 7h2v3h-2v-3z"/></svg></span>
    <h2>{{ __('portal.no_data_title') }}</h2>
    <p>{{ __('portal.no_data_text') }}</p>
</section>

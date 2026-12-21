{{-- V5.2: one page-level "Coming soon" explanation; disabled buttons on the page point to it (aria-describedby). --}}
<div class="pt-soonbar" role="note" id="soon-note">
    <span class="pt-soonbar__icon" aria-hidden="true">@include('portal.partials.icon', ['name' => 'info', 'size' => 20])</span>
    <div><strong>{{ $title }}</strong><p>{{ $text }} {{ __('portal.soon_prepared') }}</p></div>
</div>

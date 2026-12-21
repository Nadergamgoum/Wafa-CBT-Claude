{{-- V5.2: Insurance Analytics workspace. One sidebar entry; the two views are tabs (links, so each keeps its own URL). --}}
@php $tab = request()->routeIs('client.analysis') ? 'detail' : 'overview'; @endphp
<div class="pt-ws">
    <p class="pt-ws__title">@include('portal.partials.icon', ['name' => 'analytics', 'size' => 18])<span>{{ __('portal.ws.title') }}</span></p>
    <nav class="pt-tabs pt-ws__tabs" aria-label="{{ __('portal.ws.title') }}">
        <a href="{{ route('client.dashboard') }}" @class(['pt-ws__tab', 'is-active' => $tab === 'overview']) @if($tab === 'overview') aria-current="page" @endif>
            <strong>{{ __('portal.ws.overview') }}</strong><small>{{ __('portal.ws.overview_sub') }}</small></a>
        <a href="{{ route('client.analysis') }}" @class(['pt-ws__tab', 'is-active' => $tab === 'detail']) @if($tab === 'detail') aria-current="page" @endif>
            <strong>{{ __('portal.ws.detail') }}</strong><small>{{ __('portal.ws.detail_sub') }}</small></a>
    </nav>
</div>

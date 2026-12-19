@php
    $locale = app()->getLocale();
    $rtl = $locale === 'ar';
    $client = $client ?? auth('client')->user()?->client;
    $user = $user ?? auth('client')->user();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="same-origin">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('portal.title')) · WAFA</title>
    <link rel="icon" href="{{ asset('images/brand/favicon-32.png') }}" sizes="32x32">
    @vite(['resources/css/portal.css', 'resources/js/portal.js'])
</head>
<body class="pt {{ $rtl ? 'is-rtl' : '' }} @yield('body_class')">
@if ($client?->is_demo)
    <div class="pt-demo" role="status">
        <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12 2 1 21h22L12 2zm0 6 .9 7h-1.8L12 8zm-1 9h2v2h-2v-2z"/></svg>
        <strong>{{ __('portal.demo_banner', ['client' => $client->displayName()]) }}</strong>
        @if ($rtl)<span class="pt-demo__alt" lang="en" dir="ltr">DEMO DATA — Illustrative figures, not actual {{ $client->name }} consumption.</span>@endif
    </div>
@endif
@hasSection('shell')
    @yield('shell')
@else
<header class="pt-top">
    <div class="pt-top__brand">
        <img class="pt-top__wafa" src="{{ asset('images/brand/wafa-logo.svg') }}" alt="WAFA" width="112" height="40">
        <span class="pt-top__sep" aria-hidden="true"></span>
        <span class="pt-client">
            @if ($client?->logoUrl())
                <img src="{{ $client->logoUrl() }}" alt="{{ $client->displayName() }}" class="pt-client__logo">
            @else
                <span class="pt-client__mono" aria-hidden="true">{{ $client?->initials() }}</span>
            @endif
            <span class="pt-client__text"><strong title="{{ $client?->displayName() }}">{{ $client?->displayName() }}</strong><small>{{ __('portal.title') }}</small></span>
        </span>
    </div>
    <div class="pt-top__tools">
        <a class="pt-chipbtn pt-chipbtn--lang" href="{{ route('client.locale', $rtl ? 'en' : 'ar') }}" lang="{{ $rtl ? 'en' : 'ar' }}" aria-label="{{ __('portal.language') }}"><span class="pt-long">{{ __('portal.language') }}</span><span class="pt-short" aria-hidden="true">{{ $rtl ? 'EN' : 'ع' }}</span></a>
        <span class="pt-user" title="{{ $user?->email }}"><span class="pt-user__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user?->name ?? '?', 0, 1)) }}</span><span class="pt-user__name">{{ $user?->name }}</span></span>
        <form method="post" action="{{ route('client.logout') }}">@csrf<button class="pt-chipbtn pt-chipbtn--ghost pt-chipbtn--out" type="submit" aria-label="{{ __('portal.sign_out') }}"><svg class="pt-short" aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M10 17v-2h4V9h-4V7l-5 5 5 5zm9-14H12v2h7v14h-7v2h7a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2z"/></svg><span class="pt-long">{{ __('portal.sign_out') }}</span></button></form>
    </div>
</header>
<div class="pt-body">
    <nav class="pt-nav" aria-label="{{ __('portal.portal') }}">
        @php $nav = [['client.dashboard', 'dashboard', 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z'],
            ['client.consumptions', 'consumptions', 'M3 3h2v16h16v2H3V3zm4 10h3v4H7v-4zm5-5h3v9h-3V8zm5 3h3v6h-3v-6z']];
            if ($user?->may('members')) { $nav[] = ['client.members', 'members', 'M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z']; }
        @endphp
        @foreach ($nav as [$route, $key, $icon])
            <a href="{{ route($route) }}" @class(['pt-nav__item', 'is-active' => request()->routeIs($route)]) @if(request()->routeIs($route)) aria-current="page" @endif>
                <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="{{ $icon }}"/></svg>
                <span>{{ __('portal.nav.'.$key) }}</span>
            </a>
        @endforeach
    </nav>
    <main class="pt-main" id="main">
        @yield('content')
        <footer class="pt-foot">
            <span>{{ __('portal.powered') }}</span>
            {{-- V2: no standing "actual only" claim; the estimates note appears on the dashboard only when estimates are included. --}}
        </footer>
    </main>
</div>
@endif
@stack('config')
</body>
</html>

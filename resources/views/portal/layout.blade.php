@php
    $locale = app()->getLocale();
    $rtl = $locale === 'ar';
    $client = $client ?? auth('client')->user()?->client;
    $user = $user ?? auth('client')->user();
    $coverage = $coverage ?? null;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="same-origin">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#06334a">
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
@php
    $icons = [
        'dashboard' => 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z',
        'analysis' => 'M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z',
        'zero' => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 0 1-6.32-12.9l11.22 11.22A7.96 7.96 0 0 1 12 20zm6.32-3.1L7.1 5.68A8 8 0 0 1 18.32 16.9z',
        'members' => 'M16 11c1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 3-1.34 3-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z',
    ];
    $nav = [['client.dashboard', 'dashboard'], ['client.analysis', 'analysis'], ['client.zero', 'zero']];
    if ($user?->may('members')) { $nav[] = ['client.members', 'members']; }
@endphp
<div class="pt-app">
    <aside class="pt-side" aria-label="{{ __('portal.portal') }}">
        <div class="pt-side__brand">
            <img src="{{ asset('images/brand/wafa-logo-reversed.svg') }}" alt="WAFA" width="112" height="40">
        </div>
        <div class="pt-side__client">
            @if ($client?->logoUrl())
                <img src="{{ $client->logoUrl() }}" alt="" class="pt-side__logo">
            @else
                <span class="pt-side__mono" aria-hidden="true">{{ $client?->initials() }}</span>
            @endif
            <span><strong title="{{ $client?->displayName() }}">{{ $client?->displayName() }}</strong><small>{{ __('portal.title') }}</small></span>
        </div>
        <nav class="pt-nav">
            @foreach ($nav as [$route, $key])
                <a href="{{ route($route) }}" @class(['pt-nav__item', 'is-active' => request()->routeIs($route)]) @if(request()->routeIs($route)) aria-current="page" @endif>
                    <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="{{ $icons[$key] }}"/></svg>
                    <span class="pt-nav__long">{{ __('portal.nav.'.$key) }}</span><span class="pt-nav__short">{{ __('portal.nav_short.'.$key) }}</span>
                </a>
            @endforeach
        </nav>
        <p class="pt-side__foot">{{ __('portal.powered') }}</p>
    </aside>
    <div class="pt-shell">
        <header class="pt-top">
            <div class="pt-top__lead">
                <img class="pt-top__wafa" src="{{ asset('images/brand/wafa-logo-reversed.svg') }}" alt="WAFA" width="90" height="32">
                @if ($coverage && ($coverage['data_through_label'] ?? null))
                    <span class="pt-through"><span class="pt-through__dot" aria-hidden="true"></span>{{ __('portal.coverage_through', ['date' => $coverage['data_through_label']]) }}</span>
                @endif
            </div>
            <div class="pt-top__tools">
                <a class="pt-chipbtn" href="{{ route('client.locale', $rtl ? 'en' : 'ar') }}" lang="{{ $rtl ? 'en' : 'ar' }}" aria-label="{{ __('portal.language') }}"><span class="pt-long">{{ __('portal.language') }}</span><span class="pt-short" aria-hidden="true">{{ $rtl ? 'EN' : 'ع' }}</span></a>
                <span class="pt-user" title="{{ $user?->name }}"><span class="pt-user__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user?->name ?? '?', 0, 1)) }}</span><span class="pt-user__name">{{ $user?->name }}</span></span>
                <form method="post" action="{{ route('client.logout') }}">@csrf<button class="pt-chipbtn pt-chipbtn--ghost" type="submit" aria-label="{{ __('portal.sign_out') }}"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M10 17v-2h4V9h-4V7l-5 5 5 5zm9-14H12v2h7v14h-7v2h7a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2z"/></svg><span class="pt-long">{{ __('portal.sign_out') }}</span></button></form>
            </div>
        </header>
        <main class="pt-main" id="main">
            @yield('content')
            <footer class="pt-foot"><span>{{ __('portal.powered') }}</span><span>{{ $client?->displayName() }}</span></footer>
        </main>
    </div>
</div>
@endif
@stack('config')
</body>
</html>

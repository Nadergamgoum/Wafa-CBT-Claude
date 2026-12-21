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
    // V5.1/V5.2: modules WAFA has not switched on keep their sidebar entry and preview page, with a small "Coming soon"
    // tag; nothing that implies requests or tickets are being processed (no My Requests, no bell, no counts) is shown.
    $feat = \App\Portal\Features::states();
    $reqLive = $feat['requests'];
    $unread = $user && $reqLive ? \App\Models\Portal\PortalNotification::query()->where('client_user_id', $user->id)->whereNull('read_at')->count() : 0;
    $awaiting = $reqLive && $user?->may('requests') ? \App\Models\Portal\ServiceRequest::query()->visibleTo($user)->where('status', 'info_required')->count() : 0;
    // Item: [route, icon, badge, label key, coming-soon, extra active routes]
    $groups = [
        // V5.2: one Insurance Analytics entry; Executive Overview and Detailed Analysis are tabs inside the workspace.
        'analytics' => array_filter([
            $user?->may('dashboard') ? ['client.dashboard', 'analytics', null, 'analytics', false, ['client.analysis']] : null,
        ]),
        'people' => array_filter([
            $user?->may('dashboard') && $user?->may('member_identity') ? ['client.employees', 'employees', null] : null,
            $user?->may('members') ? ['client.members', 'members', null] : null,
        ]),
        'services' => array_filter([
            $user?->may('requests') ? ['client.requests.index', 'requests_new', null, null, ! $reqLive, ['client.requests.create']] : null,
            $reqLive && $user?->may('requests') ? ['client.requests.mine', 'requests', $awaiting ?: null, null, false, ['client.requests.show']] : null,
            $user?->may('support') ? ['client.support.index', 'support', null, 'support', ! $feat['support'], ['client.support.*']] : null,
            $user?->may('policies') ? ['client.policies', 'policies', null, 'policies', ! $feat['policies'], ['client.policies.*']] : null,
        ]),
        'account' => array_filter([
            $reqLive ? ['client.notifications', 'bell', $unread ?: null, 'notifications'] : null,
            ['client.account', 'account', null],
            $user?->may('users_manage') ? ['client.account.users', 'users', null] : null,
        ]),
    ];
    $active = fn ($it) => request()->routeIs($it[0], ...($it[5] ?? []));
@endphp
<div class="pt-app" data-app>
    <aside class="pt-side" id="pt-side" aria-label="{{ __('portal.portal') }}" data-side>
        <div class="pt-side__brand">
            <img src="{{ asset('images/brand/wafa-logo-reversed.svg') }}" alt="WAFA" width="112" height="40">
            <button type="button" class="pt-side__close" data-drawer-close aria-label="{{ __('portal.close_menu') }}">@include('portal.partials.icon', ['name' => 'close', 'size' => 22])</button>
        </div>
        <div class="pt-side__client">
            @if ($client?->logoUrl())
                <img src="{{ $client->logoUrl() }}" alt="" class="pt-side__logo">
            @else
                <span class="pt-side__mono" aria-hidden="true">{{ $client?->initials() }}</span>
            @endif
            <span><strong title="{{ $client?->displayName() }}">{{ $client?->displayName() }}</strong><small>{{ __('portal.title') }}</small></span>
        </div>
        <nav class="pt-nav" aria-label="{{ __('portal.menu') }}">
            @foreach ($groups as $g => $items)
                @continue(! $items)
                <details class="pt-nav__group" open data-navgroup="{{ $g }}">
                    <summary class="pt-nav__heading"><span>{{ __('portal.nav_groups.'.$g) }}</span>@include('portal.partials.icon', ['name' => 'chevron', 'size' => 16, 'class' => 'pt-nav__chev'])</summary>
                    @foreach ($items as $it)
                        @php [$route, $icon, $badge] = $it; $label = $it[3] ?? $icon; $soon = $it[4] ?? false; $on = $active($it); @endphp
                        <a href="{{ route($route) }}" @class(['pt-nav__item', 'is-active' => $on]) @if($on) aria-current="page" @endif>
                            @include('portal.partials.icon', ['name' => $icon, 'size' => 20])
                            <span class="pt-nav__label">{{ __('portal.nav5.'.$label) }}</span>
                            @if ($soon)<span class="pt-nav__soon">{{ __('portal.req.soon.badge') }}</span>@endif
                            @if ($badge)<span class="pt-nav__badge" aria-label="{{ $badge }}">{{ $badge > 99 ? '99+' : $badge }}</span>@endif
                        </a>
                    @endforeach
                </details>
            @endforeach
        </nav>
        <p class="pt-side__foot">{{ __('portal.powered') }}</p>
    </aside>
    <div class="pt-scrim" data-drawer-close hidden></div>
    <div class="pt-shell">
        <header class="pt-top">
            <div class="pt-top__lead">
                <button type="button" class="pt-menubtn" data-drawer-open aria-controls="pt-side" aria-expanded="false" aria-label="{{ __('portal.menu') }}">@include('portal.partials.icon', ['name' => 'menu', 'size' => 24])</button>
                <img class="pt-top__wafa" src="{{ asset('images/brand/wafa-logo-reversed.svg') }}" alt="WAFA" width="90" height="32">
                @if ($coverage && ($coverage['data_through_label'] ?? null))
                    <span class="pt-through"><span class="pt-through__dot" aria-hidden="true"></span>{{ __('portal.coverage_through', ['date' => $coverage['data_through_label']]) }}</span>
                @endif
            </div>
            <div class="pt-top__tools">
                @if ($reqLive)
                <a class="pt-bell" href="{{ route('client.notifications') }}" aria-label="{{ __('portal.notif.title') }}{{ $unread ? ' · '.__('portal.notif.unread', ['n' => $unread]) : '' }}">
                    @include('portal.partials.icon', ['name' => 'bell', 'size' => 20])@if ($unread)<span class="pt-bell__n">{{ $unread > 9 ? '9+' : $unread }}</span>@endif</a>
                @endif
                <a class="pt-chipbtn" href="{{ route('client.locale', $rtl ? 'en' : 'ar') }}" lang="{{ $rtl ? 'en' : 'ar' }}" aria-label="{{ __('portal.language') }}"><span class="pt-long">{{ __('portal.language') }}</span><span class="pt-short" aria-hidden="true">{{ $rtl ? 'EN' : 'ع' }}</span></a>
                <a class="pt-user" href="{{ route('client.account') }}" title="{{ $user?->name }}"><span class="pt-user__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user?->name ?? '?', 0, 1)) }}</span><span class="pt-user__name">{{ $user?->name }}</span></a>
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

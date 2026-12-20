@extends('portal.layout')
@section('title', __('portal.acct.title'))
@section('content')
@php $tz = config('portal.timezone'); @endphp
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }}</p>
    <h1>{{ __('portal.acct.title') }}</h1>
    <p class="pt-head__intro">{{ __('portal.acct.sub') }}</p>
</header>
@include('portal.requests.partials.flash')
@if ($errors->has('email') && ! $errors->email->any())<div class="pt-flash pt-flash--err" role="alert">{{ $errors->first('email') }}</div>@endif
<div class="pt-grid">
    <section class="pt-card pt-span-7">
        <header class="pt-card__head"><div><h2>{{ __('portal.acct.profile') }}</h2></div></header>
        <form method="post" action="{{ route('client.account.profile') }}" class="pt-formgrid">@csrf
            <label class="pt-field"><span>{{ __('portal.acct.name') }}</span><input type="text" name="name" value="{{ old('name', $user->name) }}" required minlength="2" maxlength="120" autocomplete="name">
                @error('name')<small class="pt-error">{{ $message }}</small>@enderror</label>
            <label class="pt-field"><span>{{ __('portal.acct.language') }}</span><select name="locale">
                <option value="en" @selected(($user->locale ?: 'en') === 'en')>English</option><option value="ar" @selected($user->locale === 'ar')>العربية</option></select></label>
            <div class="pt-field"><span>{{ __('portal.acct.email') }}</span><div class="pt-readonly" dir="ltr">{{ $user->email }}</div>
                @if ($user->pending_email && $user->email_token_expires_at?->isFuture())<small class="pt-hint">{{ __('portal.acct.email_pending', ['email' => $user->pending_email]) }}</small>@endif</div>
            <div class="pt-field"><span>{{ __('portal.acct.organisation') }}</span><div class="pt-readonly">{{ $client->displayName() }}</div></div>
            <div class="pt-field"><span>{{ __('portal.acct.role') }}</span><div class="pt-readonly">{{ __('portal.acct.roles.'.$user->role) }}</div><small class="pt-hint">{{ __('portal.acct.role_note') }}</small></div>
            <div class="pt-formgrid__actions"><button class="pt-btn pt-btn--primary" type="submit">{{ __('portal.acct.save') }}</button></div>
        </form>
    </section>
    <section class="pt-card pt-span-5">
        <header class="pt-card__head"><div><h2>{{ __('portal.acct.security') }}</h2></div></header>
        <dl class="pt-dl">
            <div><dt>{{ __('portal.acct.last_login') }}</dt><dd>{{ $user->last_login_at?->timezone($tz)->translatedFormat('j M Y · H:i') ?? __('portal.acct.never') }}</dd></div>
            <div><dt>{{ __('portal.acct.password_changed') }}</dt><dd>{{ $user->password_changed_at?->timezone($tz)->translatedFormat('j M Y · H:i') ?? __('portal.acct.never') }}</dd></div>
        </dl>
        <p class="pt-note">@include('portal.partials.icon', ['name' => 'account', 'size' => 16]) {{ __('portal.acct.security_note') }}</p>
        @if ($user->may('users_manage'))<p><a class="pt-link" href="{{ route('client.account.users') }}">{{ __('portal.nav5.users') }}</a></p>@endif
    </section>
    <section class="pt-card pt-span-6" id="password">
        <header class="pt-card__head"><div><h2>{{ __('portal.acct.password') }}</h2><p>{{ __('portal.acct.password_rules') }}</p></div></header>
        <form method="post" action="{{ route('client.account.password') }}" class="pt-formgrid pt-formgrid--1">@csrf
            <label class="pt-field"><span>{{ __('portal.acct.current') }}</span><input type="password" name="current_password" required autocomplete="current-password" dir="ltr" maxlength="200">
                @error('current_password', 'password')<small class="pt-error">{{ $message }}</small>@enderror</label>
            <label class="pt-field"><span>{{ __('portal.acct.new') }}</span><input type="password" name="password" required minlength="12" autocomplete="new-password" dir="ltr" maxlength="200">
                @error('password', 'password')<small class="pt-error">{{ $message }}</small>@enderror</label>
            <label class="pt-field"><span>{{ __('portal.acct.confirm') }}</span><input type="password" name="password_confirmation" required autocomplete="new-password" dir="ltr" maxlength="200"></label>
            <div class="pt-formgrid__actions"><button class="pt-btn pt-btn--primary" type="submit">{{ __('portal.acct.password') }}</button></div>
        </form>
    </section>
    <section class="pt-card pt-span-6" id="email">
        <header class="pt-card__head"><div><h2>{{ __('portal.acct.email_change') }}</h2></div></header>
        <form method="post" action="{{ route('client.account.email') }}" class="pt-formgrid pt-formgrid--1">@csrf
            <label class="pt-field"><span>{{ __('portal.acct.new_email') }}</span><input type="email" name="email" required maxlength="190" dir="ltr" autocomplete="email" value="{{ old('email') }}">
                @error('email', 'email')<small class="pt-error">{{ $message }}</small>@enderror</label>
            <label class="pt-field"><span>{{ __('portal.acct.current') }}</span><input type="password" name="current_password" required autocomplete="current-password" dir="ltr" maxlength="200">
                @error('current_password', 'email')<small class="pt-error">{{ $message }}</small>@enderror</label>
            <div class="pt-formgrid__actions"><button class="pt-btn pt-btn--ghost" type="submit">{{ __('portal.acct.email_send') }}</button></div>
        </form>
    </section>
</div>
@endsection

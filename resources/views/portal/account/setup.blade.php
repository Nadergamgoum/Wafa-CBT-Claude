@extends('portal.layout')
@section('title', __('portal.acct.setup_title'))
@section('body_class', 'pt--login')
@section('shell')
<main class="pt-login">
    <section class="pt-login__panel">
        <div class="pt-login__top"><img src="{{ asset('images/brand/wafa-logo.svg') }}" alt="WAFA" width="132" height="47"></div>
        <p class="pt-eyebrow">{{ __('portal.portal') }}</p>
        <h1>{{ __('portal.acct.setup_title') }}</h1>
        @if ($invitee)
            <p class="pt-muted">{{ __('portal.acct.setup_intro', ['email' => $invitee->email]) }}</p>
            <form method="post" action="{{ route('client.setup', $token) }}" class="pt-form" novalidate>@csrf
                <label class="pt-field"><span>{{ __('portal.acct.new') }}</span><input type="password" name="password" required minlength="12" autocomplete="new-password" dir="ltr" maxlength="200"></label>
                <label class="pt-field"><span>{{ __('portal.acct.confirm') }}</span><input type="password" name="password_confirmation" required autocomplete="new-password" dir="ltr" maxlength="200"></label>
                <p class="pt-muted pt-small">{{ __('portal.acct.password_rules') }}</p>
                @if ($errors->any())<p class="pt-alert" role="alert">{{ $errors->first() }}</p>@endif
                <button class="pt-btn pt-btn--primary pt-btn--block" type="submit">{{ __('portal.acct.setup_title') }}</button>
            </form>
        @else
            <p class="pt-alert" role="alert">{{ __('portal.acct.setup_invalid') }}</p>
            <a class="pt-btn pt-btn--ghost" href="{{ route('client.login') }}">{{ __('portal.sign_in') }}</a>
        @endif
    </section>
    <aside class="pt-login__art" aria-hidden="true"><div class="pt-login__glass"><span class="pt-login__k">{{ __('portal.title') }}</span></div></aside>
</main>
@endsection

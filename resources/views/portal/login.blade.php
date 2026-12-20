@extends('portal.layout')
@section('title', __('portal.sign_in'))
@section('body_class', 'pt--login')
@section('shell')
<main class="pt-login">
    <section class="pt-login__panel">
        <div class="pt-login__top">
            <img src="{{ asset('images/brand/wafa-logo.svg') }}" alt="WAFA" width="132" height="47">
            <a class="pt-chipbtn" href="{{ route('client.locale', app()->getLocale() === 'ar' ? 'en' : 'ar') }}">{{ __('portal.language') }}</a>
        </div>
        <p class="pt-eyebrow">{{ __('portal.portal') }}</p>
        <h1>{{ __('portal.login_title') }}</h1>
        <p class="pt-muted">{{ __('portal.login_intro') }}</p>
        @if (session('portal_status'))<p class="pt-flash" role="status">{{ session('portal_status') }}</p>@endif
        <form method="post" action="{{ url('/client/login') }}" class="pt-form" novalidate>
            @csrf
            <label class="pt-field"><span>{{ __('portal.email') }}</span>
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus dir="ltr" maxlength="190"></label>
            <label class="pt-field"><span>{{ __('portal.password') }}</span>
                <input type="password" name="password" autocomplete="current-password" required dir="ltr" maxlength="200"></label>
            @if ($errors->any())<p class="pt-alert" role="alert">{{ $errors->first() }}</p>@endif
            <button class="pt-btn pt-btn--primary pt-btn--block" type="submit">{{ __('portal.sign_in') }}</button>
        </form>
        <p class="pt-muted pt-small">{{ __('portal.login_help') }}</p>
    </section>
    <aside class="pt-login__art" aria-hidden="true">
        <div class="pt-login__glass">
            <span class="pt-login__k">{{ __('portal.title') }}</span>
            <svg viewBox="0 0 320 160" class="pt-login__chart"><defs><linearGradient id="lg" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#0DA7B2" stop-opacity=".55"/><stop offset="1" stop-color="#0DA7B2" stop-opacity="0"/></linearGradient></defs>
                <path d="M0 120 L40 100 L80 108 L120 70 L160 82 L200 50 L240 62 L280 30 L320 40 L320 160 L0 160Z" fill="url(#lg)"/>
                <path d="M0 120 L40 100 L80 108 L120 70 L160 82 L200 50 L240 62 L280 30 L320 40" fill="none" stroke="#fff" stroke-width="3"/>
                @foreach ([20, 60, 100, 140, 180, 220, 260, 300] as $i => $x)<rect x="{{ $x - 8 }}" y="{{ 150 - [24, 36, 30, 52, 44, 66, 58, 80][$i] }}" width="16" height="{{ [24, 36, 30, 52, 44, 66, 58, 80][$i] }}" rx="3" fill="#fff" fill-opacity=".18"/>@endforeach
            </svg>
        </div>
    </aside>
</main>
@endsection

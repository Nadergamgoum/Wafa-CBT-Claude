{{-- V5.2: Support Center. While Support Center Tickets is off this is a preview: every action is a disabled button. --}}
@extends('portal.layout')
@section('title', __('portal.support.title'))
@section('content')
@php
    $features = ['open' => ['ticket', 'client.support.create'], 'mine' => ['list', 'client.support.mine'], 'track' => ['track', 'client.support.mine'],
        'categories' => ['category', null], 'attachments' => ['clip', null], 'messages' => ['chat', null], 'notifications' => ['bell', null]];
    $loc = app()->getLocale() === 'ar' ? 'ar' : 'en';
@endphp
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }}</p>
    <h1>{{ __('portal.support.title') }} @unless($live)<span class="pt-soon">{{ __('portal.soon_badge') }}</span>@endunless</h1>
    <p class="pt-head__intro">{{ __('portal.support.sub') }}</p>
</header>
@include('portal.requests.partials.flash')
@unless ($live)
    @include('portal.partials.soonbar', ['title' => __('portal.support.soon_title'), 'text' => __('portal.support.soon_intro')])
@endunless
<section class="pt-features" aria-label="{{ __('portal.support.title') }}">
    @foreach ($features as $key => [$icon, $route])
        <article @class(['pt-feature', 'pt-feature--lead' => $key === 'open', 'is-soon' => ! $live])>
            <span class="pt-feature__icon">@include('portal.partials.icon', ['name' => $icon, 'size' => 24])</span>
            <h2>{{ __('portal.support.features.'.$key.'.title') }}</h2>
            <p>{{ __('portal.support.features.'.$key.'.desc') }}</p>
            @if ($route)
                <div class="pt-feature__act">
                    @if ($live)
                        <a class="pt-btn {{ $key === 'open' ? 'pt-btn--primary' : 'pt-btn--soft' }}" href="{{ route($route) }}">{{ __('portal.support.features.'.$key.'.button') }}</a>
                    @else
                        <button type="button" class="pt-btn pt-btn--soon" disabled aria-describedby="soon-note">{{ __('portal.support.features.'.$key.'.button') }}</button>
                    @endif
                </div>
            @endif
        </article>
    @endforeach
</section>
@if ($categories)
<section class="pt-card pt-chipcard" aria-labelledby="sup-cats">
    <h2 id="sup-cats">{{ __('portal.support.categories_title') }}</h2>
    <ul class="pt-chiplist">
        @foreach ($categories as $c)<li>{{ $c[$loc] }}</li>@endforeach
    </ul>
</section>
@endif
@if ($live)
<section class="pt-card" aria-labelledby="sup-recent">
    <header class="pt-card__head"><div><h2 id="sup-recent">{{ __('portal.support.recent') }}</h2></div>
        <a class="pt-link" href="{{ route('client.support.mine', ['status' => 'all']) }}">{{ __('portal.support.view_all') }}</a></header>
    @include('portal.support.partials.list', ['tickets' => $recent])
</section>
@endif
@endsection

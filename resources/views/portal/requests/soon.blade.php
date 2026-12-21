{{-- V5.1/V5.2: service requests are not open yet. The cards are a preview only: nothing links to a form. --}}
@extends('portal.layout')
@section('title', __('portal.req.title'))
@section('content')
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }}</p>
    <h1>{{ __('portal.req.title') }} <span class="pt-soon">{{ __('portal.soon_badge') }}</span></h1>
    <p class="pt-head__intro">{{ __('portal.req.sub') }}</p>
</header>
@include('portal.requests.partials.flash')
@include('portal.partials.soonbar', ['title' => __('portal.req.soon.title'), 'text' => __('portal.req.soon.intro')])
@include('portal.requests.partials.cards', ['live' => false])
@endsection

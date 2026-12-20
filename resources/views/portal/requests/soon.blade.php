{{-- V5.1: service requests are not open yet. The cards are shown for information only: nothing links to a form. --}}
@extends('portal.layout')
@section('title', __('portal.req.title'))
@section('content')
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }}</p>
    <h1>{{ __('portal.req.title') }} <span class="pt-soon">{{ __('portal.req.soon.badge') }}</span></h1>
    <p class="pt-head__intro">{{ __('portal.req.sub') }}</p>
</header>
@include('portal.requests.partials.flash')
<div class="pt-soonbar" role="note">
    <span class="pt-soonbar__icon" aria-hidden="true">@include('portal.partials.icon', ['name' => 'info', 'size' => 20])</span>
    <div><strong>{{ __('portal.req.soon.title') }}</strong><p>{{ __('portal.req.soon.intro') }}</p></div>
</div>
<section class="pt-services pt-services--soon" aria-label="{{ __('portal.req.title') }}">
    @foreach ($types as $t)
        @php $def = \App\Portal\Requests\RequestTypes::get($t); @endphp
        <article class="pt-service pt-service--{{ $t }} is-soon" aria-disabled="true">
            <span class="pt-service__icon">@include('portal.partials.icon', ['name' => $def['icon'], 'size' => 26])</span>
            <span class="pt-service__body"><strong>{{ __('portal.req.types.'.$t.'.title') }}</strong><span>{{ __('portal.req.types.'.$t.'.desc') }}</span></span>
            <span class="pt-service__go"><button type="button" class="pt-btn pt-btn--soon" disabled aria-disabled="true">{{ __('portal.req.soon.button') }}</button></span>
        </article>
    @endforeach
</section>
@endsection

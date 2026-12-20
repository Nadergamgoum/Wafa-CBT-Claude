@extends('portal.layout')
@section('title', __('portal.req.title'))
@section('content')
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }}</p>
    <h1>{{ __('portal.req.title') }}</h1>
    <p class="pt-head__intro">{{ __('portal.req.sub') }}</p>
</header>
@include('portal.requests.partials.flash')
<section class="pt-services" aria-label="{{ __('portal.req.new') }}">
    @foreach ($types as $t)
        @php $def = \App\Portal\Requests\RequestTypes::get($t); @endphp
        <a class="pt-service pt-service--{{ $t }}" href="{{ route('client.requests.create', $t) }}">
            <span class="pt-service__icon">@include('portal.partials.icon', ['name' => $def['icon'], 'size' => 26])</span>
            <span class="pt-service__body"><strong>{{ __('portal.req.types.'.$t.'.title') }}</strong><span>{{ __('portal.req.types.'.$t.'.desc') }}</span></span>
            <span class="pt-service__go">{{ __('portal.req.start') }} <span aria-hidden="true">{{ app()->getLocale() === 'ar' ? '←' : '→' }}</span></span>
        </a>
    @endforeach
</section>
<div class="pt-grid">
    <section class="pt-card pt-span-12">
        <header class="pt-card__head"><div><h2>{{ $user->may('requests_all') ? __('portal.req.all_org') : __('portal.req.my') }}</h2></div>
            <a class="pt-link" href="{{ route('client.requests.mine') }}">{{ __('portal.req.view_all') }}</a></header>
        <div class="pt-reqdash__stats pt-reqdash__stats--row">
            <a href="{{ route('client.requests.mine') }}" class="pt-reqstat"><strong>{{ $summary['open'] }}</strong><span>{{ __('portal.req.open_requests') }}</span></a>
            <a href="{{ route('client.requests.mine', ['status' => 'awaiting']) }}" @class(['pt-reqstat', 'is-warn' => $summary['awaiting_you'] > 0])><strong>{{ $summary['awaiting_you'] }}</strong><span>{{ __('portal.req.awaiting_you') }}</span></a>
            <a href="{{ route('client.requests.mine') }}" @class(['pt-reqstat', 'is-urgent' => $summary['urgent'] > 0])><strong>{{ $summary['urgent'] }}</strong><span>{{ __('portal.req.urgent_open') }}</span></a>
            <a href="{{ route('client.requests.mine', ['status' => 'drafts']) }}" class="pt-reqstat"><strong>{{ $summary['drafts'] }}</strong><span>{{ __('portal.req.drafts') }}</span></a>
        </div>
        @if (count($summary['recent']))
            <h3 class="pt-subtitle">{{ __('portal.req.recent') }}</h3>
            @include('portal.requests.partials.table', ['rows' => $summary['recent']])
        @else
            <div class="pt-empty pt-empty--sm"><p>{{ __('portal.req.none') }}</p><p class="pt-muted">{{ __('portal.req.none_sub') }}</p></div>
        @endif
    </section>
</div>
@endsection

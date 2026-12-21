@extends('portal.layout')
@section('title', __('portal.support.mine'))
@section('content')
<header class="pt-head pt-head--row">
    <div><p class="pt-eyebrow"><a class="pt-link" href="{{ route('client.support.index') }}">{{ __('portal.support.title') }}</a></p>
        <h1>{{ $user->may('support_all') ? __('portal.support.all_org') : __('portal.support.mine') }}</h1></div>
    <a class="pt-btn pt-btn--primary" href="{{ route('client.support.create') }}">{{ __('portal.support.new') }}</a>
</header>
@include('portal.requests.partials.flash')
<nav class="pt-tabs" aria-label="{{ __('portal.support.mine') }}">
    @foreach (['open', 'closed', 'all'] as $s)
        <a href="{{ route('client.support.mine', ['status' => $s]) }}" @class(['pt-tab', 'is-active' => $status === $s]) @if($status === $s) aria-current="page" @endif>{{ __('portal.support.tabs.'.$s) }}</a>
    @endforeach
</nav>
<section class="pt-card">
    @include('portal.support.partials.list', ['tickets' => $tickets])
    {{ $tickets->links() }}
</section>
@endsection

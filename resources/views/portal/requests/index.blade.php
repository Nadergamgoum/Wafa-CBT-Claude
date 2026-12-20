@extends('portal.layout')
@section('title', __('portal.nav5.requests'))
@section('content')
<header class="pt-head pt-head--row">
    <div>
        <p class="pt-eyebrow">{{ $client->displayName() }}</p>
        <h1>{{ __('portal.nav5.requests') }}</h1>
        <p class="pt-head__intro">{{ $user->may('requests_all') ? __('portal.req.all_org') : __('portal.req.my') }}</p>
    </div>
    <div class="pt-head__actions"><a class="pt-btn pt-btn--primary" href="{{ route('client.requests.index') }}">@include('portal.partials.icon', ['name' => 'requests_new', 'size' => 18]){{ __('portal.req.new') }}</a></div>
</header>
@include('portal.requests.partials.flash')
<nav class="pt-tabs" aria-label="{{ __('portal.req.title') }}">
    @foreach (__('portal.req.tabs') as $k => $label)
        <a href="{{ route('client.requests.mine', ['status' => $k]) }}" @class(['pt-tab', 'is-active' => $status === $k]) @if($status === $k) aria-current="page" @endif>{{ $label }}
            @if ($k === 'awaiting' && $summary['awaiting_you'])<span class="pt-count">{{ $summary['awaiting_you'] }}</span>@endif
            @if ($k === 'drafts' && $summary['drafts'])<span class="pt-count pt-count--muted">{{ $summary['drafts'] }}</span>@endif</a>
    @endforeach
</nav>
<section class="pt-card">
    @if ($requests->count())
        @include('portal.requests.partials.table', ['rows' => $requests])
        @if ($requests->hasPages())
            <nav class="pt-pager">
                @if ($requests->previousPageUrl())<a class="pt-btn pt-btn--ghost" href="{{ $requests->previousPageUrl() }}">{{ __('portal.prev') }}</a>@endif
                <span>{{ __('portal.page_of', ['p' => $requests->currentPage(), 'n' => $requests->lastPage()]) }}</span>
                @if ($requests->nextPageUrl())<a class="pt-btn pt-btn--ghost" href="{{ $requests->nextPageUrl() }}">{{ __('portal.next') }}</a>@endif
            </nav>
        @endif
    @else
        <div class="pt-empty pt-empty--sm">
            <span class="pt-empty__icon">@include('portal.partials.icon', ['name' => 'requests', 'size' => 30])</span>
            <p>{{ __('portal.req.none') }}</p><p class="pt-muted">{{ __('portal.req.none_sub') }}</p>
            <a class="pt-btn pt-btn--primary" href="{{ route('client.requests.index') }}">{{ __('portal.req.new') }}</a>
        </div>
    @endif
</section>
@endsection

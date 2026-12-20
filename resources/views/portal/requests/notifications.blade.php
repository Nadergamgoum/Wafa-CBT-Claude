@extends('portal.layout')
@section('title', __('portal.req.notifications'))
@section('content')
<header class="pt-head pt-head--row">
    <div><p class="pt-eyebrow">{{ $client->displayName() }}</p><h1>{{ __('portal.req.notifications') }}</h1></div>
    @if ($items->whereNull('read_at')->count())
        <form method="post" action="{{ route('client.notifications.read') }}" class="pt-head__actions">@csrf<button class="pt-btn pt-btn--ghost" type="submit">{{ __('portal.req.mark_read') }}</button></form>
    @endif
</header>
<section class="pt-card">
    @forelse ($items as $n)
        @php $ref = $n->data['reference'] ?? $n->request?->reference; @endphp
        <a @class(['pt-notice', 'is-unread' => ! $n->read_at]) href="{{ $ref ? route('client.requests.show', $ref) : '#' }}">
            <span class="pt-notice__icon">@include('portal.partials.icon', ['name' => 'bell', 'size' => 18])</span>
            <span class="pt-notice__body"><strong>{{ __('portal.req.notice.'.$n->kind, ['reference' => $ref, 'status' => __('portal.req.status.'.($n->data['status'] ?? 'submitted'))]) }}</strong>
                <small>{{ $n->created_at?->timezone(config('portal.timezone'))->translatedFormat('j M Y H:i') }}</small></span>
        </a>
    @empty
        <div class="pt-empty pt-empty--sm"><p>{{ __('portal.req.notifications_none') }}</p></div>
    @endforelse
    @if ($items->hasPages())<nav class="pt-pager">@if ($items->previousPageUrl())<a class="pt-btn pt-btn--ghost" href="{{ $items->previousPageUrl() }}">{{ __('portal.prev') }}</a>@endif
        @if ($items->nextPageUrl())<a class="pt-btn pt-btn--ghost" href="{{ $items->nextPageUrl() }}">{{ __('portal.next') }}</a>@endif</nav>@endif
</section>
@endsection

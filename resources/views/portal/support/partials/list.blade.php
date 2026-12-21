@if (count($tickets))
<div class="pt-reqlist">
    @foreach ($tickets as $t)
        <a class="pt-reqitem" href="{{ route('client.support.show', $t->reference) }}">
            <span class="pt-reqitem__icon" aria-hidden="true">@include('portal.partials.icon', ['name' => 'ticket', 'size' => 20])</span>
            <span class="pt-reqitem__main">
                <span class="pt-reqitem__top"><strong>{{ $t->subject }}</strong></span>
                <small class="pt-muted"><span dir="ltr">{{ $t->reference }}</span> · {{ $t->categoryLabel() }} · {{ $t->client_updated_at?->timezone(config('portal.timezone'))->format('d M Y, H:i') }}</small>
            </span>
            <span @class(['pt-status', 'is-closed' => $t->isClosed(), 'is-warn' => \App\Portal\Support\SupportDesk::statuses()[$t->status]['client_action'] ?? false])>{{ $t->statusLabel() }}</span>
        </a>
    @endforeach
</div>
@else
<div class="pt-empty pt-empty--sm"><p>{{ __('portal.support.none') }}</p><p class="pt-muted">{{ __('portal.support.none_sub') }}</p></div>
@endif

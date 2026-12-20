{{-- Compact service-request summary for the Executive Dashboard (own requests; all of the organisation for Client Administrators). --}}
<section class="pt-card pt-reqdash" aria-labelledby="reqdash-h">
    <header class="pt-card__head"><div><h2 id="reqdash-h">{{ __('portal.dash_req.title') }}</h2><p>{{ __('portal.dash_req.sub') }}</p></div>
        <a class="pt-link" href="{{ route('client.requests.mine') }}">{{ __('portal.req.view_all') }}</a></header>
    <div class="pt-reqdash__body">
        <div class="pt-reqdash__stats">
            <a href="{{ route('client.requests.mine') }}" class="pt-reqstat"><strong>{{ $summary['open'] ?? 0 }}</strong><span>{{ __('portal.dash_req.open') }}</span></a>
            <a href="{{ route('client.requests.mine', ['status' => 'awaiting']) }}" @class(['pt-reqstat', 'is-warn' => ($summary['awaiting_you'] ?? 0) > 0])><strong>{{ $summary['awaiting_you'] ?? 0 }}</strong><span>{{ __('portal.dash_req.awaiting') }}</span></a>
            <a href="{{ route('client.requests.mine') }}" @class(['pt-reqstat', 'is-urgent' => ($summary['urgent'] ?? 0) > 0])><strong>{{ $summary['urgent'] ?? 0 }}</strong><span>{{ __('portal.dash_req.urgent') }}</span></a>
        </div>
        <div class="pt-reqdash__recent">
            <h3>{{ __('portal.dash_req.recent') }}</h3>
            @forelse ($summary['recent'] ?? [] as $r)
                <a class="pt-reqrow" href="{{ route('client.requests.show', $r->reference) }}">
                    <span class="pt-reqrow__ref">{{ $r->reference }}</span>
                    <span class="pt-reqrow__type">{{ $r->typeLabel() }}@if ($r->isUrgent()) <em class="pt-urgent">{{ __('portal.req.urgent_badge') }}</em>@endif</span>
                    @include('portal.requests.partials.status', ['status' => $r->status])
                </a>
            @empty
                <p class="pt-muted">{{ __('portal.dash_req.none') }}</p>
            @endforelse
        </div>
        <div class="pt-reqdash__short">
            <h3>{{ __('portal.dash_req.shortcuts') }}</h3>
            <div class="pt-shortcuts">
                @foreach ($types as $t)
                    <a href="{{ route('client.requests.create', $t) }}" class="pt-shortcut pt-shortcut--{{ $t }}">@include('portal.partials.icon', ['name' => \App\Portal\Requests\RequestTypes::get($t)['icon'], 'size' => 18]){{ __('portal.req.types.'.$t.'.title') }}</a>
                @endforeach
                <a href="{{ route('client.requests.mine') }}" class="pt-shortcut">@include('portal.partials.icon', ['name' => 'requests', 'size' => 18]){{ __('portal.dash_req.my_open') }}</a>
            </div>
        </div>
    </div>
</section>

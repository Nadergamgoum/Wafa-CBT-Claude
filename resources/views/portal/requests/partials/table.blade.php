<div class="pt-reqlist" role="list">
    @foreach ($rows as $r)
        <a class="pt-reqitem" role="listitem" href="{{ $r->isDraft() ? route('client.requests.show', [$r->reference, 'edit' => 1]) : route('client.requests.show', $r->reference) }}">
            <span class="pt-reqitem__icon">@include('portal.partials.icon', ['name' => \App\Portal\Requests\RequestTypes::get($r->type)['icon'], 'size' => 20])</span>
            <span class="pt-reqitem__main">
                <span class="pt-reqitem__top"><strong>{{ $r->typeLabel() }}</strong>@if ($r->isUrgent())<em class="pt-urgent">{{ __('portal.req.urgent_badge') }}</em>@endif</span>
                <span class="pt-reqitem__meta"><span class="pt-mono">{{ $r->reference }}</span>@if ($r->subject_name) · {{ $r->subject_name }}@endif
                    @if ($user->may('requests_all') && $r->submitter && $r->submitted_by !== $user->id) · {{ $r->submitter->name }}@endif</span>
            </span>
            <span class="pt-reqitem__side">@include('portal.requests.partials.status', ['status' => $r->status])
                <small>{{ ($r->client_updated_at ?? $r->updated_at)?->timezone(config('portal.timezone'))->translatedFormat('j M Y') }}</small></span>
        </a>
    @endforeach
</div>

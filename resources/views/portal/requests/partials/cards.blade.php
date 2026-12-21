{{-- V5.2: request cards grouped (membership & urgent / life insurance claims). $live = false shows a disabled preview. --}}
@foreach (\App\Portal\Requests\RequestTypes::grouped($types) as $group => $list)
<section class="pt-svcgroup" aria-labelledby="svcg-{{ $group }}">
    <h2 class="pt-svcgroup__title" id="svcg-{{ $group }}">{{ __('portal.req.groups.'.$group) }}</h2>
    <div @class(['pt-services', 'pt-services--soon' => ! $live])>
    @foreach ($list as $t)
        @php $def = \App\Portal\Requests\RequestTypes::get($t); @endphp
        @if ($live)
        <a class="pt-service pt-service--{{ $t }}" href="{{ route('client.requests.create', $t) }}">
            <span class="pt-service__icon">@include('portal.partials.icon', ['name' => $def['icon'], 'size' => 26])</span>
            <span class="pt-service__body"><strong>{{ __('portal.req.types.'.$t.'.title') }}</strong><span>{{ __('portal.req.types.'.$t.'.desc') }}</span></span>
            <span class="pt-service__go">{{ __('portal.req.start') }} <span aria-hidden="true">{{ app()->getLocale() === 'ar' ? '←' : '→' }}</span></span>
        </a>
        @else
        <article class="pt-service pt-service--{{ $t }} is-soon">
            <span class="pt-service__icon">@include('portal.partials.icon', ['name' => $def['icon'], 'size' => 26])</span>
            <span class="pt-service__body"><strong>{{ __('portal.req.types.'.$t.'.title') }}</strong><span>{{ __('portal.req.types.'.$t.'.desc') }}</span></span>
            <span class="pt-service__go"><button type="button" class="pt-btn pt-btn--soon" disabled aria-describedby="soon-note">{{ __('portal.req.start') }}</button><span class="pt-soon pt-soon--sm">{{ __('portal.soon_badge') }}</span></span>
        </article>
        @endif
    @endforeach
    </div>
</section>
@endforeach

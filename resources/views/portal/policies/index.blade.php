{{-- V5.2: Policies & Benefits. Plan names and annual limits come from the client's plan catalog (confirmed by WAFA).
     Policy content, benefits and documents are shown only when WAFA has published them and switched the content on;
     otherwise each section is a neutral placeholder. Nothing here is invented. --}}
@extends('portal.layout')
@section('title', __('portal.pol.title'))
@section('content')
@php
    $loc = app()->getLocale() === 'ar' ? 'ar' : 'en';
    $cur = $client->currency ?: 'EGP';
    $money = fn ($v) => $cur.' '.number_format((float) $v, 0);
    $date = fn ($d) => $d?->locale($loc)->translatedFormat('j F Y');
    $kinds = [
        'medical' => ['icon' => 'medical', 'tiles' => ['overview' => 'requests', 'insurer' => 'insurer', 'coverage' => 'shield', 'documents' => 'claim_doc', 'dates' => 'calendar', 'benefits' => 'plan']],
        'life' => ['icon' => 'life', 'tiles' => ['overview' => 'requests', 'insurer' => 'insurer', 'risks' => 'shield', 'documents' => 'claim_doc', 'coverage' => 'plan']],
    ];
    $anyPublished = $live && $policies->flatten()->isNotEmpty();
@endphp
<header class="pt-head">
    <p class="pt-eyebrow">{{ $client->displayName() }}</p>
    <h1>{{ __('portal.pol.title') }} @unless($anyPublished)<span class="pt-soon">{{ __('portal.soon_badge') }}</span>@endunless</h1>
    <p class="pt-head__intro">{{ __('portal.pol.sub') }}</p>
</header>
@include('portal.requests.partials.flash')
@unless ($anyPublished)
    @include('portal.partials.soonbar', ['title' => __('portal.pol.soon_title'), 'text' => __('portal.pol.soon_intro')])
@endunless

<section class="pt-polsec" aria-labelledby="pol-plans">
    <header class="pt-polsec__head">
        <span class="pt-polsec__icon">@include('portal.partials.icon', ['name' => 'plan', 'size' => 24])</span>
        <div><h2 id="pol-plans">{{ __('portal.pol.plans_title') }}</h2><p>{{ __('portal.pol.plans_sub') }}</p></div>
    </header>
    @if ($plans)
    <div class="pt-plans">
        @foreach ($plans as $p)
            @php
                $benefits = $live ? ($policies['medical'] ?? collect())->filter(fn ($pol) => $pol->shows('benefits'))
                    ->flatMap(fn ($pol) => $pol->benefits)->filter(fn ($b) => $b->plan === $p['code']) : collect();
            @endphp
            <article class="pt-plan" data-plan="{{ $p['code'] }}">
                <p class="pt-plan__name">{{ __('portal.pol.plan', ['code' => $p['code']]) }}</p>
                <p class="pt-plan__label">{{ __('portal.pol.annual_limit') }}</p>
                <p class="pt-plan__limit" dir="ltr">{{ $p['limit'] !== null ? $money($p['limit']) : __('portal.pol.limit_tbc') }}</p>
                @if ($benefits->isNotEmpty())
                    <ul class="pt-plan__list">@foreach ($benefits as $b)<li @class(['is-excluded' => $b->kind === 'excluded'])>{{ $b->text('title') }}@if ($b->limit_amount)<span dir="ltr">{{ $money($b->limit_amount) }}</span>@endif</li>@endforeach</ul>
                @else
                    <p class="pt-plan__more"><span>{{ __('portal.pol.schedule') }}</span><span class="pt-plan__soon">{{ __('portal.soon_badge') }}</span></p>
                @endif
            </article>
        @endforeach
    </div>
    @else
        <p class="pt-muted">{{ __('portal.pol.no_plans') }}</p>
    @endif
</section>

@foreach ($kinds as $kind => $k)
<section class="pt-polsec" aria-labelledby="pol-{{ $kind }}">
    <header class="pt-polsec__head">
        <span class="pt-polsec__icon pt-polsec__icon--{{ $kind }}">@include('portal.partials.icon', ['name' => $k['icon'], 'size' => 24])</span>
        <div><h2 id="pol-{{ $kind }}">{{ __('portal.pol.'.$kind) }}</h2><p>{{ __('portal.pol.'.$kind.'_sub') }}</p></div>
    </header>
    @php $published = $live ? ($policies[$kind] ?? collect()) : collect(); @endphp
    @forelse ($published as $pol)
        <article class="pt-card pt-policy">
            <header class="pt-policy__head">
                <h3>{{ $loc === 'ar' && $pol->name_ar ? $pol->name_ar : $pol->name_en }}</h3>
                @if ($pol->shows('dates') && ($pol->effective_from || $pol->effective_to))
                    <span class="pt-policy__dates">@include('portal.partials.icon', ['name' => 'calendar', 'size' => 16]){{ __('portal.pol.from_to', ['from' => $date($pol->effective_from) ?? '—', 'to' => $date($pol->effective_to) ?? '—']) }}</span>
                @endif
            </header>
            @if ($pol->shows('insurer') && ($pol->insurer || $pol->policy_number))
                <dl class="pt-policy__facts">
                    @if ($pol->insurer)<div><dt>{{ __('portal.pol.insurer') }}</dt><dd>{{ $pol->insurer }}@if ($pol->insurer_contact)<small>{{ $pol->insurer_contact }}</small>@endif</dd></div>@endif
                    @if ($pol->policy_number)<div><dt>{{ __('portal.pol.policy_number') }}</dt><dd dir="ltr">{{ $pol->policy_number }}</dd></div>@endif
                </dl>
            @endif
            @if ($pol->shows('overview') && $pol->text('overview'))<div class="pt-policy__text"><h4>{{ __('portal.pol.sections.overview.title') }}</h4><p>{!! nl2br(e($pol->text('overview'))) !!}</p></div>@endif
            @if ($pol->shows('coverage') && $pol->text('coverage'))<div class="pt-policy__text"><h4>{{ __('portal.pol.sections.'.($kind === 'life' ? 'risks' : 'coverage').'.title') }}</h4><p>{!! nl2br(e($pol->text('coverage'))) !!}</p></div>@endif
            @if ($pol->shows('benefits'))
                @php $general = $pol->benefits->whereNull('plan'); @endphp
                @if ($general->isNotEmpty())
                    <div class="pt-policy__text"><h4>{{ __('portal.pol.sections.benefits.title') }}</h4>
                        <ul class="pt-plan__list">@foreach ($general as $b)<li @class(['is-excluded' => $b->kind === 'excluded'])>{{ $b->text('title') }}@if ($b->text('details'))<small>{{ $b->text('details') }}</small>@endif @if ($b->limit_amount)<span dir="ltr">{{ $money($b->limit_amount) }}</span>@endif</li>@endforeach</ul></div>
                @endif
            @endif
            @if ($pol->shows('documents') && $pol->documents->isNotEmpty())
                <div class="pt-policy__text"><h4>{{ __('portal.pol.sections.documents.title') }}</h4>
                    @foreach ($pol->documents as $doc)
                        <a class="pt-file" href="{{ route('client.policies.document', $doc->id) }}">@include('portal.partials.icon', ['name' => 'download', 'size' => 16])<span>{{ $doc->title($loc) }}</span><small>{{ strtoupper($doc->extension) }} · {{ $doc->sizeLabel() }}</small></a>
                    @endforeach
                </div>
            @endif
        </article>
    @empty
        <div class="pt-tiles">
            @foreach ($k['tiles'] as $tile => $icon)
                <article class="pt-tile">
                    <span class="pt-tile__icon">@include('portal.partials.icon', ['name' => $icon, 'size' => 20])</span>
                    <div><h3>{{ __('portal.pol.sections.'.$tile.'.title') }}</h3><p>{{ __('portal.pol.sections.'.$tile.'.desc') }}</p></div>
                    @if ($tile === 'documents')
                        <button type="button" class="pt-btn pt-btn--soon pt-btn--sm" disabled @unless($anyPublished) aria-describedby="soon-note" @endunless>{{ __('portal.pol.download') }}</button>
                    @endif
                </article>
            @endforeach
        </div>
    @endforelse
</section>
@endforeach
@endsection

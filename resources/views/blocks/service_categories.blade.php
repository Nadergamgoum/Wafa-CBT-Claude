@php
    $cats = \App\Support\Content::categories();
    $bg = $b['background'] ?? 'white';
    $catIcons = ['insurance' => 'shield-check', 'people' => 'briefcase', 'learning' => 'graduation-cap'];
@endphp
@if ($cats->isNotEmpty())
<section class="section cats {{ $bg === 'dark' ? 'on-dark' : 'bg-'.$bg }}" id="{{ $bid }}" aria-labelledby="{{ $bid }}-title">
    <div class="container">
        @include('partials.shead', ['b' => $b, 'align' => 'split'])
        <div class="rail cats__rail" data-rail>
            <ul class="rail__track cats__track" data-rail-track tabindex="0" aria-label="{{ plain_title(t($b['title'] ?? null)) }}">
                @foreach ($cats as $c)
                    @php $flag = $loop->first && $c->key === 'insurance'; @endphp
                    @php
                        $flag = $loop->first && $c->key === 'insurance';
                        $title = $flag ? (t($b['featured_title'] ?? null) ?: t($c->title)) : t($c->title);
                        $href = $flag && ($b['featured_link'] ?? null) ? link_url($b['featured_link']) : $c->url();
                        $more = $flag ? (t($b['featured_link_label'] ?? null) ?: __('site.explore')) : (t($b['explore_label'] ?? null) ?: __('site.explore'));
                    @endphp
                    {{-- One card design for every category; the flagship is marked by a badge and a teal accent, not a different fill. --}}
                    <li class="cat {{ $flag ? 'cat--flag' : '' }}">
                        <div class="cat__top">
                            <span class="cat__ico">{!! icon($flag ? 'heart-pulse' : ($catIcons[$c->key] ?? 'sparkles')) !!}</span>
                            @if ($flag && ($badge = t($b['featured_badge'] ?? null)))<p class="cat__badge">{!! icon('award') !!}<span>{{ $badge }}</span></p>@endif
                        </div>
                        @if ($flag)<p class="cat__kicker">{{ $c->navLabel() }}</p>@endif
                        <h3 class="h3 cat__title"><a class="cat__link" href="{{ $href }}">{{ $title }}</a></h3>
                        <p class="cat__text">{{ $flag ? (t($b['featured_text'] ?? null) ?: t($c->summary)) : t($c->summary) }}</p>
                        @if ($c->publishedServices->isNotEmpty())
                            <p class="cat__svc">{{ $c->publishedServices->map(fn ($s) => $s->navLabel())->implode(' · ') }}</p>
                        @endif
                        <div class="cat__actions">
                            <span class="cat__more" aria-hidden="true">{{ $more }} {!! icon('arrow-right', 'icon flip-rtl') !!}</span>
                            @if ($flag)<a class="cat__alt" href="{{ $c->url() }}">{{ t($c->title) }}</a>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="hide-desktop">@include('partials.rail-controls')</div>
        </div>
    </div>
</section>
@endif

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
                    <li class="cat {{ $flag ? 'cat--flag on-dark' : '' }}">
                        @if ($flag)
                            @if ($badge = t($b['featured_badge'] ?? null))<p class="cat__badge">{!! icon('award') !!}<span>{{ $badge }}</span></p>@endif
                            <p class="cat__kicker">{{ $c->navLabel() }}</p>
                            <h3 class="h3 cat__title">{!! icon('heart-pulse', 'icon cat__title-ico') !!}<span>{{ t($b['featured_title'] ?? null) ?: t($c->title) }}</span></h3>
                            <p class="cat__text">{{ t($b['featured_text'] ?? null) ?: t($c->summary) }}</p>
                            <div class="cat__actions">
                                @if (($fl = t($b['featured_link_label'] ?? null)) && ($b['featured_link'] ?? null))
                                    <a class="btn btn--light" href="{{ link_url($b['featured_link']) }}">{{ $fl }} {!! icon('arrow-right', 'icon flip-rtl') !!}</a>
                                @endif
                                <a class="cat__more" href="{{ $c->url() }}">{{ t($c->title) }} {!! icon('arrow-right', 'icon flip-rtl') !!}</a>
                            </div>
                        @else
                            <span class="cat__ico">{!! icon($catIcons[$c->key] ?? 'sparkles') !!}</span>
                            <h3 class="h3 cat__title"><a class="cat__link" href="{{ $c->url() }}">{{ t($c->title) }}</a></h3>
                            <p class="cat__text">{{ t($c->summary) }}</p>
                            @if ($c->publishedServices->isNotEmpty())
                                <p class="cat__svc">{{ $c->publishedServices->map(fn ($s) => $s->navLabel())->implode(' · ') }}</p>
                            @endif
                            <span class="cat__more" aria-hidden="true">{{ t($b['explore_label'] ?? null) ?: __('site.explore') }} {!! icon('arrow-right', 'icon flip-rtl') !!}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="hide-desktop">@include('partials.rail-controls')</div>
        </div>
    </div>
</section>
@endif

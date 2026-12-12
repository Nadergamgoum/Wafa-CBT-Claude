@php $img = media_find($b['image'] ?? null); $items = $b['items'] ?? []; @endphp
<section class="section mspot on-dark" id="{{ $bid }}" aria-labelledby="{{ $bid }}-title" data-accent="teal">
    <div class="mspot__glow" aria-hidden="true"></div>
    <div class="container">
        <div class="mspot__head">
            <div>
                @if ($e = t($b['eyebrow'] ?? null))<p class="eyebrow">{{ $e }}</p>@endif
                <h2 class="h1" id="{{ $bid }}-title">{!! rich_title(t($b['title'] ?? null)) !!}</h2>
            </div>
            <div class="mspot__intro">
                @if ($l = t($b['lead'] ?? null))<p class="lead">{{ $l }}</p>@endif
                @if ($body = t($b['body'] ?? null))<p class="muted">{{ $body }}</p>@endif
            </div>
        </div>
        <div class="mspot__grid">
            <figure class="mspot__media hide-mobile">
                <div class="frame frame--4x5">
                    @include('components.media', ['media' => $img, 'fallback' => art($b['art'] ?? 'medical'), 'sizes' => '(min-width: 1024px) 34vw, 0px'])
                </div>
                @if ($ct = t($b['card_title'] ?? null))
                    <figcaption class="mspot__card">
                        <span class="icon-tile">{!! icon('headset') !!}</span>
                        <span><strong>{{ $ct }}</strong>@if($cx = t($b['card_text'] ?? null))<span>{{ $cx }}</span>@endif</span>
                    </figcaption>
                @endif
            </figure>
            <div class="mspot__body">
                <div class="rail mspot__rail" data-rail>
                    <ul class="rail__track mspot__roles" data-rail-track tabindex="0" aria-label="{{ plain_title(t($b['title'] ?? null)) }}">
                        @foreach ($items as $it)
                            <li class="mspot__role">
                                <span class="icon-tile">{!! icon($it['icon'] ?? 'check') !!}</span>
                                <div>
                                    <h3 class="h4">{{ t($it['title'] ?? null) }}</h3>
                                    <p>{{ t($it['text'] ?? null) }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="hide-desktop">@include('partials.rail-controls')</div>
                </div>
                <div class="mspot__cta">
                    @include('partials.cta', ['b' => $b, 'light' => true])
                    @if (($ll = t($b['link_label'] ?? null)) && ($b['link'] ?? null))
                        <a class="link-arrow mspot__link" href="{{ link_url($b['link']) }}">{{ $ll }} {!! icon('arrow-right', 'icon flip-rtl') !!}</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>

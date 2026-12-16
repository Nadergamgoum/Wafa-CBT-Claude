@php
    $img = media_find($b['image'] ?? null);
    $side = $b['image_side'] ?? 'end';
    $bg = $b['background'] ?? 'white';
    $points = lines($b['points'] ?? null);
    // Without a CMS image, a generated illustration is shown only if this page has not shown the same motif yet.
    $fallback = $img ? null : art_unique($b['art'] ?? 'people');
    $hasMedia = $img || $fallback;
@endphp
<section class="section split {{ $bg === 'dark' ? 'on-dark' : 'bg-'.$bg }} split--img-{{ $side }} {{ $hasMedia ? '' : 'split--text' }}" id="{{ $bid }}" aria-labelledby="{{ $bid }}-title">
    <div class="container split__grid">
        <div class="split__copy">
            @include('partials.shead', ['b' => $b])
            @if ($body = t($b['body'] ?? null))<div class="split__body">{!! nl2br(e($body)) !!}</div>@endif
            @if ($points)<ul class="checks split__points">@foreach ($points as $p)<li>{{ $p }}</li>@endforeach</ul>@endif
            @include('partials.cta', ['b' => $b, 'light' => $bg === 'dark'])
        </div>
        @if ($hasMedia || t($b['aside_title'] ?? null))
        <div class="split__media">
            @if ($hasMedia)<div class="frame frame--4x3 frame--m-16x9">@include('components.media', ['media' => $img, 'fallback' => $fallback, 'sizes' => '(min-width:1024px) 36vw, 100vw'])</div>@endif
            @if ($at = t($b['aside_title'] ?? null))
                <div class="split__aside">
                    <strong>{{ $at }}</strong>
                    @if ($ax = t($b['aside_text'] ?? null))<p>{{ $ax }}</p>@endif
                </div>
            @endif
        </div>
        @endif
    </div>
</section>

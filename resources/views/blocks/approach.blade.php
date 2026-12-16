@php
    $img = media_find($b['image'] ?? null) ?? ($ctx?->secondaryImage ?? null); $items = $b['items'] ?? []; $bg = $b['background'] ?? 'white';
    // Without a CMS image, the illustration is shown only if this page has not shown the same motif yet.
    $fallback = $img ? null : art_unique($b['art'] ?? (($ctx?->family ?? 'medical').'-detail'));
    $hasMedia = $img || $fallback;
@endphp
<section class="section appr {{ 'bg-'.$bg }} {{ $hasMedia ? '' : 'appr--text' }}" id="{{ $bid }}" aria-labelledby="{{ $bid }}-title">
    <div class="container appr__grid">
        @if ($hasMedia)
        <div class="appr__media">
            <div class="frame frame--4x3 frame--m-16x9">@include('components.media', ['media' => $img, 'fallback' => $fallback, 'sizes' => '(min-width:1024px) 36vw, 100vw'])</div>
            <div class="appr__badge" aria-hidden="true">{!! icon('stethoscope') !!}</div>
        </div>
        @endif
        <div class="appr__copy">
            @include('partials.shead', ['b' => $b])
            @if ($body = t($b['body'] ?? null))<p class="appr__body">{{ $body }}</p>@endif
            <ol class="appr__steps">
                @foreach ($items as $ii => $it)
                    <li>
                        <span class="appr__tick" aria-hidden="true">{!! icon('check') !!}</span>
                        <div><h3 class="h4">{{ t($it['title'] ?? null) }}</h3><p>{{ t($it['text'] ?? null) }}</p></div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</section>

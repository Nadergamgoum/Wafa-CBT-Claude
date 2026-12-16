@php
    $img = media_find($b['image'] ?? null); $chips = $b['chips'] ?? [];
    // "Who we are" panel: mission, vision and value in compact rows. When filled in it replaces the illustration.
    $about = collect([
        ['icon' => 'target', 'title' => t($b['mission_title'] ?? null), 'text' => t($b['mission'] ?? null)],
        ['icon' => 'eye', 'title' => t($b['vision_title'] ?? null), 'text' => t($b['vision'] ?? null)],
        ['icon' => 'heart-handshake', 'title' => t($b['value_title'] ?? null), 'text' => t($b['value'] ?? null)],
    ])->filter(fn ($r) => $r['text']);
@endphp
<section class="hhero {{ $about->isNotEmpty() ? 'hhero--about' : '' }}" aria-labelledby="{{ $bid }}-title">
    <div class="hhero__bg" aria-hidden="true"></div>
    <div class="container hhero__grid">
        <div class="hhero__copy">
            @if ($e = t($b['eyebrow'] ?? null))<p class="eyebrow">{{ $e }}</p>@endif
            <h1 class="h-hero" id="{{ $bid }}-title">{!! rich_title(t($b['title'] ?? null)) !!}</h1>
            @if ($l = t($b['lead'] ?? null))<p class="lead">{{ $l }}</p>@endif
            @include('partials.cta', ['b' => $b])
            @if ($n = t($b['note'] ?? null))
                @if ($b['note_link'] ?? null)
                    <a class="hhero__note hhero__note--link" href="{{ link_url($b['note_link']) }}">{!! icon('heart-pulse') !!}<span>{{ $n }}</span>{!! icon('arrow-right', 'icon flip-rtl') !!}</a>
                @else
                    <p class="hhero__note">{!! icon('shield-check') !!}<span>{{ $n }}</span></p>
                @endif
            @endif
        </div>
        @if ($about->isNotEmpty())
            <div class="hhero__about">
                <dl class="hhero__mv">
                    @foreach ($about as $r)
                        <div class="hhero__mv-row">
                            <dt><span class="hhero__mv-ico" aria-hidden="true">{!! icon($r['icon']) !!}</span>{{ $r['title'] }}</dt>
                            <dd>{{ $r['text'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @else
            <div class="hhero__visual">
                <div class="hhero__ring" aria-hidden="true"></div>
                <div class="frame hhero__frame">
                    @include('components.media', ['media' => $img, 'fallback' => art($b['art'] ?? 'home-hero'), 'eager' => true, 'sizes' => '(min-width: 1024px) 46vw, 100vw', 'alt' => $img?->altText() ?? ''])
                </div>
                @foreach (array_slice($chips, 0, 3) as $ci => $chip)
                    <div class="hhero__chip hhero__chip--{{ $ci + 1 }}">
                        <span class="icon-tile">{!! icon($chip['icon'] ?? 'shield-check') !!}</span>
                        <span><strong>{{ t($chip['label'] ?? null) }}</strong>@if($tx = t($chip['text'] ?? null))<small>{{ $tx }}</small>@endif</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>

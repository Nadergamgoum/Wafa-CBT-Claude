{{--
    Service areas: an index (sticky on desktop, swipeable chips on mobile) followed by one editorial
    article per area. Each area can be hidden, reordered and linked directly via its anchor.
    On phones the detail part of each area collapses behind "Show more" to keep the page compact.
--}}
@php
    $areas = collect($b['items'] ?? [])->filter(fn ($it) => ($it['enabled'] ?? true) && t($it['title'] ?? null) !== '')->values()
        ->map(function ($it, $i) {
            $it['_id'] = ($it['anchor'] ?? null) ?: 'area-'.($i + 1);
            $it['_photos'] = collect($it['photos'] ?? [])
                ->map(fn ($p) => ['media' => media_find($p['image'] ?? null), 'caption' => $p['caption'] ?? null])
                ->filter(fn ($p) => $p['media'] && $p['media']->isImage())->values();
            return $it;
        });
    $bg = $b['background'] ?? 'white';
@endphp
@if ($areas->isNotEmpty())
<section class="section areas-x {{ 'bg-'.$bg }}" id="{{ $bid }}" aria-labelledby="{{ $bid }}-title" data-areas>
    <div class="container">
        @include('partials.shead', ['b' => $b, 'align' => 'split'])
        <div class="areas-x__grid">
            <nav class="areas-x__index" aria-label="{{ t($b['index_title'] ?? null) ?: plain_title(t($b['title'] ?? null)) }}">
                @if ($it = t($b['index_title'] ?? null))<p class="areas-x__index-title">{{ $it }}</p>@endif
                <ol class="areas-x__chips">
                    @foreach ($areas as $i => $a)
                        <li><a href="#{{ $a['_id'] }}" data-areas-link="{{ $a['_id'] }}"><span class="areas-x__num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span><span>{{ t($a['title'] ?? null) }}</span></a></li>
                    @endforeach
                </ol>
            </nav>
            <div class="areas-x__list">
                @foreach ($areas as $i => $a)
                    @php
                        $img = media_find($a['image'] ?? null);
                        $points = lines($a['points'] ?? null);
                        $hasMore = $points || t($a['value'] ?? null) || t($a['note'] ?? null) || $a['_photos']->isNotEmpty();
                    @endphp
                    <article class="area-x reveal" id="{{ $a['_id'] }}" aria-labelledby="{{ $a['_id'] }}-title" @if($hasMore) data-more @endif>
                        <div class="area-x__media frame">
                            @include('components.media', ['media' => $img, 'fallback' => art($a['art'] ?? 'wellbeing'), 'alt' => $img ? null : '', 'sizes' => '(min-width:1024px) 34vw, 100vw', 'widths' => 960])
                            <span class="area-x__badge" aria-hidden="true">{!! icon($a['icon'] ?? 'sparkles') !!}</span>
                        </div>
                        <div class="area-x__body">
                            <p class="area-x__num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }} / {{ str_pad($areas->count(), 2, '0', STR_PAD_LEFT) }}</p>
                            <h3 class="h3" id="{{ $a['_id'] }}-title">{{ t($a['title'] ?? null) }}</h3>
                            @if ($s = t($a['summary'] ?? null))<p class="area-x__summary">{{ $s }}</p>@endif
                            <div class="area-x__more" data-more-extra>
                                @if ($points)
                                    <p class="area-x__label">{{ t($a['points_title'] ?? null) ?: __('site.what_it_includes') }}</p>
                                    <ul class="checks">@foreach ($points as $p)<li>{{ $p }}</li>@endforeach</ul>
                                @endif
                                @if ($v = t($a['value'] ?? null))
                                    <div class="area-x__value">
                                        <strong>{{ t($a['value_title'] ?? null) ?: __('site.why_it_matters') }}</strong>
                                        <p>{{ $v }}</p>
                                    </div>
                                @endif
                                @if ($n = t($a['note'] ?? null))
                                    <p class="area-x__note">{!! icon('info') !!}<span>{{ $n }}</span></p>
                                @endif
                                @if ($a['_photos']->isNotEmpty())
                                    <div class="area-x__photos">
                                        @include('partials.gallery', ['items' => $a['_photos'], 'gid' => $a['_id'].'-photos', 'layout' => 'carousel'])
                                    </div>
                                @endif
                            </div>
                            @if ($hasMore)
                                <button type="button" class="more-btn" data-more-btn data-more="{{ __('site.show_more') }}" data-less="{{ __('site.show_less') }}" hidden><span>{{ __('site.show_more') }}</span>{!! icon('chevron-down') !!}</button>
                            @endif
                            @if ($cl = t($a['cta_label'] ?? null))
                                @php $href = link_url($a['cta_link'] ?? '/contact#contact-form'); @endphp
                                <div class="btn-row">
                                    <a class="btn btn--ghost" href="{{ $href }}" @if(str_contains($href, 'wa.me')) data-event="whatsapp_click" target="_blank" rel="noopener" @else data-event="consultation_click" @endif>{{ $cl }} {!! icon('arrow-right', 'icon flip-rtl') !!}</a>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </div>
</section>
@endif

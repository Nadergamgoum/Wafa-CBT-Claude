@php
    use App\Support\Contact;
    $categories = \App\Support\Content::categories();
    $company = \App\Models\Menu::items('footer_company');
    $legal = \App\Models\Menu::items('footer_legal');
    $social = Contact::social();
    $address = t(setting('contact.address'));
    $hours = t(setting('contact.hours'));
    $linkFor = fn ($i) => ($i['type'] ?? 'url') === 'route' && \Illuminate\Support\Facades\Route::has($i['target'] ?? '') ? lroute($i['target']) : link_url($i['target'] ?? '');
    // Categories whose header menu item has dropdown links list those links instead of their services.
    $catLinks = collect(\App\Models\Menu::items('header'))->filter(fn ($i) => ($i['type'] ?? null) === 'category' && ! empty($i['children']))
        ->mapWithKeys(fn ($i) => [$i['target'] => collect($i['children'])->filter(fn ($c) => ($c['enabled'] ?? true))->values()]);
@endphp
<footer class="site-footer on-dark">
    <div class="container">
        @if (setting('footer.cta_enabled') && ($ctaTitle = t(setting('footer.cta_title'))))
            <div class="footer__cta">
                <p class="h3">{{ $ctaTitle }}</p>
                <a class="btn btn--light" href="{{ link_url(setting('footer.cta_link') ?: '/contact#contact-form') }}" data-event="consultation_click">{{ t(setting('footer.cta_label')) ?: __('site.talk_to_experts') }} {!! icon('arrow-right', 'icon flip-rtl') !!}</a>
            </div>
        @endif
        <div class="footer__grid">
            <div class="footer__brand">
                @include('partials.brand', ['light' => true])
                <p>{{ t(setting('footer.tagline')) }}</p>
                @if ($social)
                    <ul class="social" aria-label="{{ __('site.follow_us') }}">
                        @foreach ($social as $s)
                            <li><a href="{{ $s['url'] }}" target="_blank" rel="noopener noreferrer me" aria-label="{{ __('site.social_link', ['platform' => $s['label']]) }}">{!! icon('b-'.$s['platform']) !!}</a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div class="footer__cols-mobile">
                @foreach ((setting('footer.show_services') ?? true) ? $categories : [] as $cat)
                    <div>
                        <p class="footer__title">{{ $cat->navLabel() }}</p>
                        <ul class="footer__links">
                            @if ($catLinks->has($cat->key))
                                @foreach ($catLinks[$cat->key] as $l)
                                    <li><a href="{{ $linkFor($l) }}">{{ t($l['label'] ?? null) }}</a></li>
                                @endforeach
                            @else
                                @foreach ($cat->publishedServices as $s)
                                    <li><a href="{{ $s->url() }}">{{ $s->navLabel() }}</a></li>
                                @endforeach
                            @endif
                        </ul>
                    </div>
                @endforeach
                @if ($company)
                    <div>
                        <p class="footer__title">{{ __('site.company') }}</p>
                        <ul class="footer__links">
                            @foreach ($company as $i)
                                @continue(! ($i['enabled'] ?? true))
                                <li><a href="{{ $linkFor($i) }}">{{ t($i['label'] ?? null) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
            @php $waUrl = Contact::whatsappUrl(); @endphp
            @if (Contact::phone() || Contact::email() || $waUrl || $address || $hours)
                <div>
                    <p class="footer__title">{{ __('site.contact') }}</p>
                    <div class="footer__contact">
                        @if ($p = Contact::phone())<a href="{{ Contact::phoneHref() }}" data-event="phone_click" dir="ltr">{!! icon('phone') !!}<span>{{ $p }}</span></a>@endif
                        @if ($waUrl)<a href="{{ $waUrl }}" target="_blank" rel="noopener" data-event="whatsapp_click">{!! icon('b-whatsapp') !!}<span>{{ __('site.whatsapp') }}</span></a>@endif
                        @if ($e = Contact::email())<a href="mailto:{{ $e }}" data-event="email_click">{!! icon('mail') !!}<span>{{ $e }}</span></a>@endif
                        @if ($address)<span>{!! icon('map-pin') !!}<span>{!! nl2br(e($address)) !!}</span></span>@endif
                        @if ($hours)<span>{!! icon('clock') !!}<span>{!! nl2br(e($hours)) !!}</span></span>@endif
                    </div>
                </div>
            @endif
        </div>
        <div class="footer__bottom">
            <p>© {{ date('Y') }} {{ t(setting('general.legal_name')) ?: (t(setting('general.site_name')) ?: 'WAFA') }}. {{ t(setting('footer.copyright')) ?: __('site.rights') }}</p>
            @if ($legal)
                <ul>
                    @foreach ($legal as $i)
                        @continue(! ($i['enabled'] ?? true))
                        <li><a href="{{ $linkFor($i) }}">{{ t($i['label'] ?? null) }}</a></li>
                    @endforeach
                    <li><button type="button" class="footer__cookie" data-consent-open>{{ __('consent.manage') }}</button></li>
                </ul>
            @endif
        </div>
    </div>
</footer>

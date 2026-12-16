<?php

use App\Support\Locales;
use App\Models\Setting;

if (! function_exists('t')) {
    /**
     * Resolve a translatable value ({"en": "...", "ar": "..."}) for the current locale,
     * falling back to English when the requested translation is empty.
     */
    function t(mixed $value, ?string $locale = null): string
    {
        if ($value === null) {
            return '';
        }
        if (! is_array($value)) {
            return (string) $value;
        }
        $locale ??= app()->getLocale();
        $text = $value[$locale] ?? null;
        if ($text === null || $text === '' || $text === []) {
            $text = $value[Locales::DEFAULT] ?? '';
        }

        return is_string($text) ? $text : '';
    }
}

if (! function_exists('tl')) {
    /** Translatable list value (array per locale) with English fallback. */
    function tl(mixed $value, ?string $locale = null): array
    {
        if (! is_array($value)) {
            return [];
        }
        $locale ??= app()->getLocale();
        $list = $value[$locale] ?? null;
        if (empty($list)) {
            $list = $value[Locales::DEFAULT] ?? [];
        }

        return is_array($list) ? array_values(array_filter($list, fn ($v) => $v !== null && $v !== '')) : [];
    }
}

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::read($key, $default);
    }
}

if (! function_exists('lroute')) {
    /** Locale-aware route() helper: lroute('services.show', [...]) returns /ar/... in Arabic. */
    function lroute(string $name, mixed $parameters = [], ?string $locale = null, bool $absolute = true): string
    {
        return Locales::route($name, $parameters, $locale, $absolute);
    }
}

if (! function_exists('is_rtl')) {
    function is_rtl(): bool
    {
        return app()->getLocale() === 'ar';
    }
}

if (! function_exists('rich_title')) {
    /** Escapes a heading and turns *phrase* into a highlighted <em> and new lines into <br>. */
    function rich_title(?string $text): string
    {
        $safe = e((string) $text);
        $safe = preg_replace('/\*(.+?)\*/u', '<em class="hl">$1</em>', $safe);

        return nl2br($safe, false);
    }
}

if (! function_exists('plain_title')) {
    function plain_title(?string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace('*', '', (string) $text)));
    }
}

if (! function_exists('lines')) {
    /** "One item per line" translatable value → array of trimmed lines. */
    function lines(mixed $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', t($value)) ?: []), fn ($l) => $l !== ''));
    }
}

if (! function_exists('link_url')) {
    /** Resolves a CMS link: site paths get the current locale prefix; external, mailto, tel and anchors pass through. */
    function link_url(?string $link, ?string $locale = null): string
    {
        $link = trim((string) $link);
        if ($link === '') {
            return '#';
        }
        if (str_starts_with($link, '#') || preg_match('#^(https?:|mailto:|tel:)#i', $link)) {
            return $link;
        }
        if ($link === '@whatsapp') {
            return \App\Support\Contact::whatsappUrl() ?? lroute('contact');
        }
        if (! str_starts_with($link, '/')) {
            $link = '/'.$link;
        }
        $locale ??= app()->getLocale();
        if ($locale !== \App\Support\Locales::DEFAULT && ! preg_match('#^/'.$locale.'(/|$)#', $link)) {
            $link = '/'.$locale.($link === '/' ? '' : $link);
        }

        return url($link);
    }
}

if (! function_exists('icon')) {
    function icon(?string $name, string $class = 'icon', ?string $label = null): string
    {
        if (! $name) {
            return '';
        }
        $id = str_starts_with($name, 'b-') ? $name : 'i-'.$name;
        $aria = $label ? 'role="img" aria-label="'.e($label).'"' : 'aria-hidden="true" focusable="false"';

        return '<svg class="'.e($class).'" '.$aria.'><use href="'.asset('images/icons.svg').'#'.e($id).'"></use></svg>';
    }
}

if (! function_exists('media_find')) {
    /** Request-memoised media lookup for block image fields. */
    function media_find(mixed $id): ?\App\Models\Media
    {
        static $memo = [];
        if (is_array($id)) {
            $id = reset($id);
        }
        if (! $id || ! is_numeric($id)) {
            return null;
        }

        return $memo[$id] ??= \App\Models\Media::find((int) $id);
    }
}

if (! function_exists('art_motif')) {
    /**
     * Visual motif of a generated illustration. The hero, "-detail" and "-card" variants of a service share
     * one motif (e.g. the medical shield), and a few other illustrations reuse a motif too.
     */
    function art_motif(?string $name): string
    {
        $name = preg_replace('/-(card|detail)$/', '', preg_replace('/[^a-z0-9_-]/', '', (string) $name));

        return [
            'cat-insurance' => 'medical', 'insight-3' => 'medical',
            'cat-people' => 'hr', 'beyond' => 'hr', 'people' => 'hr', 'program-2' => 'hr',
            'cat-learning' => 'training', 'program-1' => 'training',
            'insight-2' => 'business_coaching', 'program-3' => 'business_coaching',
            'program-4' => 'executive_coaching', 'about' => 'home-hero',
        ][$name] ?? $name;
    }
}

if (! function_exists('post_art')) {
    /** Fallback illustration for an insight without a photo: chosen by topic, alternating within a topic so neighbouring cards differ. */
    function post_art(\App\Models\Post $post): string
    {
        $sets = ['medical-insurance' => ['insight-3', 'insight-1'], 'hr-organization' => ['hr-card', 'od-card'], 'learning-leadership' => ['insight-2', 'training-card']];
        $set = $sets[$post->category?->slug] ?? ['insight-1', 'insight-2', 'insight-3'];

        return art($set[$post->id % count($set)]);
    }
}

if (! function_exists('art_seen')) {
    /** Records that an illustration motif is already shown on the current page. */
    function art_seen(?string $name): void
    {
        if ($name) {
            $seen = request()->attributes->get('art_seen', []);
            $seen[art_motif($name)] = true;
            request()->attributes->set('art_seen', $seen);
        }
    }
}

if (! function_exists('art_unique')) {
    /**
     * URL of a fallback illustration for a large section image — or null when the page already shows the
     * same motif (e.g. a service hero followed by a section with the same drawing), so it is not repeated.
     */
    function art_unique(?string $name): ?string
    {
        if (! $name || isset(request()->attributes->get('art_seen', [])[art_motif($name)])) {
            return null;
        }
        art_seen($name);

        return art($name);
    }
}

if (! function_exists('art')) {
    /** URL of a built-in illustration in public/images/art. */
    function art(?string $name, string $default = 'abstract'): string
    {
        $name = preg_replace('/[^a-z0-9_-]/', '', (string) $name) ?: $default;

        // Versioned so browsers refresh their cached copy when the illustrations are regenerated.
        return asset('images/art/'.$name.'.svg').'?v='.\App\Support\Brand::ASSET_VERSION;
    }
}

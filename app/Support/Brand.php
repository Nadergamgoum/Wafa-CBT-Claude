<?php

namespace App\Support;

use App\Models\Media;

class Brand
{
    /** Bumped when the built-in logo/icon files change, so browsers drop year-long cached copies. */
    public const ASSET_VERSION = '2026-12-13';

    protected static array $cache = [];

    public static function media(string $key): ?Media
    {
        if (! array_key_exists($key, static::$cache)) {
            $id = setting('brand.'.$key);
            static::$cache[$key] = $id ? Media::find($id) : null;
        }

        return static::$cache[$key];
    }

    public static function logoUrl(bool $light = false): ?string
    {
        $m = $light ? (static::media('logo_light') ?? static::media('logo')) : static::media('logo');

        // Official WAFA logo files ship with the site and are used until a replacement is uploaded.
        return $m?->url() ?? static::builtin($light ? 'images/brand/wafa-logo-reversed.svg' : 'images/brand/wafa-logo.svg');
    }

    /** Raster logo for places that cannot use SVG (structured data, e-mail clients). */
    public static function logoPngUrl(): string
    {
        return static::media('logo')?->url() ?? static::builtin('images/brand/wafa-logo.png');
    }

    /** Default social sharing image: the CMS setting, otherwise the built-in logo card (1200 × 630). */
    public static function ogImageUrl(): string
    {
        return static::media('og_image')?->url(1200) ?? static::builtin('images/brand/og-default.png');
    }

    public static function faviconUrl(int $size = 32): string
    {
        return static::media('favicon')?->url() ?? static::builtin('images/brand/favicon-'.(in_array($size, [32, 180, 192, 512], true) ? $size : 32).'.png');
    }

    /** CSS custom properties for colours configured in the CMS (validated hex only). */
    public static function cssVariables(): string
    {
        $map = ['primary' => '--brand-primary', 'secondary' => '--brand-secondary', 'accent' => '--brand-accent'];
        $out = [];
        foreach ($map as $key => $var) {
            $value = (string) setting('brand.color_'.$key);
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                $out[] = $var.':'.$value;
            }
        }

        // Optional typography switch: headings in the sans-serif family instead of the editorial serif.
        if (setting('brand.heading_font') === 'sans') {
            $out[] = '--font-display:var(--font-sans)';
        }

        return $out ? ':root{'.implode(';', $out).'}' : '';
    }

    protected static function builtin(string $path): string
    {
        return asset($path).'?v='.static::ASSET_VERSION;
    }
}

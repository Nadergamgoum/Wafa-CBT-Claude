<?php

use App\Models\Page;
use App\Models\Setting;
use App\Support\Content;
use Illuminate\Database\Migrations\Migration;

/**
 * December 2026 UX/UI refinement, applied to databases that already hold content (stage2 / production).
 * Fresh installs get the same result from ContentSeeder.
 *
 *  1. Brand colours: switch to the approved logo palette (navy #075475 / teal #0DA7B2) — only while
 *     the settings still hold the previous default palette, so a custom palette chosen in the CMS is kept.
 *  2. Homepage: new, shorter order (hero → three service categories → medical flagship → why WAFA →
 *     how we work → other services as tabs → insights → FAQ → contact). Runs only while the homepage
 *     still has the original seeded section order. The previous sections are copied into the
 *     "home_backup" setting and also kept on the page, hidden, so nothing is deleted.
 */
return new class extends Migration
{
    protected const OLD_ORDER = ['hero_home', 'medical_spotlight', 'challenges', 'process', 'ecosystem', 'insurance_lines', 'beyond',
        'split_feature', 'programs', 'pillars', 'process', 'insights', 'testimonials', 'faq', 'cta_band'];

    public function up(): void
    {
        $this->brandColours();

        $home = Page::query()->where('key', 'home')->first();
        if (! $home) {
            return; // fresh install: ContentSeeder creates everything
        }

        $old = $home->sections ?? [];
        if (array_map(fn ($s) => $s['type'] ?? null, $old) !== self::OLD_ORDER) {
            return; // the homepage was restructured in the CMS — leave it alone
        }

        Setting::query()->updateOrCreate(['key' => 'home_backup'], ['value' => [
            'saved_at' => now()->toIso8601String(),
            'note' => 'Homepage sections before the December 2026 UX refinement.',
            'sections' => $old,
        ]]);

        require_once database_path('seeders/content/_helpers.php');
        $seed = require database_path('seeders/content/home.php');
        $seedByType = [];
        foreach ($seed['sections'] as $s) {
            if ($s['data']['visible'] ?? true) {
                $seedByType[$s['type']] ??= $s;
            }
        }

        // Existing (possibly CMS-edited) data by position in the original order. The old six-step
        // "How we work" block is replaced by the five-step timeline; it stays in the backup.
        [$hero, $medical, $challenges, $journey, $ecosystem, $lines, $beyond, $split, $programs, $pillars, , $insights, $testimonials, $faq, $cta] = $old;

        $keepImage = function (array $new, array $existing): array {
            if (! empty($existing['data']['image'])) {
                $new['data']['image'] = $existing['data']['image'];
            }

            return $new;
        };
        $restyle = function (array $existing, array $from, array $keys): array {
            foreach ($keys as $k) {
                if (array_key_exists($k, $from['data'])) {
                    $existing['data'][$k] = $from['data'][$k];
                }
            }
            $existing['data']['visible'] = true;

            return $existing;
        };
        $hide = function (array $s): array {
            $s['data']['visible'] = false;

            return $s;
        };

        $sections = [
            $keepImage($seedByType['hero_home'], $hero),
            $seedByType['service_categories'],
            $keepImage($seedByType['medical_spotlight'], $medical),
            $restyle($pillars, $seedByType['pillars'], ['anchor', 'background']),
            $seedByType['process'],
            $seedByType['experience'],
            $restyle($insights, $seedByType['insights'], ['anchor', 'background', 'limit']),
            $testimonials,
            $restyle($faq, $seedByType['faq'], ['anchor', 'background']),
            $cta,
            // Earlier sections — kept, hidden, so they can be re-enabled from the CMS.
            $hide($challenges), $hide($journey), $hide($ecosystem), $hide($lines), $hide($beyond), $hide($split), $hide($programs),
        ];
        $home->sections = $sections;
        $home->save();

        Content::bust();
    }

    public function down(): void
    {
        // Restore the homepage from the backup taken by up(); brand colours are left as they are.
        $backup = Setting::query()->where('key', 'home_backup')->value('value');
        $home = Page::query()->where('key', 'home')->first();
        if ($home && is_array($backup['sections'] ?? null)) {
            $home->sections = $backup['sections'];
            $home->save();
            Content::bust();
        }
    }

    protected function brandColours(): void
    {
        $row = Setting::query()->where('key', 'brand')->first();
        if (! $row) {
            return;
        }
        $brand = $row->value ?? [];
        $legacy = ['color_primary' => '#16191c', 'color_secondary' => '#0e7f75', 'color_accent' => '#19baab'];
        $approved = ['color_primary' => '#075475', 'color_secondary' => '#0a7a84', 'color_accent' => '#0da7b2'];

        $changed = false;
        foreach ($legacy as $key => $value) {
            $current = strtolower(trim((string) ($brand[$key] ?? '')));
            if ($current === '' || $current === $value) {
                $brand[$key] = $approved[$key];
                $changed = true;
            }
        }
        if ($changed) {
            $row->value = $brand;
            $row->save();
        }
    }
};

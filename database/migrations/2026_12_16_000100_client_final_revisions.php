<?php

use App\Models\Engagement;
use App\Models\Media;
use App\Models\Page;
use App\Models\Service;
use App\Models\Setting;
use App\Support\Content;
use App\Support\MediaProcessor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Final client revisions (December 2026), applied to databases that already hold content (stage2 / production).
 * Fresh installs get the same result from ContentSeeder. Every step is idempotent and keeps CMS edits.
 *
 *  1. Photos: imports the client-approved replacement photo and six new Corporate Engagements photos
 *     (originals kept, responsive WebP/AVIF variants generated). The one photo the client asked to remove
 *     (wafa/engagement-3.26.40-PM-7.jpg) is replaced by the approved photo wherever it is used, then
 *     deleted from the media library together with its generated variants. No other photo is removed.
 *  2. Corporate Engagements gallery: the six new photos are appended once each.
 *  3. Employee Wellbeing: the "Wellbeing days" image no longer repeats the engagement cover photo
 *     that the same page already shows on its engagement card (only while it still is that photo).
 *  4. Homepage hero: adds WAFA's mission, vision and value (from the approved About page wording) and makes
 *     "About WAFA" the main hero action; the medical insurance consultation stays as the second action.
 *     The intro and buttons change only while they still hold the previously seeded text.
 *  5. Social profiles: Facebook, Instagram, LinkedIn and YouTube listed first; profiles without a link are
 *     switched to "enabled" so a link added later shows without a second step. Existing links are untouched.
 */
return new class extends Migration
{
    protected const REJECTED = 'wafa/engagement-3.26.40-PM-7.jpg';

    protected const REPLACEMENT = 'eng-r';

    protected const NEW_PHOTOS = ['eng-7', 'eng-8', 'eng-9', 'eng-10', 'eng-11', 'eng-12'];

    public function up(): void
    {
        $home = Page::query()->where('key', 'home')->first();
        if (! $home) {
            return; // fresh install: ContentSeeder creates everything
        }
        require_once database_path('seeders/content/_helpers.php');

        $ids = $this->importPhotos();
        if (isset($ids[self::REPLACEMENT])) {
            $this->replaceRejected($ids[self::REPLACEMENT]);
            $this->extendGallery($ids);
        }
        $this->wellbeingImage();
        $this->hero($home->fresh());
        $this->social();

        Content::bust();
    }

    public function down(): void
    {
        // Content changes are intentionally not reverted (the database backup taken before deployment restores them).
    }

    /** @return array<string, int> media ids by seed key */
    protected function importPhotos(): array
    {
        $assets = (new ReflectionClassConstant(\Database\Seeders\ContentSeeder::class, 'ASSETS'))->getValue();
        $disk = Storage::disk('media');
        $ids = [];
        foreach (array_merge([self::REPLACEMENT], self::NEW_PHOTOS) as $key) {
            [$file, $alt, $focal] = $assets[$key];
            $source = database_path('seeders/assets/'.$file);
            $path = 'wafa/'.basename($file);
            $media = Media::query()->where('path', $path)->first();
            if (! $media && is_file($source)) {
                $disk->put($path, file_get_contents($source));
                $media = MediaProcessor::register($path, basename($file), ['alt' => $alt, 'title' => $alt['en'], 'focal_point' => $focal, 'folder' => 'engagements']);
            }
            if ($media) {
                $ids[$key] = $media->id;
            }
        }

        return $ids;
    }

    protected function replaceRejected(int $replacement): void
    {
        $old = Media::query()->where('path', self::REJECTED)->first();
        if (! $old) {
            return;
        }
        $swap = function ($value) use (&$swap, $old, $replacement) {
            if (! is_array($value)) {
                return $value;
            }
            foreach ($value as $k => $v) {
                if (in_array($k, ['image', 'image_id', 'media', 'photo'], true) && (string) $v === (string) $old->id) {
                    $value[$k] = $replacement;
                } else {
                    $value[$k] = $swap($v);
                }
            }

            return $value;
        };
        $captionFix = fn (array $rows) => array_map(fn ($r) => ($r['image'] ?? null) === $replacement && (($r['caption']['en'] ?? '') === 'A time-based team challenge')
            ? ['image' => $replacement, 'caption' => ['en' => 'Unrolling a long paper strip together', 'ar' => 'فرد شريط ورقي طويل معًا']] + $r : $r, $rows);

        foreach (Page::query()->get() as $page) {
            $sections = $swap($page->sections ?? []);
            foreach ($sections as $i => $s) {
                foreach ($s['data']['items'] ?? [] as $j => $it) {
                    if (isset($it['photos']) && is_array($it['photos'])) {
                        $sections[$i]['data']['items'][$j]['photos'] = $captionFix($it['photos']);
                    }
                }
            }
            $page->sections = $sections;
            if ((string) $page->hero_image_id === (string) $old->id) {
                $page->hero_image_id = $replacement;
            }
            $page->isDirty() && $page->save();
        }
        foreach (Service::query()->get() as $service) {
            $service->sections = $swap($service->sections ?? []);
            $service->hero = $swap($service->hero ?? []);
            $service->isDirty() && $service->save();
        }
        foreach (Engagement::query()->get() as $e) {
            $e->gallery = $captionFix($swap($e->gallery ?? []));
            if ((string) $e->image_id === (string) $old->id) {
                $e->image_id = $replacement;
            }
            $e->isDirty() && $e->save();
        }

        $old->delete(); // removes the original file and every generated variant (Media::deleting)
    }

    protected function extendGallery(array $ids): void
    {
        $e = Engagement::query()->where('slug', 'corporate-team-engagement-participation-activities')->first();
        if (! $e) {
            return;
        }
        $captions = [
            'eng-7' => ['en' => 'The hand-symbol activity', 'ar' => 'نشاط رموز اليد'],
            'eng-8' => ['en' => 'Taking part in the hand-symbol activity', 'ar' => 'المشاركة في نشاط رموز اليد'],
            'eng-9' => ['en' => 'Teamwork across the activity table', 'ar' => 'عمل جماعي حول طاولة النشاط'],
            'eng-10' => ['en' => 'A group activity in progress', 'ar' => 'نشاط جماعي قيد التنفيذ'],
            'eng-11' => ['en' => 'A facilitator-led team activity', 'ar' => 'نشاط جماعي بقيادة ميسّر'],
            'eng-12' => ['en' => 'Collaborating with coloured cards', 'ar' => 'التعاون باستخدام البطاقات الملوّنة'],
        ];
        $gallery = $e->gallery ?? [];
        $present = array_map('strval', array_column($gallery, 'image'));
        foreach (self::NEW_PHOTOS as $key) {
            if (isset($ids[$key]) && ! in_array((string) $ids[$key], $present, true)) {
                $gallery[] = ['image' => $ids[$key], 'caption' => $captions[$key]];
            }
        }
        $e->gallery = $gallery;
        $e->isDirty() && $e->save();
    }

    protected function wellbeingImage(): void
    {
        $page = Page::query()->where('key', 'wellbeing')->first();
        $cover = Media::query()->where('path', 'wafa/engagement-3.26.40-PM-2-1.jpg')->value('id');
        $group = Media::query()->where('path', 'wafa/engagement-3.26.41-PM-6.jpg')->value('id');
        if (! $page || ! $cover || ! $group) {
            return;
        }
        $sections = $page->sections ?? [];
        foreach ($sections as $i => $s) {
            foreach ($s['data']['items'] ?? [] as $j => $it) {
                if (($it['anchor'] ?? null) === 'wellbeing-days' && (string) ($it['image'] ?? '') === (string) $cover) {
                    $sections[$i]['data']['items'][$j]['image'] = $group;
                }
            }
        }
        $page->sections = $sections;
        $page->isDirty() && $page->save();
    }

    protected function hero(Page $home): void
    {
        $seed = collect((require database_path('seeders/content/home.php'))['sections'])->firstWhere('type', 'hero_home')['data'] ?? null;
        $sections = $home->sections ?? [];
        foreach ($sections as $i => $s) {
            if (($s['type'] ?? null) !== 'hero_home' || ! $seed) {
                continue;
            }
            $d = $s['data'] ?? [];
            if (! empty($d['mission'])) {
                return; // already introduced (or edited in the CMS)
            }
            foreach (['mission_title', 'mission', 'vision_title', 'vision', 'value_title', 'value'] as $k) {
                $d[$k] = $seed[$k];
            }
            // Buttons and intro change only while they still hold the previous seeded wording.
            if (($d['lead']['en'] ?? '') === 'Corporate medical insurance is at the core of what we do — supported by insurance brokerage, HR consulting, training and coaching for your people.') {
                $d['lead'] = $seed['lead'];
            }
            if (($d['cta_label']['en'] ?? '') === 'Request a medical insurance consultation' && ($d['cta2_label']['en'] ?? '') === 'Explore our solutions') {
                foreach (['cta_label', 'cta_link', 'cta2_label', 'cta2_link'] as $k) {
                    $d[$k] = $seed[$k];
                }
            }
            if (empty($d['note']['en'] ?? null)) {
                $d['note'] = $seed['note'];
                $d['note_link'] = $seed['note_link'];
            }
            $sections[$i]['data'] = $d;
            $home->sections = $sections;
            $home->save();

            return;
        }
    }

    protected function social(): void
    {
        $row = Setting::query()->where('key', 'social')->first();
        $items = $row?->value['items'] ?? null;
        if (! is_array($items)) {
            return;
        }
        $first = ['facebook', 'instagram', 'linkedin', 'youtube'];
        foreach ($first as $p) {
            if (! collect($items)->contains('platform', $p)) {
                $items[] = ['platform' => $p, 'url' => '', 'enabled' => true];
            }
        }
        usort($items, function ($a, $b) use ($first) {
            $ia = array_search($a['platform'] ?? '', $first, true);
            $ib = array_search($b['platform'] ?? '', $first, true);

            return ($ia === false ? 99 : $ia) <=> ($ib === false ? 99 : $ib);
        });
        $row->value = ['items' => array_values(array_map(fn ($r) => array_merge($r, ['enabled' => blank($r['url'] ?? null) ? true : (bool) ($r['enabled'] ?? false)]), $items))];
        $row->save();
    }
};

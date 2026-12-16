<?php

namespace Tests\Feature;

use App\Models\Engagement;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Support\Content;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Final client revisions (Dec 2026): hero introduction, unified category cards, image repetition, photos, social links. */
class ClientFinalRevisionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
    }

    public function test_hero_introduces_wafa_with_mission_vision_and_about_link(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        preg_match('#<section class="hhero.*?</section>#s', $html, $hero);
        $hero = $hero[0];
        $this->assertStringContainsString('WAFA is a professional consultancy firm', $hero);
        $this->assertStringContainsString('Our mission', $hero);
        $this->assertStringContainsString('Our vision', $hero);
        $this->assertStringContainsString('What you gain', $hero);
        $this->assertStringContainsString('href="'.url('/about').'"', $hero);
        $this->assertStringContainsString('href="'.url('/contact?service=medical#contact-form').'"', $hero); // consultation stays in the hero
        $this->assertStringNotContainsString('home-hero.svg', $hero); // no oversized illustration beside the introduction

        $ar = $this->get('/ar')->getContent();
        $this->assertStringContainsString('رسالتنا', $ar);
        $this->assertStringContainsString('href="'.url('/ar/about').'"', $ar);
    }

    public function test_category_cards_share_one_design_with_a_marked_flagship(): void
    {
        $html = $this->get('/')->getContent();
        preg_match('#<section class="section cats.*?</section>#s', $html, $cats);
        $this->assertStringNotContainsString('on-dark', $cats[0]); // no dark-filled card among white cards
        $this->assertSame(3, substr_count($cats[0], '<li class="cat'));
        $this->assertSame(3, substr_count($cats[0], 'class="cat__ico"'));
        $this->assertStringContainsString('Our flagship service', $cats[0]);
        $this->assertStringContainsString('Corporate Medical Insurance', $cats[0]);
    }

    public function test_service_pages_do_not_repeat_the_hero_illustration(): void
    {
        foreach (['/insurance/medical-insurance', '/insurance/property-insurance', '/insurance', '/people-organization', '/learning-leadership/training', '/about'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            preg_match_all('#/images/art/([a-z0-9_-]+)\.svg#', $html, $m);
            $big = array_values(array_filter($m[1], fn ($a) => ! str_starts_with($a, 'insight') && ! str_starts_with($a, 'program') && ! str_ends_with($a, '-card') && $a !== 'cta'));
            $motifs = array_map('art_motif', $big);
            $this->assertSame(array_values(array_unique($motifs)), $motifs, "Repeated illustration motif on $url: ".implode(', ', $big));
        }
        // Category pages: the service cards carry the illustrations, the hero stays text-only.
        $this->assertStringNotContainsString('cat-insurance.svg', $this->get('/insurance')->getContent());
    }

    public function test_corporate_engagements_gallery_has_the_approved_photos_once_each(): void
    {
        $e = Engagement::query()->first();
        $paths = $e->galleryItems()->map(fn ($g) => $g['media']->path)->all();
        $this->assertCount(12, $paths);
        $this->assertSame($paths, array_values(array_unique($paths)));
        $this->assertSame('wafa/engagement-strip-challenge.webp', $paths[2]); // the approved replacement, in the removed photo's place
        foreach (range(1, 6) as $n) {
            $this->assertContains('wafa/engagement-gallery-0'.$n.'.webp', $paths);
        }
        $this->assertNotContains('wafa/engagement-3.26.40-PM-7.jpg', $paths);

        $html = $this->get($e->url())->assertOk()->getContent();
        $this->assertStringContainsString('gallery--masonry', $html);
        $this->assertSame(12, substr_count($html, 'data-gallery-open='));
        $this->assertStringNotContainsString('engagement-3.26.40-PM-7', $html);
        preg_match('#<section class="phero.*?</section>#s', $html, $hero);
        $this->assertStringNotContainsString('<img', $hero[0]); // the cover is not repeated above the gallery
        $this->get('/ar'.substr($e->url('en'), strlen(url('/'))))->assertOk();
    }

    public function test_social_links_show_only_when_set_and_open_safely(): void
    {
        $html = $this->get('/')->getContent();
        $this->assertStringNotContainsString('class="social"', $html); // nothing configured yet → nothing shown

        $row = Setting::query()->where('key', 'social')->first();
        $items = $row->value['items'];
        $this->assertSame(['facebook', 'instagram', 'linkedin', 'youtube'], array_slice(array_column($items, 'platform'), 0, 4));
        $items[0]['url'] = 'https://www.facebook.com/example-page';
        $items[2]['url'] = 'https://www.linkedin.com/company/example';
        $row->update(['value' => ['items' => $items]]);
        Content::bust();

        foreach (['/' => 'WAFA on Facebook', '/ar' => 'WAFA على Facebook'] as $url => $label) {
            $html = $this->get($url)->getContent();
            $this->assertStringContainsString('href="https://www.facebook.com/example-page" target="_blank" rel="noopener noreferrer me"', $html);
            $this->assertStringContainsString('href="https://www.linkedin.com/company/example"', $html);
            $this->assertStringContainsString($label, $html);
            $this->assertStringNotContainsString('youtube.com', $html);
        }
    }

    public function test_migration_replaces_the_rejected_photo_and_adds_the_new_ones(): void
    {
        $migration = require database_path('migrations/2026_12_16_000100_client_final_revisions.php');

        // Recreate the state of an existing site: the rejected photo in the gallery and on the wellbeing page,
        // the new photos not yet imported, the previous hero and social settings.
        Media::query()->where('folder', 'engagements')->where('path', 'like', '%.webp')->get()->each->delete();
        Storage::disk('media')->put('wafa/engagement-3.26.40-PM-7.jpg', 'x');
        Storage::disk('media')->put('wafa/engagement-3.26.40-PM-7-480.webp', 'x');
        $old = Media::query()->create(['disk' => 'media', 'path' => 'wafa/engagement-3.26.40-PM-7.jpg', 'mime' => 'image/jpeg', 'folder' => 'engagements',
            'variants' => ['webp' => [480 => 'wafa/engagement-3.26.40-PM-7-480.webp']]]);
        $cover = Media::query()->where('path', 'wafa/engagement-3.26.40-PM-2-1.jpg')->value('id');
        $e = Engagement::query()->first();
        $gallery = array_values(array_filter($e->gallery, fn ($g) => Media::query()->whereKey($g['image'])->exists()));
        array_splice($gallery, 2, 0, [['image' => $old->id, 'caption' => ['en' => 'A time-based team challenge', 'ar' => 'تحدٍّ جماعي محدد بوقت']]]);
        $e->update(['gallery' => $gallery]);
        $before = array_column($gallery, 'image');

        $wb = Page::query()->where('key', 'wellbeing')->first();
        $sections = $wb->sections;
        foreach ($sections as $i => $s) {
            foreach ($s['data']['items'] ?? [] as $j => $it) {
                if (($it['anchor'] ?? null) === 'wellbeing-days') {
                    $sections[$i]['data']['items'][$j]['image'] = $cover;
                    $sections[$i]['data']['items'][$j]['photos'][] = ['image' => $old->id, 'caption' => ['en' => 'A time-based team challenge', 'ar' => 'x']];
                }
            }
        }
        $wb->update(['sections' => $sections]);

        $home = Page::query()->where('key', 'home')->first();
        $hs = $home->sections;
        foreach (['mission_title', 'mission', 'vision_title', 'vision', 'value_title', 'value', 'note', 'note_link'] as $k) {
            unset($hs[0]['data'][$k]);
        }
        $hs[0]['data']['lead'] = ['en' => 'Corporate medical insurance is at the core of what we do — supported by insurance brokerage, HR consulting, training and coaching for your people.', 'ar' => 'x'];
        $hs[0]['data']['cta_label'] = ['en' => 'Request a medical insurance consultation', 'ar' => 'x'];
        $hs[0]['data']['cta2_label'] = ['en' => 'Explore our solutions', 'ar' => 'x'];
        $home->update(['sections' => $hs]);
        Setting::query()->where('key', 'social')->update(['value' => json_encode(['items' => [
            ['platform' => 'linkedin', 'url' => 'https://www.linkedin.com/company/kept', 'enabled' => false],
            ['platform' => 'x', 'url' => '', 'enabled' => false],
            ['platform' => 'facebook', 'url' => '', 'enabled' => false],
        ]])]);

        $migration->up();

        $new = Media::query()->where('path', 'wafa/engagement-strip-challenge.webp')->firstOrFail();
        $this->assertNull(Media::query()->find($old->id));
        $this->assertFalse(Storage::disk('media')->exists('wafa/engagement-3.26.40-PM-7.jpg'));
        $this->assertFalse(Storage::disk('media')->exists('wafa/engagement-3.26.40-PM-7-480.webp'));
        $this->assertTrue(Storage::disk('media')->exists('wafa/engagement-strip-challenge.webp')); // original kept

        $after = array_column($e->fresh()->gallery, 'image');
        $this->assertSame($new->id, $after[2]);
        $this->assertSame(array_slice($before, 0, 2), array_slice($after, 0, 2));
        $this->assertCount(count($before) + 6, $after);
        $this->assertSame('Unrolling a long paper strip together', $e->fresh()->gallery[2]['caption']['en']);

        $item = collect($wb->fresh()->sections)->pluck('data.items')->flatten(1)->firstWhere('anchor', 'wellbeing-days');
        $this->assertNotSame($cover, $item['image']);
        $this->assertContains($new->id, array_column($item['photos'], 'image'));
        $this->assertNotContains($old->id, array_column($item['photos'], 'image'));

        $hero = $home->fresh()->sections[0]['data'];
        $this->assertSame('Our mission', $hero['mission_title']['en']);
        $this->assertSame('/about', $hero['cta_link']);
        $this->assertSame('/contact?service=medical#contact-form', $hero['cta2_link']);

        $social = Setting::query()->where('key', 'social')->first()->value['items'];
        $this->assertSame(['facebook', 'instagram', 'linkedin', 'youtube', 'x'], array_column($social, 'platform'));
        $this->assertFalse(collect($social)->firstWhere('platform', 'linkedin')['enabled']); // a profile hidden on purpose stays hidden
        $this->assertSame('https://www.linkedin.com/company/kept', collect($social)->firstWhere('platform', 'linkedin')['url']);
        $this->assertTrue(collect($social)->firstWhere('platform', 'facebook')['enabled']);

        // Idempotent.
        $snapshot = [$e->fresh()->gallery, $wb->fresh()->sections, $home->fresh()->sections, Media::query()->count()];
        $migration->up();
        $this->assertSame($snapshot, [$e->fresh()->gallery, $wb->fresh()->sections, $home->fresh()->sections, Media::query()->count()]);
    }
}

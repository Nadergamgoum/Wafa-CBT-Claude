<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** December 2026 UX/UI refinement: homepage order, medical flagship, approved palette, no client imagery on the homepage. */
class HomepageRefinementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
    }

    public function test_homepage_sections_follow_the_refined_order(): void
    {
        foreach (['/' => 'en', '/ar' => 'ar'] as $url => $locale) {
            $html = $this->get($url)->assertOk()->getContent();
            $positions = [];
            foreach (['class="hhero"', 'id="solutions"', 'id="medical-insurance"', 'id="why-wafa"', 'id="how-we-work"', 'id="services"', 'id="faq"', 'cta--contact'] as $marker) {
                $pos = strpos($html, $marker);
                $this->assertNotFalse($pos, "$marker missing on $url");
                $positions[] = $pos;
            }
            $sorted = $positions;
            sort($sorted);
            $this->assertSame($sorted, $positions, "Homepage sections out of order on $url");
        }
    }

    public function test_corporate_medical_insurance_is_the_flagship(): void
    {
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('Our flagship service', $html);
        $this->assertSame(1, substr_count($html, 'cat cat--flag'));
        foreach (['Program design', 'Insurer comparison &amp; negotiation', 'Claims administration', 'Pre-approvals', 'HR coordination',
            'Analytics &amp; reporting', 'Renewal management', 'Account management'] as $title) {
            $this->assertStringContainsString('<h3 class="h4">'.$title.'</h3>', $html);
        }
        $this->assertStringContainsString('href="'.url('/contact?service=medical#contact-form').'"', $html);
        $this->assertStringContainsString('Request a policy review', $html);
        $this->assertStringContainsString('href="'.url('/insurance/medical-insurance').'"', $html);
        $ar = $this->get('/ar')->getContent();
        $this->assertStringContainsString('خدمتنا الرئيسية', $ar);
        $this->assertStringContainsString('href="'.url('/ar/contact?service=medical#contact-form').'"', $ar);
    }

    public function test_homepage_shows_no_client_names_logos_or_event_photographs(): void
    {
        foreach (['/', '/ar'] as $url) {
            $html = $this->get($url)->getContent();
            foreach (['Al Raya', 'Kazyon', 'Alfar', 'الراية', 'كازيون', 'engagement-3.26', 'wafa/engagement'] as $needle) {
                $this->assertStringNotContainsString($needle, $html, "\"$needle\" found on $url");
            }
            $this->assertStringNotContainsString('class="section logos', $html);
            $this->assertStringNotContainsString('data-gallery', $html);
        }
        // Event galleries on dedicated pages are unchanged.
        $this->get('/employee-wellbeing')->assertOk()->assertSee('data-gallery', false);
    }

    public function test_earlier_sections_stay_in_the_cms_but_hidden(): void
    {
        $sections = Page::query()->where('key', 'home')->first()->sections;
        $hidden = collect($sections)->filter(fn ($s) => ($s['data']['visible'] ?? true) === false)->pluck('type')->all();
        $this->assertSame(['challenges', 'process', 'ecosystem', 'insurance_lines', 'beyond', 'split_feature', 'programs'], $hidden);
        $this->get('/')->assertDontSee('The questions employers', false);
    }

    public function test_approved_palette_is_printed_for_the_site(): void
    {
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('--brand-primary:#075475', $html);
        $this->assertStringContainsString('--brand-accent:#0da7b2', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#075475">', $html);
    }

    public function test_contact_form_preselects_the_service_from_the_link(): void
    {
        $this->get('/contact?service=medical')->assertOk()
            ->assertSee('<option value="Corporate Medical Insurance" selected', false);
        $this->get('/ar/contact?service=medical')->assertOk()
            ->assertSee('<option value="التأمين الطبي للشركات" selected', false);
        $this->get('/contact?service=unknown')->assertOk()->assertDontSee('" selected', false);
    }

    public function test_migration_restructures_the_original_homepage_and_keeps_a_backup(): void
    {
        $migration = require database_path('migrations/2026_12_13_000100_ux_refinement_december.php');
        $home = Page::query()->where('key', 'home')->first();

        // An existing database with the original homepage order and the previous default palette.
        $types = ['hero_home', 'medical_spotlight', 'challenges', 'process', 'ecosystem', 'insurance_lines', 'beyond',
            'split_feature', 'programs', 'pillars', 'process', 'insights', 'testimonials', 'faq', 'cta_band'];
        $old = array_map(fn ($t) => ['type' => $t, 'data' => ['visible' => true, 'title' => ['en' => 'Old '.$t, 'ar' => 'قديم']]], $types);
        $old[0]['data']['image'] = 123; // an image chosen in the CMS is kept
        $old[13]['data']['title'] = ['en' => 'Edited FAQ title', 'ar' => 'عنوان معدّل'];
        $home->update(['sections' => $old]);
        $brand = Setting::query()->where('key', 'brand')->first();
        $brand->update(['value' => ['color_primary' => '#16191C', 'color_secondary' => '#0e7f75', 'color_accent' => '#123456']]);

        $migration->up();

        $sections = $home->fresh()->sections;
        $this->assertSame(['hero_home', 'service_categories', 'medical_spotlight', 'pillars', 'process', 'experience', 'insights', 'testimonials', 'faq', 'cta_band',
            'challenges', 'process', 'ecosystem', 'insurance_lines', 'beyond', 'split_feature', 'programs'], array_column($sections, 'type'));
        $this->assertSame(123, $sections[0]['data']['image']);
        $this->assertSame('Edited FAQ title', $sections[8]['data']['title']['en']);
        $this->assertSame('faq', $sections[8]['data']['anchor']);
        $this->assertFalse($sections[10]['data']['visible']);
        $this->assertSame('Old challenges', $sections[10]['data']['title']['en']);
        $this->assertSame($old, Setting::query()->where('key', 'home_backup')->first()->value['sections']);

        $colours = Setting::query()->where('key', 'brand')->first()->value;
        $this->assertSame('#075475', $colours['color_primary']);
        $this->assertSame('#0a7a84', $colours['color_secondary']);
        $this->assertSame('#123456', $colours['color_accent']); // a custom colour is kept

        // Running again (or on a homepage already changed in the CMS) does nothing.
        $migration->up();
        $this->assertSame($sections, $home->fresh()->sections);

        // down() restores the original homepage.
        $migration->down();
        $this->assertSame($old, $home->fresh()->sections);
    }

    public function test_mobile_pass_keeps_homepage_compact(): void
    {
        $html = $this->get('/')->getContent();
        preg_match('#<section class="section faq.*?</section>#s', $html, $faq);
        $this->assertStringNotContainsString('aria-expanded="true"', $faq[0]); // homepage FAQs start closed
        $this->assertStringContainsString('<article class="ins__featured hide-mobile">', $html);
        $this->assertStringContainsString('<li class="ins__item hide-desktop">', $html); // featured article leads the phone swipe row
        // Other pages still open their first answer.
        $this->assertStringContainsString('aria-expanded="true"', $this->get('/insurance/medical-insurance')->getContent());
    }
}

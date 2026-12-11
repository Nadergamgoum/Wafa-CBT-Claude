<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\ServiceCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** December 2026 client revisions: navigation, Employee Wellbeing, coaching hub, hero eyebrow, staging no-index. */
class ClientRevisionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
    }

    public function test_learning_menu_is_renamed_and_lists_exactly_three_destinations(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Learning, Growth &amp; Wellbeing', $html);
        $this->assertStringNotContainsString('Learning &amp; Leadership', $html);
        preg_match('#<div class="mega" id="mega-learning".*?<div class="mega__list">(.*?)</div>\s*<div class="mega__aside">#s', $html, $m);
        $this->assertSame(3, substr_count($m[1] ?? '', 'class="mega__link"'));
        foreach (['/learning-leadership/training', '/business-executive-coaching', '/employee-wellbeing'] as $path) {
            $this->assertStringContainsString('href="'.url($path).'"', $m[1]);
        }
        $ar = $this->get('/ar')->getContent();
        $this->assertStringContainsString('التعلم والنمو والرفاه الوظيفي', $ar);
        $this->assertStringContainsString('التوجيه للأعمال والقيادات التنفيذية', $ar);
        $this->assertStringContainsString('href="'.url('/ar/employee-wellbeing').'"', $ar);
    }

    public function test_employee_wellbeing_page_has_the_five_approved_service_areas(): void
    {
        $html = $this->get('/employee-wellbeing')->assertOk()->getContent();
        foreach (['Wellbeing Days &amp; Corporate Events', 'Employee Wellness Activities', 'Mental Health Awareness Sessions',
            'Stress Management Workshops', 'Work-Life Balance Programs'] as $title) {
            $this->assertStringContainsString($title, $html);
        }
        foreach (['wellbeing-days', 'wellness-activities', 'mental-health-awareness', 'stress-management', 'work-life-balance'] as $anchor) {
            $this->assertStringContainsString('id="'.$anchor.'"', $html);
        }
        $this->assertStringContainsString('do not provide medical or psychological diagnosis', $html);
        $this->assertStringContainsString('data-gallery', $html); // reused engagement photos
        $this->assertStringContainsString('Learning, Growth &amp; Wellbeing</a>', $html); // breadcrumb parent
        $this->get('/ar/employee-wellbeing')->assertOk()->assertSee('رفاه الموظفين')->assertSee('أيام الرفاه والفعاليات المؤسسية');
        $this->get('/sitemap.xml')->assertSee(url('/employee-wellbeing'))->assertSee(url('/business-executive-coaching'));
    }

    public function test_wellbeing_areas_can_be_hidden_from_the_cms(): void
    {
        $page = Page::query()->where('key', 'wellbeing')->first();
        $sections = $page->sections;
        foreach ($sections as $i => $s) {
            if ($s['type'] === 'service_areas') {
                $sections[$i]['data']['items'][2]['enabled'] = false;
            }
        }
        $page->update(['sections' => $sections]);
        $this->get('/employee-wellbeing')->assertOk()->assertDontSee('Mental Health Awareness Sessions')->assertSee('Stress Management Workshops');
    }

    public function test_coaching_hub_links_both_existing_coaching_pages(): void
    {
        $this->get('/business-executive-coaching')->assertOk()
            ->assertSee(url('/learning-leadership/business-coaching'))
            ->assertSee(url('/learning-leadership/executive-coaching'));
        $this->get('/learning-leadership/business-coaching')->assertOk();
        $this->get('/learning-leadership/executive-coaching')->assertOk();
        $this->get('/coaching')->assertStatus(301)->assertRedirect(url('/business-executive-coaching'));
    }

    public function test_homepage_eyebrow_uses_the_approved_wording(): void
    {
        $this->get('/')->assertSee('Consulting, Brokerage, &amp; Training', false)->assertDontSee('Medical insurance · Employee benefits');
        $this->get('/ar')->assertSee('الاستشارات والوساطة التأمينية والتدريب');
    }

    public function test_staging_hosts_are_never_indexed(): void
    {
        $this->get('http://stage2.wafa-cbt.com/')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('noindex,follow', false);
        $this->get('http://stage2.wafa-cbt.com/robots.txt')->assertSee('Disallow: /');
        $this->get('http://wafa-cbt.com/')->assertHeaderMissing('X-Robots-Tag')->assertSee('content="index,follow', false);
    }

    public function test_data_migration_upgrades_an_existing_database_and_keeps_cms_edits(): void
    {
        // Put the database back into the previous release's state, with one client edit.
        Page::query()->whereIn('key', ['wellbeing', 'coaching'])->delete();
        $home = Page::query()->where('key', 'home')->first();
        $s = $home->sections;
        $s[0]['data']['eyebrow'] = ['en' => 'Medical insurance · Employee benefits · People solutions', 'ar' => 'x'];
        $s[0]['data']['title'] = ['en' => 'Edited on stage2', 'ar' => 'معدل'];
        $home->update(['sections' => $s]);
        $cat = ServiceCategory::query()->where('key', 'learning')->first();
        $cat->update(['title' => ['en' => 'Learning & Leadership', 'ar' => 'التعلّم والقيادة'], 'nav_title' => null,
            'sections' => array_values(array_filter($cat->sections, fn ($x) => ($x['data']['anchor'] ?? null) !== 'learning-destinations'))]);
        $menu = Menu::query()->where('location', 'header')->first();
        $menu->update(['items' => array_map(fn ($i) => ($i['target'] ?? null) === 'learning'
            ? ['type' => 'category', 'target' => 'learning', 'label' => ['en' => 'Learning & Leadership', 'ar' => 'التعلّم والقيادة'], 'enabled' => true] : $i, $menu->items)]);
        Redirect::query()->where('from_path', '/coaching')->update(['to_url' => '/learning-leadership']);

        (require database_path('migrations/2026_12_11_000100_client_revisions_december.php'))->up();

        $this->assertSame('Consulting, Brokerage, & Training', Page::query()->where('key', 'home')->first()->sections[0]['data']['eyebrow']['en']);
        $this->assertSame('Edited on stage2', Page::query()->where('key', 'home')->first()->sections[0]['data']['title']['en']);
        $this->assertSame('Learning, Growth & Wellbeing', ServiceCategory::query()->where('key', 'learning')->first()->title['en']);
        $this->assertDatabaseHas('pages', ['key' => 'wellbeing', 'slug' => 'employee-wellbeing', 'parent_key' => 'learning']);
        $this->assertDatabaseHas('pages', ['key' => 'coaching', 'slug' => 'business-executive-coaching']);
        $this->assertSame('/business-executive-coaching', Redirect::query()->where('from_path', '/coaching')->value('to_url'));
        $item = collect(Menu::query()->where('location', 'header')->first()->items)->firstWhere('target', 'learning');
        $this->assertCount(3, $item['children']);
        $this->get('/employee-wellbeing')->assertOk();
    }

    public function test_legacy_urls_without_a_matching_route_are_still_handled(): void
    {
        $this->get('/wp-login.php')->assertStatus(410);
        $this->get('/wp-admin/post.php')->assertStatus(410);
        $this->get('/portfolio/project/gallery.html')->assertStatus(410);
        $this->get('/nothing-here.php')->assertNotFound();
        $this->get('/admin/login')->assertOk(); // admin is never intercepted
    }

    public function test_seed_content_contains_no_legal_template_text(): void
    {
        $dump = collect(['pages', 'services', 'service_categories', 'posts', 'faqs', 'menus', 'settings', 'training_programs', 'engagements'])
            ->map(fn ($t) => json_encode(\DB::table($t)->get()))->implode(' ');
        foreach (['Legal Support', 'areas of law', 'lawyer', 'law firm', 'Highly Professional Specialists', 'PRODUCTIVITY REDEFINED', 'legal cases'] as $phrase) {
            $this->assertStringNotContainsStringIgnoringCase($phrase, $dump, "found: $phrase");
        }
    }
}

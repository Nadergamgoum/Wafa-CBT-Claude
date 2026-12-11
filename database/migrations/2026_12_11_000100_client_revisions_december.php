<?php

use App\Models\Media;
use App\Models\Menu;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\Content;
use Database\Seeders\ContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * December 2026 client revisions, applied to databases that already hold content (e.g. stage2, whose
 * database is carried over to production). Fresh installs get the same content from ContentSeeder, so
 * the data part only runs when the homepage already exists.
 *
 * Every change is guarded so CMS edits made on stage2 are preserved: values are only replaced while
 * they still equal the original seeded text, and pages/sections are only added when missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pages', 'parent_key')) {
            Schema::table('pages', function (Blueprint $table) {
                $table->string('parent_key', 40)->nullable()->after('template');
            });
        }

        if (! Page::query()->where('key', 'home')->exists()) {
            return; // fresh install: ContentSeeder creates everything
        }

        require_once database_path('seeders/content/_helpers.php');
        $dir = database_path('seeders/content');

        // Media ids of the genuine engagement photos already in the library (reused, never copied).
        foreach (['eng-1' => 'engagement-3.26.40-PM-2-1.jpg', 'eng-2' => 'engagement-3.26.40-PM-3.jpg', 'eng-3' => 'engagement-3.26.40-PM-7.jpg',
            'eng-4' => 'engagement-3.26.40-PM.jpg', 'eng-5' => 'engagement-3.26.41-PM-6.jpg', 'eng-6' => 'engagement-3.26.41-PM-7-2.jpg'] as $key => $file) {
            if ($id = Media::query()->where('path', 'wafa/'.$file)->value('id')) {
                ContentSeeder::$media[$key] = $id;
            }
        }

        $this->homeEyebrow();
        $this->learningCategory(require $dir.'/category-learning.php');
        $this->serviceEyebrows();
        $this->headerMenu(require $dir.'/nav-learning.php');
        foreach (['page-wellbeing.php', 'page-coaching.php'] as $file) {
            $page = require $dir.'/'.$file;
            if (! Page::query()->where('key', $page['key'])->orWhere('slug', $page['slug'])->exists()) {
                Page::query()->create($page + ['is_published' => true]);
            }
        }
        $this->coachingRedirect();

        Content::bust();
    }

    public function down(): void
    {
        // Content changes are intentionally not reverted. The column can be dropped safely.
        if (Schema::hasColumn('pages', 'parent_key')) {
            Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('parent_key'));
        }
    }

    protected function homeEyebrow(): void
    {
        $home = Page::query()->where('key', 'home')->first();
        $sections = $home->sections ?? [];
        foreach ($sections as $i => $s) {
            if (($s['type'] ?? null) === 'hero_home' && ($s['data']['eyebrow']['en'] ?? null) === 'Medical insurance · Employee benefits · People solutions') {
                $sections[$i]['data']['eyebrow'] = tx('Consulting, Brokerage, & Training', 'الاستشارات والوساطة التأمينية والتدريب');
            }
        }
        $home->sections = $sections;
        $home->save();
    }

    protected function learningCategory(array $new): void
    {
        $cat = ServiceCategory::query()->where('key', 'learning')->first();
        if (! $cat) {
            return;
        }
        $oldTitles = ['Learning & Leadership', 'Learning &amp; Leadership'];
        if (in_array($cat->title['en'] ?? null, $oldTitles, true)) {
            $cat->title = $new['title'];
            $cat->summary = $new['summary'];
            $cat->hero = $new['hero'];
            $cat->seo = $new['seo'];
        }
        if (in_array($cat->nav_title['en'] ?? null, $oldTitles, true) || empty($cat->nav_title['en'] ?? null)) {
            $cat->nav_title = $new['nav_title'];
        }
        $sections = $cat->sections ?? [];
        if (! collect($sections)->contains(fn ($s) => ($s['data']['anchor'] ?? null) === 'learning-destinations')) {
            array_unshift($sections, $new['destinations']);
        }
        $cat->sections = $sections;
        $cat->save();
    }

    protected function serviceEyebrows(): void
    {
        foreach (Service::query()->whereIn('family', ['training', 'business_coaching', 'executive_coaching'])->get() as $service) {
            $hero = $service->hero ?? [];
            $en = $hero['eyebrow']['en'] ?? '';
            if (str_starts_with($en, 'Learning & Leadership · ')) {
                $hero['eyebrow'] = [
                    'en' => str_replace('Learning & Leadership · ', 'Learning, Growth & Wellbeing · ', $en),
                    'ar' => str_replace('التعلّم والقيادة · ', 'التعلم والنمو والرفاه الوظيفي · ', $hero['eyebrow']['ar'] ?? ''),
                ];
                $service->hero = $hero;
                $service->save();
            }
        }
    }

    protected function headerMenu(array $item): void
    {
        $menu = Menu::query()->where('location', 'header')->first();
        if (! $menu) {
            return;
        }
        $items = $menu->items ?? [];
        foreach ($items as $i => $it) {
            if (($it['type'] ?? null) === 'category' && ($it['target'] ?? null) === 'learning') {
                if (in_array($it['label']['en'] ?? null, ['Learning & Leadership', null, ''], true)) {
                    $items[$i]['label'] = $item['label'];
                }
                if (empty($it['children'])) {
                    $items[$i]['children'] = $item['children'];
                }
            }
        }
        $menu->items = $items;
        $menu->save();
    }

    protected function coachingRedirect(): void
    {
        foreach (['/wp-admin*', '/wp-login.php', '/xmlrpc.php', '/wp-json*'] as $from) {
            Redirect::query()->firstOrCreate(['from_path' => Redirect::normalize($from)],
                ['to_url' => null, 'status_code' => 410, 'is_active' => true, 'note' => 'WordPress system URL (site no longer runs WordPress)']);
        }
        // The original site's /coaching page now has a real equivalent: the coaching hub.
        Redirect::query()->where('from_path', '/coaching')->where('to_url', '/learning-leadership')
            ->update(['to_url' => '/business-executive-coaching', 'note' => 'Original wafa-cbt.com page (coaching hub)']);
    }
};

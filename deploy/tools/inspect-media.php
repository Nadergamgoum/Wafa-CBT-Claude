<?php
// READ-ONLY inspection of the media library and where each image is used.
// Usage (from wafa-app):  php inspect-media.php            — prints no secrets, changes nothing.
//                         php inspect-media.php --hash f…  — only prints dHash of local files (for comparison).
function dhash(string $file): ?string
{
    $raw = @file_get_contents($file); if ($raw === false) return null;
    $im = @imagecreatefromstring($raw); if (! $im) return null;
    $s = imagecreatetruecolor(9, 8); imagecopyresampled($s, $im, 0, 0, 0, 0, 9, 8, imagesx($im), imagesy($im));
    $bits = '';
    for ($y = 0; $y < 8; $y++) for ($x = 0; $x < 8; $x++) {
        $l = fn ($c) => (($c >> 16) & 255) * .299 + (($c >> 8) & 255) * .587 + ($c & 255) * .114;
        $bits .= $l(imagecolorat($s, $x, $y)) > $l(imagecolorat($s, $x + 1, $y)) ? '1' : '0';
    }
    return str_pad(base_convert($bits, 2, 16), 16, '0', STR_PAD_LEFT);
}
if (($argv[1] ?? '') === '--hash') { foreach (array_slice($argv, 2) as $f) echo dhash($f).'  '.basename($f)."\n"; exit; }

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Storage; use Illuminate\Support\Facades\Schema;

echo "== media (images)\n";
$ids = [];
foreach (DB::table('media')->orderBy('id')->get() as $m) {
    if (! str_starts_with((string) $m->mime, 'image/') || str_contains((string) $m->mime, 'svg')) continue;
    $p = Storage::disk($m->disk)->path($m->path);
    echo implode(' | ', [$m->id, $m->disk.':'.$m->path, $m->width.'x'.$m->height, $m->size, is_file($p) ? dhash($p) : 'MISSING', $m->folder, mb_substr((string) $m->title, 0, 40)])."\n";
    $ids[] = $m->id;
}
echo "\n== references (table#id.column -> media ids)\n";
foreach (['pages', 'services', 'service_categories', 'posts', 'engagements', 'settings', 'training_programs', 'team_members', 'testimonials', 'program_categories', 'menus'] as $t) {
    if (! Schema::hasTable($t)) continue;
    $cols = Schema::getColumnListing($t);
    foreach (DB::table($t)->get() as $r) foreach ($cols as $c) {
        $v = (string) ($r->$c ?? '');
        if ($c === 'image_id' || str_ends_with($c, '_image_id')) { if ($v !== '') echo "$t#".($r->id ?? $r->key ?? '?').".$c -> $v\n"; continue; }
        if (! str_contains($v, 'image') && ! str_contains($v, 'media')) continue;
        preg_match_all('/"(?:image|image_id|media|media_id|photo|logo|og_image|bg_image)"\s*:\s*"?(\d+)"?/', $v, $mm);
        if ($mm[1]) echo "$t#".($r->id ?? $r->key ?? '?').".$c -> ".implode(',', array_unique($mm[1]))."\n";
    }
}
echo "\n== engagements\n";
foreach (DB::table('engagements')->get() as $e) echo $e->id.' '.$e->slug.' published='.$e->is_published.' image='.$e->image_id.' gallery='.implode(',', array_column(json_decode($e->gallery ?? '[]', true) ?: [], 'image'))."\n";
echo "\n== social\n".json_encode(DB::table('settings')->where('key', 'like', 'social%')->get()->map(fn ($r) => [$r->key, $r->value]))."\n";
echo "\n== counts leads=".DB::table('leads')->count().' users='.DB::table('users')->count().' media='.DB::table('media')->count()."\n";
echo "== home sections: ".implode(',', array_map(fn ($s) => $s['type'].(empty($s['data']['visible']) ? '(h)' : ''), json_decode(DB::table('pages')->where('key', 'home')->value('sections') ?? '[]', true) ?: []))."\n";
echo "== migrations last: ".DB::table('migrations')->orderByDesc('id')->value('migration')."\n";

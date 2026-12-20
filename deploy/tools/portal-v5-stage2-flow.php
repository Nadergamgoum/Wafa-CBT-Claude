<?php

/*
 * STAGE2 ONLY: end-to-end Service Request flow on the SYNTHETIC demo client (run from wafa-app/ by the V5 Stage2 launcher).
 * Refuses to run unless APP_URL is Stage2 and PORTAL_DEMO_DATA is on. Mail goes to the log driver for this process only.
 * Prints only aggregates and pass/fail lines (no names or identifiers).
 */

use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\Member;
use App\Models\Portal\PortalNotification;
use App\Models\Portal\ServiceRequest;
use App\Models\Portal\ServiceRequestFile;
use App\Models\User;
use App\Portal\Requests\Documents;
use App\Portal\Requests\RequestService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fail = function (string $m) {
    throw new LogicException($m);
};
if (! str_starts_with((string) config('app.url'), 'https://stage2.wafa-cbt.com') || ! config('portal.demo_data')) {
    echo "FLOW FAILED: not Stage2 demo mode\n";
    exit(1);
}
config(['mail.default' => 'log']);

$client = Client::query()->where('is_demo', true)->where('slug', 'kazyon')->first() ?? $fail('no demo client');
// A temporary synthetic client administrator (Stage2 keeps no client users); removed at the end whatever happens.
$user = ClientUser::query()->withoutGlobalScopes()->forceCreate(['client_id' => $client->id, 'name' => 'Stage2 flow check', 'email' => 'v5-flow-'.bin2hex(random_bytes(4)).'@stage2.invalid',
    'password' => bin2hex(random_bytes(24)), 'role' => 'client_admin', 'is_active' => true]);
try {
    $admin = User::query()->where('role', User::ROLE_SUPER_ADMIN)->where('is_active', true)->first() ?? $fail('no super admin');
    auth('client')->setUser($user);
    $sum = fn () => [Claim::query()->withoutGlobalScopes()->where('published', true)->count(), round((float) Claim::query()->withoutGlobalScopes()->where('published', true)->sum('amount'), 2),
        Member::query()->withoutGlobalScopes()->where('published', true)->count()];
    $before = $sum();
    $member = Member::query()->withoutGlobalScopes()->where('client_id', $client->id)->where('published', true)
        ->whereNotIn('member_no', ServiceRequest::query()->withoutGlobalScopes()->whereNotNull('subject_member_no')->select('subject_member_no'))->first() ?? $fail('no free demo member');
    $pdf = fn (string $n) => UploadedFile::fake()->createWithContent($n, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

    $r = RequestService::save($user, 'member_deletion', ['member' => RequestService::memberToken($member), 'deletion_date' => now()->addDays(10)->toDateString(), 'reason' => 'resignation'],
        [[$pdf('demo-hr-letter.pdf'), 'HR letter']], true);
    echo 'submitted: '.preg_replace('/\d{5,}$/', 'NNNNN', $r->reference)." status=$r->status\n";
    RequestService::assign($r->fresh(), $admin, $admin->id);
    RequestService::reply($r->fresh(), $admin, 'Stage2 synthetic internal note', [], true);
    RequestService::requestDocuments($r->fresh(), $admin, 'Synthetic: please upload the signed letter');
    $r->fresh()->status === 'info_required' || $fail('documents request status');
    RequestService::clientReply($r->fresh(), $user, 'Synthetic reply', [[$pdf('demo-signed.pdf'), 'Signed letter']]);
    $r->fresh()->status === 'under_review' || $fail('client reply did not return to review');
    try {
        RequestService::setStatus($r->fresh(), $admin, 'completed', null, 'insurer_approved');
        $fail('insurer outcome accepted without evidence');
    } catch (RuntimeException) {
    }
    RequestService::setStatus($r->fresh(), $admin, 'sent_to_insurer', 'Synthetic: sent');
    RequestService::uploadResponse($r->fresh(), $admin, [$pdf('demo-insurer.pdf')], 'Insurer response', false);
    RequestService::setStatus($r->fresh(), $admin, 'completed', null, 'insurer_approved', 'Synthetic completion');
    $r = $r->fresh();
    $timeline = RequestService::clientTimeline($r);
    $internalLeak = collect($timeline)->contains(fn ($e) => str_contains(json_encode($e), 'internal note'));
    $files = ServiceRequestFile::query()->where('request_id', $r->id)->get();
    $private = $files->every(fn ($f) => Storage::disk(Documents::DISK)->exists($f->path) && ! str_contains(Storage::disk(Documents::DISK)->path($f->path), 'public_html'));
    echo "status=$r->status outcome=$r->outcome events=".$r->events()->count().' client_timeline='.count($timeline).' files='.$files->count()
        .' notifications='.PortalNotification::query()->where('request_id', $r->id)->count()."\n";
    $internalLeak && $fail('internal note visible in client timeline');
    $private || $fail('files not on the private disk');
    $r->isClosed() || $fail('not closed');
    Member::query()->withoutGlobalScopes()->whereKey($member->id)->where('published', true)->exists() || $fail('member was removed');
    $sum() === $before || $fail('claims or members changed');
    echo "stage2 synthetic flow passed (claims, amounts and members unchanged)\n";
} catch (Throwable $e) {
    echo 'FLOW FAILED: '.$e->getMessage()."\n";
    $code = 1;
} finally {
    auth('client')->logout();
    ClientUser::query()->withoutGlobalScopes()->whereKey($user->id)->delete();
    echo 'temporary flow user removed: '.(ClientUser::query()->withoutGlobalScopes()->whereKey($user->id)->exists() ? 'NO' : 'yes')."\n";
}
exit($code ?? 0);

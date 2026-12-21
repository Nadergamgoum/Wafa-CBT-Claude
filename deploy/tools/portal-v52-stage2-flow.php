<?php

/*
 * STAGE2 ONLY: V5.2 checks on the SYNTHETIC demo client (run from wafa-app/ by the V5.2 Stage2 launcher).
 * Refuses to run unless APP_URL is Stage2 and PORTAL_DEMO_DATA is on. Prints only aggregates and pass/fail lines.
 *  1. The three switches are OFF; service requests and support tickets are refused by the service layer while off.
 *  2. Support Center switched on: a synthetic ticket is opened (with a synthetic PDF), answered, given an internal note,
 *     asked for information, replied to and closed; the client view never contains the internal note; another client's
 *     user cannot see it. Then the switch is put back OFF and the synthetic ticket, files and notifications are removed.
 *  3. Policies: the request types offered, the catalog plans count, and no policy rows on Stage2.
 *  4. Claims, amounts and members identical before and after.
 */

use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\Member;
use App\Models\Portal\SupportFile;
use App\Models\Portal\SupportTicket;
use App\Models\User;
use App\Portal\Catalog;
use App\Portal\Features;
use App\Portal\Requests\Documents;
use App\Portal\Requests\RequestService;
use App\Portal\Requests\RequestTypes;
use App\Portal\Support\SupportService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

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
$client = Client::query()->where('is_demo', true)->where('slug', 'kazyon')->first();
if (! $client) {
    echo "FLOW FAILED: no demo client\n";
    exit(1);
}
$other = Client::query()->where('id', '!=', $client->id)->first();
$admin = User::query()->where('role', User::ROLE_SUPER_ADMIN)->where('is_active', true)->first();
$mk = fn (Client $c, string $role) => ClientUser::query()->withoutGlobalScopes()->forceCreate(['client_id' => $c->id, 'name' => 'Stage2 V5.2 check',
    'email' => 'v52-flow-'.bin2hex(random_bytes(4)).'@stage2.invalid', 'password' => bin2hex(random_bytes(24)), 'role' => $role, 'is_active' => true]);
$user = $mk($client, 'client_admin');
$viewer = $mk($client, 'viewer');
$foreign = $other ? $mk($other, 'client_admin') : null;
$ticket = null;
$refused = function (callable $f, string $what) use ($fail) {
    try {
        $f();
        $fail($what.' was accepted while switched off');
    } catch (HttpException $e) {
        $e->getStatusCode() === 403 || $fail($what.': unexpected status '.$e->getStatusCode());
    }
};
try {
    $sum = fn () => [Claim::query()->withoutGlobalScopes()->where('published', true)->count(), round((float) Claim::query()->withoutGlobalScopes()->where('published', true)->sum('amount'), 4),
        Member::query()->withoutGlobalScopes()->where('published', true)->count()];
    $before = $sum();
    $ticketsBefore = SupportTicket::query()->withoutGlobalScopes()->count();

    $states = Features::states();
    echo 'switches: '.json_encode($states)."\n";
    in_array(true, $states, true) && $fail('a switch is on before the checks');
    auth('client')->setUser($user);
    $refused(fn () => RequestService::save($user, 'member_addition', [], [], false), 'a service request');
    $refused(fn () => SupportService::open($user, ['category' => 'general', 'subject' => 'x', 'description' => 'y']), 'a support ticket');
    echo 'while off: request and ticket refused (403); request cards='.count(RequestTypes::enabled($client)).' life_claim offered='
        .(in_array('life_claim', RequestTypes::enabled($client), true) ? 'yes' : 'no')."\n";

    Features::set('support', true, $admin?->id);
    Features::on('support') || $fail('support switch did not open');
    (Features::on('requests') || Features::on('policies')) && $fail('switches are not independent');
    $pdf = UploadedFile::fake()->createWithContent('synthetic.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    $ticket = SupportService::open($user, ['category' => 'general', 'priority' => 'normal', 'subject' => 'Stage2 synthetic ticket', 'description' => 'Synthetic V5.2 check'], [$pdf]);
    auth('client')->logout();
    SupportService::respond($ticket->fresh(), $admin, 'Synthetic answer');
    SupportService::respond($ticket->fresh(), $admin, 'Synthetic internal note', true);
    SupportService::requestInfo($ticket->fresh(), $admin, 'Synthetic information request');
    $awaiting = $ticket->fresh()->status;
    auth('client')->setUser($user);
    SupportService::reply($user, $ticket->fresh(), 'Synthetic client reply');
    $visible = $ticket->events()->where('visibility', 'client')->pluck('body')->filter()->implode(' | ');
    str_contains($visible, 'internal note') && $fail('internal note visible to the client');
    SupportTicket::query()->visibleTo($viewer)->whereKey($ticket->id)->exists() && $fail('viewer sees a colleague\'s ticket');
    if ($foreign) {
        auth('client')->setUser($foreign);
        SupportTicket::query()->whereKey($ticket->id)->exists() && $fail('another client sees the ticket');
    }
    auth('client')->logout();
    $file = SupportFile::query()->withoutGlobalScopes()->where('ticket_id', $ticket->id)->first() ?? $fail('attachment not stored');
    Storage::disk(Documents::DISK)->exists($file->path) || $fail('attachment missing on the private disk');
    SupportService::close($ticket->fresh(), $admin);
    echo 'support on: synthetic ticket opened, answered, internal note, info requested ('.$awaiting.'), client replied, closed ('.$ticket->fresh()->status
        .'); events='.$ticket->events()->count().' client-visible='.$ticket->events()->where('visibility', 'client')->count().' files=1 private; isolation ok'."\n";
    Features::set('support', false, $admin?->id);
    Features::on('support') && $fail('support switch did not close');

    echo 'policies: catalog plans='.count(Catalog::for($client)->plans()).' policy rows='.DB::table('portal_policies')->count().' benefits='.DB::table('portal_policy_benefits')->count()
        .' documents='.DB::table('portal_policy_documents')->count()."\n";
    $sum() === $before || $fail('claims or members changed');
    echo "stage2 V5.2 checks passed (claims, amounts and members unchanged)\n";
} catch (Throwable $e) {
    echo 'FLOW FAILED: '.$e->getMessage()."\n";
    $code = 1;
} finally {
    auth('client')->logout();
    foreach (array_keys(Features::ALL) as $f) {
        Features::set($f, false, $admin?->id);
    }
    if ($ticket) {
        foreach (SupportFile::query()->withoutGlobalScopes()->where('ticket_id', $ticket->id)->get() as $f) {
            Storage::disk(Documents::DISK)->delete($f->path);
        }
        DB::table('notifications')->where('data', 'like', '%'.$ticket->reference.'%')->delete();
        SupportTicket::query()->withoutGlobalScopes()->whereKey($ticket->id)->delete();
    }
    ClientUser::query()->withoutGlobalScopes()->whereIn('id', array_filter([$user->id, $viewer->id, $foreign?->id]))->delete();
    echo 'cleanup: synthetic ticket removed='.($ticket && SupportTicket::query()->withoutGlobalScopes()->whereKey($ticket->id)->exists() ? 'NO' : 'yes')
        .' temporary users removed='.(ClientUser::query()->withoutGlobalScopes()->whereIn('id', [$user->id, $viewer->id])->exists() ? 'NO' : 'yes')
        .' tickets='.SupportTicket::query()->withoutGlobalScopes()->count().' (before '.($ticketsBefore ?? '?').') switches='.json_encode(Features::states())."\n";
}
exit($code ?? 0);

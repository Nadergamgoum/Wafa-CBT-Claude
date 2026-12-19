<?php

namespace App\Console\Commands;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Portal\Import\Importer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Read-only release check for the client portal. Prints counts and settings only (no personal data).
 * Exit code 1 when a real-data environment contains anything synthetic, or a safety setting is wrong.
 */
class PortalStatus extends Command
{
    protected $signature = 'portal:status';

    protected $description = 'Read-only verification of the client portal (no personal data printed)';

    public function handle(): int
    {
        $fail = [];
        $demoAllowed = (bool) config('portal.demo_data');
        $this->line('portal.enabled='.(int) config('portal.enabled').' portal.demo_data='.(int) $demoAllowed.' app.env='.app()->environment());
        foreach (['portal_clients', 'portal_client_users', 'portal_periods', 'portal_import_batches', 'portal_claims', 'portal_members', 'portal_audit_logs'] as $t) {
            Schema::hasTable($t) || $fail[] = "missing table $t";
        }
        Schema::hasColumn('portal_import_batches', 'data_through') || $fail[] = 'missing column data_through';
        if ($fail) {
            $this->error(implode('; ', $fail));

            return self::FAILURE;
        }

        foreach (Client::query()->orderBy('id')->get() as $c) {
            $this->line(sprintf('client #%d %s: demo=%d active=%d identity=%d k=%d users=%d policies=%d batches=%d published_claims=%d published_members=%d',
                $c->id, $c->slug, $c->is_demo, $c->is_active, $c->member_level_access, $c->small_group_threshold,
                ClientUser::query()->where('client_id', $c->id)->count(), $c->periods()->count(), ImportBatch::query()->where('client_id', $c->id)->count(),
                Claim::query()->where('client_id', $c->id)->where('published', true)->count(), Member::query()->where('client_id', $c->id)->where('published', true)->count()));
        }
        $demo = ['demo_clients' => Client::query()->where('is_demo', true)->count(), 'demo_batches' => ImportBatch::query()->where('is_demo', true)->count(),
            'generated_batches' => ImportBatch::query()->where('file_format', 'generated')->count(),
            'test_users' => ClientUser::query()->where(fn ($q) => $q->where('email', 'like', '%.invalid')->orWhere('email', 'like', '%.test'))->count()];
        $this->line('synthetic markers: '.json_encode($demo));
        if (! $demoAllowed && array_sum($demo) > 0) {
            $fail[] = 'synthetic/demo records present in a real-data environment';
        }

        $private = Storage::disk(Importer::DISK)->path(Importer::DIR);
        $public = realpath(public_path()) ?: public_path();
        $this->line('import storage: '.(str_starts_with($private, $public) ? 'INSIDE public dir' : 'outside public dir'));
        str_starts_with($private, $public) && $fail[] = 'import storage is public';

        $names = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'client'))->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri());
        $this->line('client routes: '.$names->count());
        $exports = $names->filter(fn ($n) => str_contains($n, 'export'))->values()->all();
        $this->line('export routes: '.json_encode($exports));
        if ($exports !== ['POST client/active-members/export']) {
            $fail[] = 'unexpected export routes';
        }
        $this->line('guard client provider: '.config('auth.guards.client.provider').'; session.secure='.var_export(config('session.secure'), true).' http_only='.var_export(config('session.http_only'), true));
        $this->line('php upload_max_filesize='.ini_get('upload_max_filesize').' post_max_size='.ini_get('post_max_size').' memory_limit='.ini_get('memory_limit'));
        $this->line('audit log rows: '.AuditLog::query()->count());

        if ($fail) {
            $this->error('FAIL: '.implode('; ', $fail));

            return self::FAILURE;
        }
        $this->info('OK');

        return self::SUCCESS;
    }
}

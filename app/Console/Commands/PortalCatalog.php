<?php

namespace App\Console\Commands;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Client;
use App\Models\Portal\Period;
use App\Portal\Catalog;
use Illuminate\Console\Command;

/**
 * Applies a catalog preset (canonical plans + annual limits, regions, Offline service groups) to a client, records the
 * observed raw values in the mapping table (auto-approving only unambiguous ones) and rebuilds the DERIVED plan/region
 * columns. Never changes an amount or a source value. Prints aggregates only.
 */
class PortalCatalog extends Command
{
    protected $signature = 'portal:catalog {client : Client id or slug} {--preset= : Preset key from config/portal.php}
        {--force : Replace an existing catalog with the preset} {--exception-pool= : Exception pool (EGP) for the latest policy, when not set}
        {--alias=* : Owner-confirmed alias, "region:HQ=HO" (kind:canonical=alias); re-checks values awaiting review}
        {--map=* : Owner-confirmed value mapping, "plan:B=<raw value>" (kind:canonical=raw); the raw value is kept as written}
        {--dry-run : Only show the current summary}';

    protected $description = 'Configure and apply a client catalog (plan / region / service mappings; derived columns only)';

    public function handle(): int
    {
        $arg = $this->argument('client');
        $client = Client::query()->when(is_numeric($arg), fn ($q) => $q->whereKey($arg), fn ($q) => $q->where('slug', $arg))->first();
        if (! $client) {
            $this->error('Client not found.');

            return self::FAILURE;
        }
        $catalog = Catalog::for($client);
        if ($this->option('dry-run')) {
            $this->line(json_encode($catalog->summary(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        if ($preset = $this->option('preset')) {
            $applied = $catalog->applyPreset($preset, (bool) $this->option('force'));
            $this->line($applied ? "Preset \"$preset\" applied." : 'Catalog already configured (or unknown preset): kept.');
            if ($applied) {
                AuditLog::record('catalog.preset', $client->id, ['preset' => $preset]);
            }
        }
        foreach ((array) $this->option('alias') as $spec) {
            if (preg_match('/^(region|service):([^=]+)=(.+)$/u', (string) $spec, $m) !== 1) {
                $this->error("Invalid alias \"$spec\" (expected kind:canonical=alias).");

                return self::FAILURE;
            }
            if (! $catalog->addAlias($m[1], trim($m[2]), trim($m[3]))) {
                $this->error("Unknown {$m[1]} \"{$m[2]}\".");

                return self::FAILURE;
            }
            AuditLog::record('catalog.alias_added', $client->id, ['kind' => $m[1], 'canonical' => trim($m[2]), 'alias' => trim($m[3]), 'by' => 'owner-confirmed']);
            $this->line("Alias added to {$m[1]} \"".trim($m[2]).'".');
        }
        foreach ((array) $this->option('map') as $spec) {
            if (preg_match('/^(plan|region|service):([^=]+)=(.+)$/su', (string) $spec, $m) !== 1) {
                $this->error("Invalid mapping \"$spec\" (expected kind:canonical=raw value).");

                return self::FAILURE;
            }
            [$kind, $canonical, $raw] = [$m[1], trim($m[2]), $m[3]];
            if (! $catalog->approve($kind, $canonical, $raw)) {
                $this->error("Unknown {$kind} \"{$canonical}\" or raw value not observed.");

                return self::FAILURE;
            }
            AuditLog::record('catalog.mapping_approved', $client->id, ['kind' => $kind, 'canonical' => $canonical, 'source' => Catalog::key($raw), 'by' => 'owner-confirmed']);
            $this->line("Mapping approved: {$kind} \"".Catalog::key($raw)."\" -> {$canonical}.");
        }
        if (($pool = $this->option('exception-pool')) !== null) {
            $policy = Period::query()->forClient($client->id)->orderByDesc('starts_on')->first();
            if ($policy && $policy->exception_pool === null) {
                $policy->forceFill(['exception_pool' => round((float) $pool, 2)])->save();
                AuditLog::record('exception_pool.set', $client->id, ['period' => $policy->id, 'amount' => round((float) $pool, 2)]);
                $this->line('Exception pool set on the latest policy.');
            }
        }
        $summary = Catalog::refresh($client->id, 'command');
        $this->line(json_encode($summary ?? ['configured' => false], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}

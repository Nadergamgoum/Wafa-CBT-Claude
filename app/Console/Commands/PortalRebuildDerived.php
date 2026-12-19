<?php

namespace App\Console\Commands;

use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\Period;
use App\Portal\FamilyLinker;
use App\Portal\InsuranceMonths;
use Illuminate\Console\Command;

/**
 * Fills DERIVED portal fields on existing rows after the V2 upgrade: each claim's insurance month (from its own claim
 * date and its policy's dates) and family keys (per the client's family-linkage setting). Idempotent; never changes
 * amounts, dates, publication state or any source value. Use --dry-run to only count.
 */
class PortalRebuildDerived extends Command
{
    protected $signature = 'portal:rebuild-derived {--client= : Client id or slug} {--dry-run}';

    protected $description = 'Backfill insurance-month and family-link fields of portal claims (derived data only)';

    public function handle(): int
    {
        $clients = Client::query()->when($this->option('client'), fn ($q, $c) => is_numeric($c) ? $q->whereKey($c) : $q->where('slug', $c))->get();
        foreach ($clients as $client) {
            $filled = 0;
            $outside = 0;
            foreach (Period::query()->forClient($client->id)->get() as $policy) {
                $months = $policy->months();
                $q = Claim::query()->forClient($client->id)->where('period_id', $policy->id)->whereNull('month_index');
                if (! $months) {
                    continue;
                }
                foreach ($q->toBase()->selectRaw('claim_date, COUNT(*) as n')->groupBy('claim_date')->get() as $r) {
                    $mi = InsuranceMonths::indexFor($months, substr((string) $r->claim_date, 0, 10));
                    if ($mi === null) {
                        $outside += (int) $r->n;

                        continue;
                    }
                    if (! $this->option('dry-run')) {
                        Claim::query()->forClient($client->id)->where('period_id', $policy->id)->whereNull('month_index')
                            ->whereDate('claim_date', substr((string) $r->claim_date, 0, 10))->update(['month_index' => $mi]);
                    }
                    $filled += (int) $r->n;
                }
            }
            $family = $this->option('dry-run') ? ['mode' => $client->family_link] : FamilyLinker::rebuild($client->id);
            $this->line(sprintf('%s: month_index %s %d line(s); %d line(s) dated outside their policy left unassigned; family linkage: %s',
                $client->slug, $this->option('dry-run') ? 'would fill' : 'filled', $filled, $outside, $family['mode'] ?? 'none'));
        }

        return self::SUCCESS;
    }
}

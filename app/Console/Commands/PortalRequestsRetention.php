<?php

namespace App\Console\Commands;

use App\Portal\Requests\Documents;
use Illuminate\Console\Command;

/** Removes service-request files of requests closed longer than the retention period (dry run unless --apply). Records are kept. */
class PortalRequestsRetention extends Command
{
    protected $signature = 'portal:requests-retention {--days= : Override config portal.requests.retention_days} {--apply : Delete the files (default: dry run)}';

    protected $description = 'Apply the configured retention period to service-request files of closed requests';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('portal.requests.retention_days', 2555));
        if ($days < 30) {
            $this->error('Refusing a retention period shorter than 30 days.');

            return self::FAILURE;
        }
        $r = Documents::purgeExpired($days, ! $this->option('apply'));
        $this->info(($this->option('apply') ? 'Removed' : 'Would remove').' '.$r['files'].' file(s) of requests closed more than '.$days.' days ago.');

        return self::SUCCESS;
    }
}

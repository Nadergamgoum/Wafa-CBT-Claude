<?php

namespace App\Console\Commands;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Client;
use Illuminate\Console\Command;

/** Creates (or confirms) an empty, real-data client account. Never adds users, policies or data. */
class PortalProvisionClient extends Command
{
    protected $signature = 'portal:provision-client {slug} {name} {--ar= : Arabic name}';

    protected $description = 'Create an empty real-data client-portal account (idempotent; no users or data are added)';

    public function handle(): int
    {
        $existing = Client::query()->where('slug', $this->argument('slug'))->first();
        if ($existing) {
            $this->line("exists: #{$existing->id} {$existing->name} (is_demo=".(int) $existing->is_demo.', member_level_access='.(int) $existing->member_level_access.')');

            return $existing->is_demo && ! config('portal.demo_data') ? self::FAILURE : self::SUCCESS;
        }
        $c = Client::query()->create([
            'slug' => $this->argument('slug'), 'name' => $this->argument('name'), 'name_ar' => $this->option('ar'),
            'currency' => 'EGP', 'is_active' => true, 'is_demo' => false,
            // Identifiable employee-level detail stays OFF until the client's authorisation and privacy basis are confirmed.
            'member_level_access' => false, 'small_group_threshold' => 5,
        ]);
        AuditLog::record('client.provisioned', $c->id, ['slug' => $c->slug]);
        $this->line("created: #{$c->id} {$c->name} (real data mode, no users, member_level_access=0)");

        return self::SUCCESS;
    }
}

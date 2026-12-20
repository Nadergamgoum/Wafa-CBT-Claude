<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PortalAdminOnly;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Portal\Catalog;
use App\Portal\PrincipalResolver;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Active Members snapshots over time (current + every superseded list, kept with its provenance), a reference search
 * across them, and the data-linkage coverage report (principal names, region linkage, unmapped plans). Historical
 * rows are references only: they never count as active members anywhere in the client portal.
 */
class MemberHistory extends Page
{
    use PortalAdminOnly;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static string|UnitEnum|null $navigationGroup = 'Client portal';

    protected static ?string $navigationLabel = 'Member history & linkage';

    protected static ?string $title = 'Member history & data linkage';

    protected static ?string $slug = 'member-history';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.portal.member-history';

    public ?int $clientId = null;

    public string $q = '';

    public bool $showCoverage = false;

    public function mount(): void
    {
        $this->clientId = Client::query()->orderBy('name')->value('id');
    }

    public function clients(): array
    {
        return Client::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function snapshots(): array
    {
        if (! $this->clientId) {
            return [];
        }

        return ImportBatch::query()->forClient($this->clientId)->where('type', 'members')->whereIn('status', ['published', 'superseded'])
            ->orderByDesc('published_at')->get()->map(fn (ImportBatch $b) => [
                'id' => $b->id, 'status' => $b->status, 'file' => $b->original_name, 'as_of' => $b->as_of?->format('d M Y'),
                'published_at' => $b->published_at?->format('d M Y H:i'), 'rows' => Member::query()->where('batch_id', $b->id)->count(),
            ])->all();
    }

    /** Reference search (exact identifiers or name substring) across all retained snapshots. */
    public function results(): array
    {
        $q = trim($this->q);
        if (! $this->clientId || mb_strlen($q) < 3) {
            return [];
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($q, 0, 80)).'%';
        $batches = ImportBatch::query()->forClient($this->clientId)->where('type', 'members')->whereIn('status', ['published', 'superseded'])->get()->keyBy('id');
        $rows = Member::query()->forClient($this->clientId)->whereIn('batch_id', $batches->keys())
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('member_no', 'like', $like)->orWhere('staff_no', 'like', $like))
            ->orderBy('name')->limit(50)->get();
        AuditLog::record('admin.member_history_search', $this->clientId, ['admin' => auth()->id(), 'results' => $rows->count()]);

        return $rows->map(fn (Member $m) => [
            'name' => $m->name, 'member_no' => $m->member_no, 'staff_no' => Catalog::cleanId($m->staff_no), 'relation' => $m->relation,
            'plan' => $m->plan, 'region' => $m->region ?? $m->branch, 'current' => (bool) $m->published,
            'snapshot' => ($batches[$m->batch_id]?->as_of?->format('d M Y') ?? '—').' · #'.$m->batch_id,
        ])->all();
    }

    public function loadCoverage(): void
    {
        $this->showCoverage = true;
    }

    public function coverage(): ?array
    {
        if (! $this->showCoverage || ! $this->clientId) {
            return null;
        }
        $claims = Claim::query()->forClient($this->clientId)->published();
        $regionSources = (clone $claims)->toBase()->selectRaw("COALESCE(region_source, 'none') as src, COUNT(*) as n, SUM(amount) as total")->groupBy('src')->get();
        $plans = Member::query()->forClient($this->clientId)->published()->whereNull('plan_code')->toBase()
            ->selectRaw('plan, COUNT(*) as n')->groupBy('plan')->orderByDesc('n')->limit(20)->get();

        return [
            'principal' => (new PrincipalResolver($this->clientId))->coverage(),
            'regions' => $regionSources->map(fn ($r) => ['source' => $r->src, 'lines' => (int) $r->n, 'total' => round((float) $r->total, 2)])->all(),
            'plans' => $plans->map(fn ($r) => ['plan' => $r->plan, 'members' => (int) $r->n])->all(),
        ];
    }
}

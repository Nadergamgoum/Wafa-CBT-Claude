<?php

namespace App\Models\Portal;

use App\Portal\InsuranceMonths;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** An insurance policy (contract). Renewals are separate policies with their own dates. */
class Period extends Model
{
    use BelongsToClient;

    protected $table = 'portal_periods';

    protected $fillable = ['client_id', 'name', 'policy_number', 'starts_on', 'ends_on', 'exception_pool', 'exception_pool_notes'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'exception_pool' => 'decimal:2'];

    protected static function booted(): void
    {
        // Historical insurance months must never shift: once claims or month-based imports exist for a policy,
        // its start and end dates are locked. A new contract is created as a new policy.
        static::updating(function (Period $p) {
            if ($p->isDirty(['starts_on', 'ends_on']) && $p->hasData()) {
                throw new RuntimeException('This policy already has imported data, so its dates are locked. Create a new policy for a renewal.');
            }
        });
        static::saving(function (Period $p) {
            if ($p->starts_on && $p->ends_on && $p->starts_on->gt($p->ends_on)) {
                throw new RuntimeException('The policy starts after it ends.');
            }
            if ($p->starts_on && $p->ends_on && $p->overlapping()->exists()) {
                throw new RuntimeException('These dates overlap another policy of the same client. Each contract year must be a separate, non-overlapping policy.');
            }
        });
    }

    public function hasData(): bool
    {
        return $this->exists && (Claim::query()->where('period_id', $this->id)->exists()
            || ImportBatch::query()->where('period_id', $this->id)->whereNotNull('months')->whereIn('status', ['staged', 'published', 'rolled_back'])->exists());
    }

    public function overlapping()
    {
        return static::query()->withoutGlobalScopes()->where('client_id', $this->client_id)->when($this->exists, fn ($q) => $q->whereKeyNot($this->id))
            ->whereNotNull('starts_on')->whereNotNull('ends_on')
            ->where('starts_on', '<=', $this->ends_on->toDateString())->where('ends_on', '>=', $this->starts_on->toDateString());
    }

    /** @return list<array{index:int,start:string,end:string}> */
    public function months(): array
    {
        return InsuranceMonths::forPolicy($this);
    }

    public function monthIndexFor(?string $date): ?int
    {
        return InsuranceMonths::indexFor($this->months(), $date);
    }

    public function label(): string
    {
        return $this->name.($this->policy_number ? ' · '.$this->policy_number : '')
            .($this->starts_on ? ' ('.$this->starts_on->format('d M Y').' – '.$this->ends_on?->format('d M Y').')' : '');
    }
}

<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V5.2: a benefit, exclusion or limit of a policy, for one plan (or every plan when plan is empty). Entered by WAFA. */
class PolicyBenefit extends Model
{
    use BelongsToClient;

    public const KINDS = ['covered' => 'Covered service', 'excluded' => 'Exclusion', 'limit' => 'Limit / benefit schedule'];

    protected $table = 'portal_policy_benefits';

    protected $guarded = ['id'];

    protected $casts = ['is_published' => 'boolean', 'limit_amount' => 'decimal:2'];

    protected static function booted(): void
    {
        // The benefit always belongs to its policy's client (never taken from form input).
        static::saving(function (PolicyBenefit $b) {
            $b->client_id = Policy::query()->withoutGlobalScopes()->whereKey($b->policy_id)->value('client_id');
        });
        static::saved(fn (PolicyBenefit $b) => AuditLog::record('policy.benefit_saved', $b->client_id, ['policy' => $b->policy_id, 'benefit' => $b->id, 'admin' => auth()->id()]));
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function text(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        return ($locale === 'ar' ? ($this->{$field.'_ar'} ?: null) : null) ?? $this->{$field.'_en'};
    }
}

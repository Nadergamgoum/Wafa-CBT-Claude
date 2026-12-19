<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Offline (not-yet-received) consumption adjustment request. Admin-only: clients only ever see the effect of a
 * PUBLISHED adjustment, as estimate lines inside the totals. Actual amounts are never modified.
 */
class OfflineAdjustment extends Model
{
    use BelongsToClient;

    protected $table = 'portal_offline_adjustments';

    public const STATUSES = [
        'draft' => 'Draft', 'awaiting_rule' => 'Draft — awaiting calculation-rule configuration', 'calculated' => 'Calculated — awaiting approval',
        'approved' => 'Approved — ready to publish', 'published' => 'Published', 'superseded' => 'Superseded by a month replacement',
        'withdrawn' => 'Withdrawn', 'unpublished' => 'Unpublished',
    ];

    public const METHODS = ['percentage' => 'Percentage of actual consumption', 'fixed' => 'Fixed amount (EGP)'];

    /** Criteria an adjustment can target (request key => claim column). */
    public const CRITERIA = ['class' => 'class', 'plan' => 'plan', 'relation' => 'relation', 'member_status' => 'member_status',
        'medical_category' => 'medical_category', 'sub_category' => 'sub_category', 'coverage' => 'coverage_code', 'provider' => 'provider'];

    protected $fillable = ['client_id', 'period_id', 'name', 'months', 'criteria', 'method', 'value', 'strategy', 'status',
        'preview', 'calculation', 'notes', 'batch_id', 'created_by', 'approved_by', 'approved_at', 'published_by', 'published_at'];

    protected $casts = ['months' => 'array', 'criteria' => 'array', 'preview' => 'array', 'calculation' => 'array',
        'value' => 'decimal:4', 'approved_at' => 'datetime', 'published_at' => 'datetime'];

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    /** @return list<int> */
    public function monthList(): array
    {
        $m = array_values(array_unique(array_map('intval', $this->months ?? [])));
        sort($m);

        return $m;
    }

    public function editable(): bool
    {
        return in_array($this->status, ['draft', 'awaiting_rule', 'calculated', 'approved', 'withdrawn', 'unpublished'], true);
    }
}

<?php

namespace App\Portal\Offline;

use App\Models\Portal\OfflineAdjustment;
use Illuminate\Database\Eloquent\Builder;

/**
 * An APPROVED offline-consumption distribution methodology. None is shipped: WAFA must define and approve the business
 * rule first, then register its class in config('portal.offline_strategies'). Until then adjustments stay
 * "Draft — awaiting calculation-rule configuration" and nothing can be published.
 */
interface Strategy
{
    /** Human-readable name and version of the approved rule (recorded in the audit and export basis). */
    public function label(): string;

    /**
     * Allocate $impact over the affected ACTUAL lines ($base, never modified). Returns estimate rows at member +
     * sub-category level; each row: member_no, staff_no, member_name, relation, plan, class, sub_category,
     * medical_category, claim_date (within the adjustment months), month_index, amount, optional estimate_of_claim_id.
     *
     * @return iterable<array<string, mixed>>
     */
    public function allocate(OfflineAdjustment $adjustment, Builder $base, float $impact): iterable;
}

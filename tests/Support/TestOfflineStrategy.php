<?php

namespace Tests\Support;

use App\Models\Portal\OfflineAdjustment;
use App\Portal\Offline\Strategy;
use Illuminate\Database\Eloquent\Builder;

/**
 * TEST-ONLY allocation (never registered outside the test suite): spreads the impact proportionally to each
 * member + sub-category + month's actual amount. It exists to exercise the publish/estimate/export plumbing and is
 * NOT a business rule.
 */
class TestOfflineStrategy implements Strategy
{
    public function label(): string
    {
        return 'Test-only proportional allocation';
    }

    public function allocate(OfflineAdjustment $adjustment, Builder $base, float $impact): iterable
    {
        $groups = (clone $base)->toBase()->selectRaw('member_no, staff_no, member_name, relation, plan, class, sub_category, month_index, SUM(amount) as total, MIN(id) as first_id')
            ->groupBy('member_no', 'staff_no', 'member_name', 'relation', 'plan', 'class', 'sub_category', 'month_index')->orderBy('first_id')->get();
        $sum = (float) $groups->sum('total');
        $out = [];
        $left = round($impact, 2);
        foreach ($groups->values() as $i => $g) {
            $amt = $i === $groups->count() - 1 ? $left : round($impact * ((float) $g->total / max($sum, 0.01)), 2);
            $left = round($left - $amt, 2);
            $out[] = ['member_no' => $g->member_no, 'staff_no' => $g->staff_no, 'member_name' => $g->member_name, 'relation' => $g->relation,
                'plan' => $g->plan, 'class' => $g->class, 'sub_category' => $g->sub_category, 'month_index' => (int) $g->month_index, 'amount' => $amt,
                'estimate_of_claim_id' => $i === 0 ? (int) $g->first_id : null];
        }

        return $out;
    }
}

<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One consumption (claim) line. Only published rows are ever shown to clients. */
class Claim extends Model
{
    use BelongsToClient;

    protected $table = 'portal_claims';

    protected $guarded = ['id'];

    protected $casts = ['claim_date' => 'date', 'deletion_date' => 'date', 'published' => 'boolean', 'amount' => 'decimal:4', 'amount_original' => 'decimal:4', 'amount_offline' => 'decimal:4',
        'is_emergency' => 'boolean', 'is_chronic' => 'boolean', 'is_reimbursement' => 'boolean', 'is_estimate' => 'boolean', 'month_index' => 'integer'];

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('portal_claims.published', true);
    }

    public function scopeActual(Builder $q): Builder
    {
        return $q->where('portal_claims.is_estimate', false);
    }
}

<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Admin-approved mapping of a raw source value (plan, region, sub-category) to a client's canonical value. */
class ValueMapping extends Model
{
    protected $table = 'portal_value_mappings';

    protected $guarded = ['id'];

    public const STATUSES = ['approved' => 'Approved', 'review' => 'Needs review', 'excluded' => 'Not mapped (excluded)'];

    protected $casts = ['approved_at' => 'datetime', 'claim_lines' => 'integer', 'members' => 'integer'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}

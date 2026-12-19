<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One active-member row (national ID, phone and date of birth are intentionally not stored). */
class Member extends Model
{
    use BelongsToClient;

    protected $table = 'portal_members';

    protected $guarded = ['id'];

    protected $casts = ['published' => 'boolean', 'is_employee' => 'boolean', 'first_eligibility_date' => 'date',
        'start_date' => 'date', 'expiry_date' => 'date'];

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('portal_members.published', true);
    }
}

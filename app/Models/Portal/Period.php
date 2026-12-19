<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;

class Period extends Model
{
    use BelongsToClient;

    protected $table = 'portal_periods';

    protected $fillable = ['client_id', 'name', 'policy_number', 'starts_on', 'ends_on'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];
}

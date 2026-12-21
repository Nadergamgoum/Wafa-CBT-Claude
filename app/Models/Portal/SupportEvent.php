<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** V5.2: one entry of a support ticket's timeline. visibility "internal" = private WAFA note, never shown to clients. */
class SupportEvent extends Model
{
    use BelongsToClient;

    public const UPDATED_AT = null;

    protected $table = 'portal_support_events';

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'created_at' => 'datetime'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(SupportFile::class, 'event_id');
    }
}

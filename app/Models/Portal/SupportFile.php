<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** V5.2: a support-ticket attachment. Private disk, random name; downloads only through authorised actions. */
class SupportFile extends Model
{
    use BelongsToClient;

    protected $table = 'portal_support_files';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}

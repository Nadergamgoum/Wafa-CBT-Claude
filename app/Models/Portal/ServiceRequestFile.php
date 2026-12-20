<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A document attached to a service request. Stored on the private disk under a random name; never served publicly. */
class ServiceRequestFile extends Model
{
    use BelongsToClient;

    protected $table = 'portal_service_request_files';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    public function available(): bool
    {
        return $this->status !== 'purged' && $this->purged_at === null;
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}

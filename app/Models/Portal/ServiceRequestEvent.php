<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One entry of a request's timeline: message, status change, assignment, document request, internal note… */
class ServiceRequestEvent extends Model
{
    use BelongsToClient;

    protected $table = 'portal_service_request_events';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'created_at' => 'datetime'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ServiceRequestFile::class, 'event_id');
    }

    public function clientVisible(): bool
    {
        return $this->visibility === 'client';
    }

    /** Display name of the author (client users by name; WAFA staff shown as the team unless shared deliberately). */
    public function authorName(): string
    {
        return match ($this->actor_type) {
            'client' => (string) (ClientUser::query()->withoutGlobalScopes()->find($this->actor_id)?->name ?? __('portal.req.client_user')),
            'admin' => __('portal.req.wafa_team'),
            default => __('portal.req.system'),
        };
    }
}

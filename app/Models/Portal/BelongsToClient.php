<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant isolation at model level: whenever a client-portal user is signed in, every query on a
 * client-owned model is constrained to that user's client — whatever ids or filters a request sends.
 * Controllers additionally scope explicitly (defence in depth); admins (no client session) see all.
 */
trait BelongsToClient
{
    public static function bootBelongsToClient(): void
    {
        static::addGlobalScope('client', function (Builder $query) {
            $user = auth('client')->user();
            if ($user) {
                $query->where($query->getModel()->getTable().'.client_id', $user->client_id);
            }
        });

        static::creating(function ($model) {
            $user = auth('client')->user();
            if ($user && $model->client_id && (int) $model->client_id !== (int) $user->client_id) {
                throw new \LogicException('Cross-client write blocked.');
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function scopeForClient(Builder $query, int $clientId): Builder
    {
        return $query->where($this->getTable().'.client_id', $clientId);
    }
}

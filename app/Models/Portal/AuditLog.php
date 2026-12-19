<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'portal_audit_logs';

    public const UPDATED_AT = null;

    protected $fillable = ['client_id', 'actor_type', 'actor_id', 'action', 'details', 'ip_hash'];

    protected $casts = ['details' => 'array'];

    /** Records an action. $details must never contain personal or medical values (ids, counts, filter names only). */
    public static function record(string $action, ?int $clientId = null, array $details = []): void
    {
        $client = auth('client')->user();
        $admin = $client ? null : auth('web')->user();
        static::create([
            'client_id' => $clientId ?? $client?->client_id,
            'actor_type' => $client ? 'client' : ($admin ? 'admin' : 'system'),
            'actor_id' => $client?->id ?? $admin?->id,
            'action' => $action,
            'details' => $details ?: null,
            'ip_hash' => request()?->ip() ? hash('sha256', request()->ip().config('app.key')) : null,
        ]);
    }
}

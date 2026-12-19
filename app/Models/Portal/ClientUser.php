<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** A corporate client's portal account (separate from CMS users; cannot reach /admin). */
class ClientUser extends Authenticatable
{
    protected $table = 'portal_client_users';

    public const ROLES = [
        'client_admin' => 'Client administrator',
        'analyst' => 'Analyst',
        'viewer' => 'Viewer (aggregated dashboard only)',
    ];

    /** Role → permissions. Member identity additionally requires the client's member_level_access switch. */
    public const PERMISSIONS = [
        'client_admin' => ['dashboard', 'claim_lines', 'member_identity', 'members', 'members_export'],
        'analyst' => ['dashboard', 'claim_lines', 'member_identity', 'members'],
        'viewer' => ['dashboard'],
    ];

    protected $attributes = ['role' => 'viewer', 'is_active' => true];

    protected $fillable = ['client_id', 'name', 'email', 'password', 'role', 'is_active', 'locale', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['is_active' => 'boolean', 'last_login_at' => 'datetime', 'password' => 'hashed'];

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value === null ? null : mb_strtolower(trim($value));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function may(string $ability): bool
    {
        if (! $this->is_active || ! $this->client?->is_active) {
            return false;
        }
        if ($ability === 'member_identity' && ! $this->client->member_level_access) {
            return false;
        }

        return in_array($ability, self::PERMISSIONS[$this->role] ?? [], true);
    }
}

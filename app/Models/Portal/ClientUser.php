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

    /**
     * Role → permissions. Member identity additionally requires the client's member_level_access switch.
     * V5.2: support (open and follow own support tickets; support_all = every ticket of the organisation) and policies
     * (read the policy & benefits content WAFA has published for the client).
     */
    public const PERMISSIONS = [
        'client_admin' => ['dashboard', 'claim_lines', 'member_identity', 'members', 'members_export', 'requests', 'requests_all', 'users_manage',
            'support', 'support_all', 'policies'],
        'analyst' => ['dashboard', 'claim_lines', 'member_identity', 'members', 'requests', 'support', 'policies'],
        'viewer' => ['dashboard', 'support', 'policies'],
    ];

    protected $attributes = ['role' => 'viewer', 'is_active' => true];

    /** Roles a Client Administrator may give when inviting colleagues (never their own level: no privilege escalation). */
    public const INVITABLE_ROLES = ['analyst', 'viewer'];

    protected $fillable = ['client_id', 'name', 'email', 'password', 'role', 'is_active', 'locale', 'last_login_at'];

    protected $hidden = ['password', 'remember_token', 'email_token_hash', 'setup_token_hash'];

    protected $casts = ['is_active' => 'boolean', 'last_login_at' => 'datetime', 'password' => 'hashed', 'email_token_expires_at' => 'datetime',
        'setup_expires_at' => 'datetime', 'password_changed_at' => 'datetime', 'session_epoch' => 'integer'];

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value === null ? null : mb_strtolower(trim($value));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Invited, password not chosen yet. */
    public function pendingSetup(): bool
    {
        return $this->setup_token_hash !== null;
    }

    public function may(string $ability): bool
    {
        if (! $this->is_active || ! $this->client?->usable()) {
            return false;
        }
        if ($ability === 'member_identity' && ! $this->client->member_level_access) {
            return false;
        }

        return in_array($ability, self::PERMISSIONS[$this->role] ?? [], true);
    }
}

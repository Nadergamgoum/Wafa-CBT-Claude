<?php

namespace App\Models\Portal;

use App\Models\User;
use App\Portal\Support\SupportDesk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** V5.2: a client support ticket (general support, distinct from insurance service requests). Tenant-scoped. */
class SupportTicket extends Model
{
    use BelongsToClient;

    protected $table = 'portal_support_tickets';

    protected $guarded = ['id'];

    protected $casts = ['client_updated_at' => 'datetime', 'closed_at' => 'datetime'];

    public function opener(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'opened_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SupportEvent::class, 'ticket_id')->orderBy('created_at')->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(SupportFile::class, 'ticket_id')->orderBy('id');
    }

    /** Tickets a client user may see: their own, or every ticket of the organisation with support_all. */
    public function scopeVisibleTo(Builder $q, ClientUser $user): Builder
    {
        $q->where('portal_support_tickets.client_id', $user->client_id);

        return $user->may('support_all') ? $q : $q->where('opened_by', $user->id);
    }

    public function isClosed(): bool
    {
        return SupportDesk::isClosed($this->status);
    }

    public function statusLabel(?string $locale = null): string
    {
        return SupportDesk::statusLabel($this->status, $locale);
    }

    public function categoryLabel(?string $locale = null): string
    {
        return SupportDesk::categoryLabel($this->category, $locale);
    }
}

<?php

namespace App\Models\Portal;

use App\Models\User;
use App\Portal\Requests\RequestTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A corporate client's insurance service request to WAFA (member addition / deletion, urgent, death / life / disability claim). */
class ServiceRequest extends Model
{
    use BelongsToClient;

    protected $table = 'portal_service_requests';

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'required_by' => 'datetime', 'submitted_at' => 'datetime', 'client_updated_at' => 'datetime', 'closed_at' => 'datetime'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'submitted_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ServiceRequestEvent::class, 'request_id')->orderBy('created_at')->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ServiceRequestFile::class, 'request_id')->orderBy('id');
    }

    /** Requests a client user may see: Client Administrators see their organisation's; others only their own. Drafts are private to their author. */
    public function scopeVisibleTo(Builder $q, ClientUser $user): Builder
    {
        $q->where('portal_service_requests.client_id', $user->client_id);
        if (! $user->may('requests')) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where(function ($w) use ($user) {
            $w->where('submitted_by', $user->id);
            if ($user->may('requests_all')) {
                $w->orWhere('status', '!=', 'draft');
            }
        });
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNotIn('status', array_merge(RequestTypes::CLOSED, ['draft']));
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isClosed(): bool
    {
        return in_array($this->status, RequestTypes::CLOSED, true);
    }

    public function isUrgent(): bool
    {
        return $this->priority === 'urgent';
    }

    /** The underlying service of an urgent request (else the type itself). */
    public function baseType(): string
    {
        return $this->type === 'urgent' ? (string) ($this->data['underlying'] ?? 'other') : $this->type;
    }

    public function typeLabel(?string $locale = null): string
    {
        return __('portal.req.types.'.$this->type.'.title', [], $locale);
    }

    public function statusLabel(?string $locale = null): string
    {
        return __('portal.req.status.'.$this->status, [], $locale);
    }

    public function canClientEdit(): bool
    {
        return $this->status === 'draft';
    }

    public function canClientCancel(): bool
    {
        return in_array($this->status, ['draft', 'submitted', 'under_review', 'info_required'], true);
    }

    public function canClientReply(): bool
    {
        return ! $this->isDraft() && ! $this->isClosed();
    }
}

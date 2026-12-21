<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * V5.2: an insurance policy (medical or life) WAFA manages for a client. Nothing is client-visible until WAFA publishes
 * the policy, chooses its visible sections, and switches Client Policy & Benefits Content on.
 */
class Policy extends Model
{
    use BelongsToClient;

    public const KINDS = ['medical' => 'Medical insurance', 'life' => 'Life insurance'];

    /** Sections WAFA may make client-visible, per policy. */
    public const SECTIONS = ['overview' => 'Policy overview', 'insurer' => 'Insurer details', 'coverage' => 'Coverage information / covered risks',
        'dates' => 'Coverage dates', 'benefits' => 'Benefits by plan', 'documents' => 'Policy documents'];

    protected $table = 'portal_policies';

    protected $guarded = ['id'];

    protected $casts = ['visible_sections' => 'array', 'is_published' => 'boolean', 'published_at' => 'datetime',
        'effective_from' => 'date', 'effective_to' => 'date'];

    protected static function booted(): void
    {
        static::saving(function (Policy $p) {
            if ($p->is_published && ! $p->published_at) {
                $p->published_at = now();
            }
        });
        static::saved(function (Policy $p) {
            if ($p->wasChanged('is_published') || $p->wasRecentlyCreated) {
                AuditLog::record($p->is_published ? 'policy.published' : 'policy.saved_unpublished', $p->client_id, ['policy' => $p->id, 'admin' => auth()->id()]);
            } else {
                AuditLog::record('policy.updated', $p->client_id, ['policy' => $p->id, 'admin' => auth()->id()]);
            }
        });
    }

    public function benefits(): HasMany
    {
        return $this->hasMany(PolicyBenefit::class)->orderBy('sort')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PolicyDocument::class)->orderByDesc('is_current')->orderBy('title_en')->orderByDesc('version');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('is_published', true);
    }

    public function shows(string $section): bool
    {
        return $this->is_published && in_array($section, (array) $this->visible_sections, true);
    }

    public function text(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        return ($locale === 'ar' ? ($this->{$field.'_ar'} ?: null) : null) ?? $this->{$field.'_en'};
    }
}

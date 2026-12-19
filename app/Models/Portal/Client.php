<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Client extends Model
{
    protected $table = 'portal_clients';

    protected $fillable = ['name', 'name_ar', 'slug', 'logo_path', 'currency', 'is_active', 'is_demo',
        'member_level_access', 'small_group_threshold', 'notes'];

    protected $casts = ['is_active' => 'boolean', 'is_demo' => 'boolean', 'member_level_access' => 'boolean',
        'small_group_threshold' => 'integer'];

    public function users(): HasMany
    {
        return $this->hasMany(ClientUser::class);
    }

    public function periods(): HasMany
    {
        return $this->hasMany(Period::class)->orderByDesc('starts_on');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }

    public function displayName(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'ar' && $this->name_ar ? $this->name_ar : $this->name;
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('media')->url($this->logo_path) : null;
    }

    public function initials(): string
    {
        $w = preg_split('/\s+/', trim($this->name)) ?: [];

        return mb_strtoupper(mb_substr($w[0] ?? '?', 0, 1).(isset($w[1]) ? mb_substr($w[1], 0, 1) : ''));
    }

    /** Last published import of the given type (data freshness shown on the dashboard). */
    public function lastPublished(string $type): ?ImportBatch
    {
        return $this->batches()->where('type', $type)->where('status', 'published')->latest('published_at')->first();
    }
}

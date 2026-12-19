<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Client extends Model
{
    protected $table = 'portal_clients';

    protected $fillable = ['name', 'name_ar', 'slug', 'logo_path', 'currency', 'is_active', 'is_demo',
        'member_level_access', 'small_group_threshold', 'notes', 'field_access', 'family_link'];

    /** How claim lines are grouped into families (see App\Portal\FamilyLinker). */
    public const FAMILY_LINKS = [
        'none' => 'Off — family views disabled',
        'members' => 'Members list: claim member number → principal number (PRINCIPLE column)',
        'staff_suffix' => 'Staff number suffix: dependants carry "<principal staff no>-<n>"',
        'members_then_suffix' => 'Members list first, then staff number suffix',
    ];

    protected $casts = ['is_active' => 'boolean', 'is_demo' => 'boolean', 'member_level_access' => 'boolean',
        'small_group_threshold' => 'integer', 'field_access' => 'array'];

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

    /**
     * What the published consumption data covers (optionally for one insurance policy): the latest "Data through"
     * date, the reporting period and the last publication time. Never derived from today's date.
     *
     * @return array{data_through: ?\Illuminate\Support\Carbon, reporting_start: ?\Illuminate\Support\Carbon, reporting_end: ?\Illuminate\Support\Carbon, updated_at: ?\Illuminate\Support\Carbon, batches: int}
     */
    public function consumptionCoverage(?int $periodId = null): array
    {
        $q = ImportBatch::query()->where('client_id', $this->id)->where('type', 'consumption')->where('status', 'published')
            ->when($periodId, fn ($w) => $w->where('period_id', $periodId));
        $through = (clone $q)->max('data_through');
        $start = (clone $q)->min('reporting_start');
        $end = (clone $q)->max('reporting_end');
        $updated = (clone $q)->max('published_at');
        $c = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v) : null;

        return ['data_through' => $c($through), 'reporting_start' => $c($start), 'reporting_end' => $c($end),
            'updated_at' => $updated ? \Illuminate\Support\Carbon::parse($updated, 'UTC') : null, 'batches' => (clone $q)->count()];
    }

    /** The members list currently shown: its "as of" date and publication time. */
    public function membersInfo(): array
    {
        $b = ImportBatch::query()->where('client_id', $this->id)->where('type', 'members')->where('status', 'published')->latest('published_at')->first();

        return ['as_of' => $b?->as_of, 'updated_at' => $b?->published_at];
    }

    public function fields(): \App\Portal\FieldAccess
    {
        return new \App\Portal\FieldAccess($this->field_access ?? []);
    }

    public function familyEnabled(): bool
    {
        return ($this->family_link ?? 'none') !== 'none';
    }

    /** Synthetic demo clients are only usable where demo data is explicitly allowed (never on Production). */
    public function usable(): bool
    {
        return $this->is_active && (! $this->is_demo || config('portal.demo_data'));
    }

    /** Last published import of the given type. */
    public function lastPublished(string $type): ?ImportBatch
    {
        return $this->batches()->where('type', $type)->where('status', 'published')->latest('published_at')->first();
    }
}

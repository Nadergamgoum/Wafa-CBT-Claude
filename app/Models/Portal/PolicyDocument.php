<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * V5.2: a policy document version. Private disk, random name. Replacing a document adds a new version and keeps the
 * previous one (is_current = false) as history; clients only ever see the current, published version.
 */
class PolicyDocument extends Model
{
    use BelongsToClient;

    protected $table = 'portal_policy_documents';

    protected $guarded = ['id'];

    protected $hidden = ['path'];

    protected $casts = ['is_current' => 'boolean', 'is_published' => 'boolean'];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function title(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return ($locale === 'ar' && $this->title_ar) ? $this->title_ar : $this->title_en;
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}

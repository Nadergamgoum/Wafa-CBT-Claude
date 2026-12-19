<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    use BelongsToClient;

    protected $table = 'portal_import_batches';

    public const TYPES = ['consumption' => 'Medical consumption (claims)', 'members' => 'Active members'];

    public const STATUSES = ['staged' => 'Staged — awaiting approval', 'published' => 'Published', 'superseded' => 'Superseded by a newer list',
        'rolled_back' => 'Rolled back', 'discarded' => 'Discarded', 'failed' => 'Failed'];

    public const TYPES_INTERNAL = ['offline' => 'Offline estimate (internal)'];

    public const MODES = [
        'incremental' => 'Add new insurance month(s) — previously published months stay untouched',
        'replace' => 'Replace published month(s) — corrects only the selected months (reversible)',
    ];

    protected $fillable = ['client_id', 'period_id', 'type', 'status', 'original_name', 'stored_path', 'file_sha256', 'file_format',
        'headers', 'column_map', 'stats', 'issues', 'is_demo', 'created_by', 'published_by', 'published_at', 'rolled_back_at',
        'reporting_start', 'reporting_end', 'data_through', 'as_of', 'source_uploaded_at', 'import_mode', 'notes', 'months'];

    protected $casts = ['months' => 'array', 'headers' => 'array', 'column_map' => 'array', 'stats' => 'array', 'issues' => 'array',
        'is_demo' => 'boolean', 'published_at' => 'datetime', 'rolled_back_at' => 'datetime',
        'reporting_start' => 'date', 'reporting_end' => 'date', 'data_through' => 'date', 'as_of' => 'date', 'source_uploaded_at' => 'datetime'];

    /** Selected insurance month numbers (sorted); empty for members lists and legacy date-range imports. */
    public function monthList(): array
    {
        $m = array_map('intval', $this->months ?? []);
        sort($m);

        return array_values(array_unique($m));
    }

    public function isMonthBased(): bool
    {
        return $this->type === 'consumption' && $this->monthList() !== [];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }
}

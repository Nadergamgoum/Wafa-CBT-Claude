<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    use BelongsToClient;

    protected $table = 'portal_import_batches';

    public const TYPES = ['consumption' => 'Medical consumption (claims)', 'members' => 'Active members'];

    public const STATUSES = ['staged' => 'Staged — awaiting approval', 'published' => 'Published', 'rolled_back' => 'Rolled back',
        'discarded' => 'Discarded', 'failed' => 'Failed'];

    protected $fillable = ['client_id', 'period_id', 'type', 'status', 'original_name', 'stored_path', 'file_sha256', 'file_format',
        'headers', 'column_map', 'stats', 'issues', 'is_demo', 'created_by', 'published_by', 'published_at', 'rolled_back_at'];

    protected $casts = ['headers' => 'array', 'column_map' => 'array', 'stats' => 'array', 'issues' => 'array',
        'is_demo' => 'boolean', 'published_at' => 'datetime', 'rolled_back_at' => 'datetime'];

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }
}

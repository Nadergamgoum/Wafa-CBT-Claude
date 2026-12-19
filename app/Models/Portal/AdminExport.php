<?php

namespace App\Models\Portal;

use Illuminate\Database\Eloquent\Model;

/** A generated admin-only adjusted consumption workbook (never reachable by client users). */
class AdminExport extends Model
{
    use BelongsToClient;

    protected $table = 'portal_admin_exports';

    protected $fillable = ['client_id', 'period_id', 'months', 'basis', 'rows', 'added_rows', 'actual_total', 'estimate_total',
        'workbook_total', 'reconciles', 'stored_path', 'file_sha256', 'version', 'created_by', 'downloads'];

    protected $casts = ['months' => 'array', 'basis' => 'array', 'reconciles' => 'boolean', 'actual_total' => 'decimal:2',
        'estimate_total' => 'decimal:2', 'workbook_total' => 'decimal:2'];
}

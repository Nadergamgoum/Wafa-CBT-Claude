<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reporting dates for client-portal imports (reporting period, Data Through, members As Of, the date the
 * file was received, notes), correction/replacement imports, and reversible supersession of claim rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_import_batches', function (Blueprint $t) {
            $t->date('reporting_start')->nullable()->after('period_id');
            $t->date('reporting_end')->nullable()->after('reporting_start');
            $t->date('data_through')->nullable()->after('reporting_end');
            $t->date('as_of')->nullable()->after('data_through');
            $t->timestamp('source_uploaded_at')->nullable()->after('as_of');
            $t->string('import_mode', 20)->default('incremental')->after('type');
            $t->text('notes')->nullable();
        });
        Schema::table('portal_claims', function (Blueprint $t) {
            $t->unsignedBigInteger('superseded_by')->nullable()->after('published');
            $t->index('superseded_by');
        });
    }

    public function down(): void
    {
        Schema::table('portal_claims', function (Blueprint $t) {
            $t->dropIndex(['superseded_by']);
            $t->dropColumn('superseded_by');
        });
        Schema::table('portal_import_batches', function (Blueprint $t) {
            $t->dropColumn(['reporting_start', 'reporting_end', 'data_through', 'as_of', 'source_uploaded_at', 'import_mode', 'notes']);
        });
    }
};

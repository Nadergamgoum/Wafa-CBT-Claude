<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prepared workbooks can carry the insurer's original amount, an offline addition and the final adjusted amount.
 * Amounts are kept at 4 decimal places so that totals equal the workbook exactly (widening keeps every existing value).
 * `amount` stays the figure every client analysis uses; the two breakdown columns are for WAFA admins only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_claims', function (Blueprint $t) {
            $t->decimal('amount', 16, 4)->change();
            $t->decimal('amount_original', 16, 4)->nullable()->after('amount');  // insurer amount before the offline addition
            $t->decimal('amount_offline', 16, 4)->nullable()->after('amount_original'); // offline addition already included in `amount`
        });
    }

    public function down(): void
    {
        Schema::table('portal_claims', function (Blueprint $t) {
            $t->dropColumn(['amount_original', 'amount_offline']);
        });
    }
};

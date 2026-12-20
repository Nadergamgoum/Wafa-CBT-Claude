<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal V5.1: the region / branch value written on each consumption line of the insurer file (e.g. the "REFERENCE"
 * column), kept as written. It is a source attribute used only to derive the canonical region of lines that have no
 * verified Active-Members match. Purely additive: no amount, date, membership or publication value changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('portal_claims', 'source_region')) {
            Schema::table('portal_claims', fn (Blueprint $t) => $t->string('source_region', 80)->nullable()->after('region_source'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('portal_claims', 'source_region')) {
            Schema::table('portal_claims', fn (Blueprint $t) => $t->dropColumn('source_region'));
        }
    }
};

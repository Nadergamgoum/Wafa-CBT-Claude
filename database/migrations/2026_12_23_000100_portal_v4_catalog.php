<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V4: client catalog (canonical plans with annual limits, regions, Offline service groups, exception pool) and the
 * admin-approved mapping of raw source values to canonical ones. Canonical values are stored in DERIVED columns beside
 * the untouched source values (plan, class, branch, sub_category); no amount is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_clients', function (Blueprint $t) {
            $t->json('catalog')->nullable(); // plans [{code, limit}], regions [..], service_groups [..]
        });
        Schema::create('portal_value_mappings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->string('kind', 12);            // plan | region | service
            $t->string('source_key', 190);     // normalised source value
            $t->string('source_value', 190);   // a raw example, as found in the files
            $t->string('canonical', 60)->nullable();
            $t->string('suggested', 60)->nullable();
            $t->string('status', 12)->default('review'); // approved | review | excluded
            $t->string('origin', 12)->default('rule');   // rule | admin | release
            $t->unsignedInteger('claim_lines')->default(0);
            $t->unsignedInteger('members')->default(0);
            $t->foreignId('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamps();
            $t->unique(['client_id', 'kind', 'source_key']);
        });
        Schema::table('portal_claims', function (Blueprint $t) {
            $t->string('plan_label', 80)->nullable()->after('class');  // client-facing plan (canonical, else the source value)
            $t->string('plan_code', 10)->nullable()->after('plan_label'); // canonical code (annual limit), null when unmapped
            $t->string('region', 40)->nullable()->after('plan_code');      // canonical region, via verified member identifiers
            $t->string('region_source', 10)->nullable()->after('region');  // member | family
            $t->index(['client_id', 'published', 'plan_label']);
            $t->index(['client_id', 'published', 'region']);
        });
        Schema::table('portal_members', function (Blueprint $t) {
            $t->string('plan_label', 80)->nullable()->after('class');
            $t->string('plan_code', 10)->nullable()->after('plan_label');
            $t->string('region', 40)->nullable()->after('branch');
        });
        Schema::table('portal_periods', function (Blueprint $t) {
            $t->decimal('exception_pool', 16, 2)->nullable(); // contractual pool for company-approved exceptions (reporting only)
            $t->string('exception_pool_notes', 1000)->nullable();
        });
        // Until a catalog is configured the client-facing plan is the source value (nothing changes for clients).
        DB::table('portal_claims')->update(['plan_label' => DB::raw('plan')]);
        DB::table('portal_members')->update(['plan_label' => DB::raw('plan')]);
    }

    public function down(): void
    {
        Schema::table('portal_claims', function (Blueprint $t) {
            $t->dropIndex(['client_id', 'published', 'plan_label']);
            $t->dropIndex(['client_id', 'published', 'region']);
            $t->dropColumn(['plan_label', 'plan_code', 'region', 'region_source']);
        });
        Schema::table('portal_members', fn (Blueprint $t) => $t->dropColumn(['plan_label', 'plan_code', 'region']));
        Schema::table('portal_periods', fn (Blueprint $t) => $t->dropColumn(['exception_pool', 'exception_pool_notes']));
        Schema::dropIfExists('portal_value_mappings');
        Schema::table('portal_clients', fn (Blueprint $t) => $t->dropColumn('catalog'));
    }
};

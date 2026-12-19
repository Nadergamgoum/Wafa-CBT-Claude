<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal V2: policy-anniversary insurance months, month-based add/replace imports, family linkage,
 * admin-controlled client field visibility, the Offline Adjustment Builder (draft/approval infrastructure)
 * and traceable admin-only adjusted-workbook exports. Purely additive: no existing column or row changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_clients', function (Blueprint $t) {
            $t->json('field_access')->nullable();              // per-scope field permissions (null = privacy-preserving defaults)
            $t->string('family_link', 24)->default('none');    // none | members | staff_suffix | members_then_suffix
        });

        Schema::table('portal_import_batches', function (Blueprint $t) {
            $t->json('months')->nullable();                    // selected insurance month numbers (1-based) of the policy
        });

        Schema::table('portal_claims', function (Blueprint $t) {
            $t->unsignedSmallInteger('month_index')->nullable();       // insurance month of the policy, from the claim date
            $t->boolean('is_estimate')->default(false);               // false = actual (insurer file); true = approved offline estimate
            $t->unsignedBigInteger('offline_adjustment_id')->nullable();
            $t->unsignedBigInteger('estimate_of_claim_id')->nullable(); // estimate added to an existing actual line (export traceability)
            $t->string('family_key', 64)->nullable();
            $t->string('family_role', 12)->nullable();                // principal | dependent
            $t->index(['client_id', 'period_id', 'month_index'], 'portal_claims_month_idx');
            $t->index(['client_id', 'family_key'], 'portal_claims_family_idx');
            $t->index(['client_id', 'member_no'], 'portal_claims_member_idx');
            $t->index(['offline_adjustment_id']);
        });

        Schema::table('portal_members', function (Blueprint $t) {
            $t->index(['client_id', 'principal_no'], 'portal_members_principal_idx');
            $t->index(['client_id', 'member_no'], 'portal_members_member_idx');
        });

        Schema::create('portal_offline_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->foreignId('period_id')->constrained('portal_periods')->cascadeOnDelete();
            $t->string('name', 120);
            $t->json('months');                                  // insurance month numbers
            $t->json('criteria')->nullable();                    // class, relation, member_status, category, sub-category, ...
            $t->string('method', 12);                            // percentage | fixed
            $t->decimal('value', 14, 4);
            $t->string('strategy', 60)->nullable();              // approved distribution strategy key; null = awaiting rule
            // draft | awaiting_rule | calculated | approved | published | superseded | withdrawn | unpublished
            $t->string('status', 20)->default('draft');
            $t->json('preview')->nullable();                     // affected lines/members, base amount, intended impact
            $t->json('calculation')->nullable();                 // allocation summary of the last calculation
            $t->text('notes')->nullable();
            $t->foreignId('batch_id')->nullable();               // internal 'offline' batch holding the published estimate rows
            $t->foreignId('created_by')->nullable();
            $t->foreignId('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('published_by')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['client_id', 'period_id', 'status']);
        });

        Schema::create('portal_admin_exports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->foreignId('period_id')->nullable();
            $t->json('months');
            $t->json('basis');                                   // source batches, offline adjustments + strategies, header origin
            $t->unsignedInteger('rows')->default(0);
            $t->unsignedInteger('added_rows')->default(0);
            $t->decimal('actual_total', 16, 2)->default(0);
            $t->decimal('estimate_total', 16, 2)->default(0);
            $t->decimal('workbook_total', 16, 2)->default(0);
            $t->boolean('reconciles')->default(false);
            $t->string('stored_path')->nullable();               // private disk only
            $t->string('file_sha256', 64)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('created_by')->nullable();
            $t->unsignedInteger('downloads')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_admin_exports');
        Schema::dropIfExists('portal_offline_adjustments');
        Schema::table('portal_members', function (Blueprint $t) {
            $t->dropIndex('portal_members_principal_idx');
            $t->dropIndex('portal_members_member_idx');
        });
        Schema::table('portal_claims', function (Blueprint $t) {
            $t->dropIndex('portal_claims_month_idx');
            $t->dropIndex('portal_claims_family_idx');
            $t->dropIndex('portal_claims_member_idx');
            $t->dropIndex(['offline_adjustment_id']);
            $t->dropColumn(['month_index', 'is_estimate', 'offline_adjustment_id', 'estimate_of_claim_id', 'family_key', 'family_role']);
        });
        Schema::table('portal_import_batches', fn (Blueprint $t) => $t->dropColumn('months'));
        Schema::table('portal_clients', fn (Blueprint $t) => $t->dropColumn(['field_access', 'family_link']));
    }
};

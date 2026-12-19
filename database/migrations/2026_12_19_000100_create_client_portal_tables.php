<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corporate client analytics portal (multi-tenant). Every data table carries client_id; client users
 * can only ever be scoped to their own client (see App\Portal\ClientScope and the portal controllers).
 * Source workbooks are stored on the private disk; client users never get a route to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_clients', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('name_ar')->nullable();
            $t->string('slug')->unique();
            $t->string('logo_path')->nullable();
            $t->string('currency', 8)->default('EGP');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_demo')->default(false);
            // Employee-level medical detail stays OFF until the client's authorization and privacy basis are confirmed.
            $t->boolean('member_level_access')->default(false);
            $t->unsignedSmallInteger('small_group_threshold')->default(5);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('portal_client_users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role', 32)->default('viewer');
            $t->boolean('is_active')->default(true);
            $t->string('locale', 5)->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('portal_periods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->string('name');
            $t->string('policy_number')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->timestamps();
        });

        Schema::create('portal_import_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->foreignId('period_id')->nullable()->constrained('portal_periods')->nullOnDelete();
            $t->string('type', 20); // consumption | members
            $t->string('status', 20)->default('staged'); // staged | published | rolled_back | discarded | failed
            $t->string('original_name')->nullable();
            $t->string('stored_path')->nullable(); // private disk only
            $t->string('file_sha256', 64)->nullable();
            $t->string('file_format', 20)->nullable();
            $t->json('headers')->nullable();
            $t->json('column_map')->nullable();
            $t->json('stats')->nullable();
            $t->json('issues')->nullable();
            $t->boolean('is_demo')->default(false);
            $t->foreignId('created_by')->nullable();
            $t->foreignId('published_by')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->timestamps();
            $t->index(['client_id', 'type', 'status']);
        });

        Schema::create('portal_claims', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->foreignId('batch_id')->constrained('portal_import_batches')->cascadeOnDelete();
            $t->foreignId('period_id')->nullable();
            $t->boolean('published')->default(false);
            $t->date('claim_date');
            $t->string('member_no', 40)->nullable();
            $t->string('member_name')->nullable();
            $t->string('staff_no', 40)->nullable();
            $t->string('relation', 20)->nullable();
            $t->string('gender', 8)->nullable();
            $t->unsignedSmallInteger('birth_year')->nullable();
            $t->string('plan', 80)->nullable();
            $t->string('class', 40)->nullable();
            $t->string('coverage_code', 40)->nullable();
            $t->string('sub_category', 80)->nullable();
            $t->string('medical_category', 120)->nullable();
            $t->string('icd_code', 20)->nullable();
            $t->string('diagnosis')->nullable();
            $t->string('provider')->nullable();
            $t->string('claim_status', 40)->nullable();
            $t->string('member_status', 20)->nullable(); // active | deleted (from the adherent deletion date)
            $t->date('deletion_date')->nullable();
            $t->boolean('is_emergency')->nullable();
            $t->boolean('is_chronic')->nullable();
            $t->boolean('is_reimbursement')->nullable();
            $t->string('confinement_type', 60)->nullable();
            $t->decimal('amount', 14, 2);
            $t->decimal('exception_amount', 14, 2)->nullable();
            $t->decimal('recovery_amount', 14, 2)->nullable();
            $t->unsignedInteger('source_row')->nullable();
            $t->char('row_hash', 40);
            $t->timestamps();
            $t->index(['client_id', 'published', 'claim_date']);
            $t->index(['client_id', 'row_hash']);
            $t->index(['batch_id']);
        });

        Schema::create('portal_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->foreignId('batch_id')->constrained('portal_import_batches')->cascadeOnDelete();
            $t->boolean('published')->default(false);
            $t->string('member_no', 40)->nullable();
            $t->string('principal_no', 40)->nullable();
            $t->string('staff_no', 40)->nullable();
            $t->string('name')->nullable();
            $t->string('relation', 20)->nullable();
            $t->string('gender', 8)->nullable();
            $t->unsignedSmallInteger('age')->nullable();
            $t->string('plan', 80)->nullable();
            $t->string('class', 40)->nullable();
            $t->string('branch', 80)->nullable();
            $t->boolean('is_employee')->nullable();
            $t->date('first_eligibility_date')->nullable();
            $t->date('start_date')->nullable();
            $t->date('expiry_date')->nullable();
            $t->string('endorsement_reason', 80)->nullable();
            $t->string('status', 20)->default('active');
            $t->unsignedInteger('source_row')->nullable();
            $t->char('row_hash', 40);
            $t->timestamps();
            $t->index(['client_id', 'published']);
            $t->index(['client_id', 'staff_no']);
            $t->index(['batch_id']);
        });

        Schema::create('portal_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->nullable();
            $t->string('actor_type', 10); // admin | client | system
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('action', 60);
            $t->json('details')->nullable(); // never personal or medical values
            $t->string('ip_hash', 64)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['client_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['portal_audit_logs', 'portal_members', 'portal_claims', 'portal_import_batches', 'portal_periods', 'portal_client_users', 'portal_clients'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

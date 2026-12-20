<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V5: corporate insurance service requests (requests, timeline events, private documents), in-portal notifications,
 * client account self-service (email verification, invitations, session invalidation) and per-client request settings.
 * Purely additive: no existing column, row, amount or membership record is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_service_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->string('reference', 24)->unique();
            $t->string('type', 30);                       // member_addition | member_deletion | urgent | death_claim | life_claim | disability_claim
            $t->string('status', 30)->default('draft');
            $t->string('priority', 10)->default('normal'); // normal | urgent
            $t->foreignId('submitted_by')->nullable()->constrained('portal_client_users')->nullOnDelete();
            $t->foreignId('period_id')->nullable()->constrained('portal_periods')->nullOnDelete();
            $t->string('subject_name', 160)->nullable();   // related employee / member (snapshot at submission)
            $t->string('subject_member_no', 40)->nullable();
            $t->string('subject_staff_no', 40)->nullable();
            $t->json('data')->nullable();                  // type-specific answers
            $t->text('description')->nullable();
            $t->dateTime('required_by')->nullable();       // urgent requests
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('client_action', 500)->nullable();  // what WAFA needs from the client (client-visible)
            $t->string('outcome', 30)->nullable();         // completed requests: what actually happened (never implied)
            $t->string('outcome_reason', 1000)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('client_updated_at')->nullable(); // last client-visible change
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['client_id', 'status']);
            $t->index(['client_id', 'submitted_by']);
            $t->index(['status', 'priority']);
        });

        Schema::create('portal_service_request_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained('portal_service_requests')->cascadeOnDelete();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->string('actor_type', 10);                   // client | admin | system
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('kind', 30);                         // created | submitted | message | note | status | assigned | documents_requested | file | cancelled
            $t->string('visibility', 10)->default('client'); // client | internal
            $t->text('body')->nullable();
            $t->json('data')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['request_id', 'created_at']);
        });

        Schema::create('portal_service_request_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained('portal_service_requests')->cascadeOnDelete();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->foreignId('event_id')->nullable()->constrained('portal_service_request_events')->nullOnDelete();
            $t->string('uploader_type', 10);                // client | admin
            $t->unsignedBigInteger('uploader_id')->nullable();
            $t->string('original_name', 200);               // sanitised display name only, never used as a path
            $t->string('extension', 10);
            $t->string('mime', 120);
            $t->unsignedBigInteger('size');
            $t->char('sha256', 64);
            $t->string('path', 255);                        // private disk, random name
            $t->string('label', 120)->nullable();           // document type (e.g. "Death certificate")
            $t->string('visibility', 10)->default('client');
            $t->string('status', 12)->default('active');    // active | replaced | purged
            $t->foreignId('replaces_id')->nullable()->constrained('portal_service_request_files')->nullOnDelete();
            $t->timestamp('purged_at')->nullable();
            $t->timestamps();
            $t->index(['request_id', 'status']);
        });

        Schema::create('portal_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
            $t->foreignId('client_user_id')->constrained('portal_client_users')->cascadeOnDelete();
            $t->foreignId('request_id')->nullable()->constrained('portal_service_requests')->cascadeOnDelete();
            $t->string('kind', 40);
            $t->json('data')->nullable();                   // reference, status key: never personal or medical values
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['client_user_id', 'read_at']);
        });

        if (! Schema::hasTable('notifications')) { // Filament database notifications for WAFA staff
            Schema::create('notifications', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('type');
                $t->morphs('notifiable');
                $t->text('data');
                $t->timestamp('read_at')->nullable();
                $t->timestamps();
            });
        }

        Schema::table('portal_client_users', function (Blueprint $t) {
            $t->string('pending_email', 190)->nullable()->after('email');
            $t->char('email_token_hash', 64)->nullable()->after('pending_email');
            $t->timestamp('email_token_expires_at')->nullable()->after('email_token_hash');
            $t->char('setup_token_hash', 64)->nullable()->after('email_token_expires_at');
            $t->timestamp('setup_expires_at')->nullable()->after('setup_token_hash');
            $t->timestamp('password_changed_at')->nullable()->after('setup_expires_at');
            $t->unsignedInteger('session_epoch')->default(0)->after('password_changed_at');
            $t->unsignedBigInteger('invited_by')->nullable()->after('session_epoch');
        });

        Schema::table('portal_clients', function (Blueprint $t) {
            $t->json('service_settings')->nullable()->after('catalog');
        });

        Schema::table('portal_members', function (Blueprint $t) {
            $t->index(['client_id', 'member_no']);
        });
    }

    public function down(): void
    {
        Schema::table('portal_members', fn (Blueprint $t) => $t->dropIndex(['client_id', 'member_no']));
        Schema::table('portal_clients', fn (Blueprint $t) => $t->dropColumn('service_settings'));
        Schema::table('portal_client_users', fn (Blueprint $t) => $t->dropColumn(['pending_email', 'email_token_hash', 'email_token_expires_at',
            'setup_token_hash', 'setup_expires_at', 'password_changed_at', 'session_epoch', 'invited_by']));
        Schema::dropIfExists('portal_notifications');
        Schema::dropIfExists('portal_service_request_files');
        Schema::dropIfExists('portal_service_request_events');
        Schema::dropIfExists('portal_service_requests');
    }
};

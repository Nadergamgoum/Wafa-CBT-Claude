<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V5.2: Support Center tickets (ticket, timeline of messages / internal notes / status changes, private attachments)
 * and Admin-managed Policies & Benefits content (policies per client, benefits per plan, versioned private documents).
 * Purely additive: no existing column, row, amount or membership record is changed. Nothing is created here; both
 * modules stay switched off (WAFA Admin → Client portal → Feature switches) until WAFA activates them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('portal_support_tickets')) {
            Schema::create('portal_support_tickets', function (Blueprint $t) {
                $t->id();
                $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
                $t->string('reference', 24)->unique();
                $t->string('category', 40);
                $t->string('priority', 10)->default('normal');     // low | normal | high | urgent
                $t->string('status', 30)->default('new');           // configurable workflow (Support settings)
                $t->string('subject', 160);
                $t->foreignId('opened_by')->nullable()->constrained('portal_client_users')->nullOnDelete();
                $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('client_updated_at')->nullable();    // last client-visible change
                $t->timestamp('closed_at')->nullable();
                $t->timestamps();
                $t->index(['client_id', 'status']);
                $t->index(['client_id', 'opened_by']);
                $t->index(['status', 'priority']);
            });
        }

        if (! Schema::hasTable('portal_support_events')) {
            Schema::create('portal_support_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ticket_id')->constrained('portal_support_tickets')->cascadeOnDelete();
                $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
                $t->string('actor_type', 10);                       // client | admin | system
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('kind', 30);                             // opened | message | note | status | assigned | info_requested | closed | reopened
                $t->string('visibility', 10)->default('client');    // client | internal (private WAFA notes)
                $t->text('body')->nullable();
                $t->json('data')->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['ticket_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('portal_support_files')) {
            Schema::create('portal_support_files', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ticket_id')->constrained('portal_support_tickets')->cascadeOnDelete();
                $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
                $t->foreignId('event_id')->nullable()->constrained('portal_support_events')->nullOnDelete();
                $t->string('uploader_type', 10);                    // client | admin
                $t->unsignedBigInteger('uploader_id')->nullable();
                $t->string('original_name', 200);                   // sanitised display name only
                $t->string('extension', 10);
                $t->string('mime', 120);
                $t->unsignedBigInteger('size');
                $t->char('sha256', 64);
                $t->string('path', 255);                            // private disk, random name
                $t->string('visibility', 10)->default('client');
                $t->timestamps();
                $t->index(['ticket_id']);
            });
        }

        if (! Schema::hasTable('portal_policies')) {
            Schema::create('portal_policies', function (Blueprint $t) {
                $t->id();
                $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
                $t->string('kind', 12);                             // medical | life
                $t->string('name_en', 160);
                $t->string('name_ar', 160)->nullable();
                $t->string('insurer', 160)->nullable();
                $t->string('insurer_contact', 255)->nullable();
                $t->string('policy_number', 80)->nullable();
                $t->text('overview_en')->nullable();
                $t->text('overview_ar')->nullable();
                $t->text('coverage_en')->nullable();                // coverage information / covered risks (life)
                $t->text('coverage_ar')->nullable();
                $t->date('effective_from')->nullable();
                $t->date('effective_to')->nullable();
                $t->json('visible_sections')->nullable();           // which sections the client may see
                $t->boolean('is_published')->default(false);
                $t->timestamp('published_at')->nullable();
                $t->unsignedSmallInteger('sort')->default(0);
                $t->timestamps();
                $t->index(['client_id', 'kind', 'is_published']);
            });
        }

        if (! Schema::hasTable('portal_policy_benefits')) {
            Schema::create('portal_policy_benefits', function (Blueprint $t) {
                $t->id();
                $t->foreignId('policy_id')->constrained('portal_policies')->cascadeOnDelete();
                $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
                $t->string('plan', 40)->nullable();                 // canonical plan code; empty = every plan
                $t->string('kind', 12)->default('covered');         // covered | excluded | limit
                $t->string('title_en', 200);
                $t->string('title_ar', 200)->nullable();
                $t->text('details_en')->nullable();
                $t->text('details_ar')->nullable();
                $t->decimal('limit_amount', 14, 2)->nullable();
                $t->string('limit_basis', 40)->nullable();          // e.g. per year, per case (free text)
                $t->boolean('is_published')->default(false);
                $t->unsignedSmallInteger('sort')->default(0);
                $t->timestamps();
                $t->index(['policy_id', 'plan']);
            });
        }

        if (! Schema::hasTable('portal_policy_documents')) {
            Schema::create('portal_policy_documents', function (Blueprint $t) {
                $t->id();
                $t->foreignId('policy_id')->constrained('portal_policies')->cascadeOnDelete();
                $t->foreignId('client_id')->constrained('portal_clients')->cascadeOnDelete();
                $t->string('title_en', 200);
                $t->string('title_ar', 200)->nullable();
                $t->string('original_name', 200);
                $t->string('extension', 10);
                $t->string('mime', 120);
                $t->unsignedBigInteger('size');
                $t->char('sha256', 64);
                $t->string('path', 255);                            // private disk, random name
                $t->unsignedInteger('version')->default(1);
                $t->foreignId('replaces_id')->nullable()->constrained('portal_policy_documents')->nullOnDelete();
                $t->boolean('is_current')->default(true);
                $t->boolean('is_published')->default(false);
                $t->unsignedBigInteger('uploaded_by')->nullable();
                $t->timestamps();
                $t->index(['policy_id', 'is_current']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_policy_documents');
        Schema::dropIfExists('portal_policy_benefits');
        Schema::dropIfExists('portal_policies');
        Schema::dropIfExists('portal_support_files');
        Schema::dropIfExists('portal_support_events');
        Schema::dropIfExists('portal_support_tickets');
    }
};

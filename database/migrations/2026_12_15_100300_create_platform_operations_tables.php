<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS §07.1 platform_announcements, support_tickets, support_ticket_messages and §07.8
 * notification_templates (ADR-0021 §15, §16, §19).
 *
 * - Announcements are plain text for all restaurants, owners only or chosen plans, between
 *   starts_at and ends_at; each user can dismiss one (platform_announcement_dismissals).
 * - Support tickets belong to one restaurant; messages are text only, from the restaurant
 *   side or the platform side. No attachments.
 * - notification_templates hold platform-wide subject/content per event and language;
 *   tenant_id stays NULL for now (per-restaurant templates are postponed) and tenant_key is
 *   the generated "0 or tenant id" so the unique key covers platform templates.
 *
 * Additions to the SRS field list (ADR-0021): public_id columns, announcements.plan_codes,
 * created_by, published_at; platform_announcement_dismissals; support_tickets.last_message_at,
 * closed_at; support_ticket_messages.author_side; notification_templates.tenant_key, updated_by.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_announcements', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique('platform_announcements_public_id_uq');
            $table->string('title', 120);
            $table->text('content');
            $table->string('audience', 20)->default('all');
            $table->json('plan_codes')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'platform_announcements_created_by_fk')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at'], 'platform_announcements_status_ix');
        });

        DB::statement("ALTER TABLE platform_announcements ADD CONSTRAINT platform_announcements_chk CHECK (
            audience IN ('all', 'owners', 'plans')
            AND status IN ('draft', 'published', 'archived')
            AND (ends_at IS NULL OR ends_at > starts_at)
            AND (status = 'draft' OR published_at IS NOT NULL)
        )");

        Schema::create('platform_announcement_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained('platform_announcements', 'id', 'announcement_dismissals_announcement_fk')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users', 'id', 'announcement_dismissals_user_fk')->cascadeOnDelete();
            $table->timestamp('dismissed_at');

            $table->unique(['announcement_id', 'user_id'], 'announcement_dismissals_uq');
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'support_tickets_tenant_fk')->restrictOnDelete();
            $table->char('public_id', 26)->unique('support_tickets_public_id_uq');
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'support_tickets_created_by_fk')->nullOnDelete();
            $table->string('subject', 150);
            $table->string('priority', 20)->default('normal');
            $table->string('status', 20)->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users', 'id', 'support_tickets_assigned_to_fk')->nullOnDelete();
            $table->timestamp('last_message_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'support_tickets_tenant_id_uq');
            $table->index(['tenant_id', 'status', 'last_message_at'], 'support_tickets_tenant_ix');
            $table->index(['status', 'priority', 'last_message_at'], 'support_tickets_queue_ix');
        });

        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_chk CHECK (
            priority IN ('low', 'normal', 'high', 'urgent')
            AND status IN ('open', 'in_progress', 'waiting_on_restaurant', 'resolved', 'closed')
            AND ((status = 'closed') = (closed_at IS NOT NULL))
        )");

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants', 'id', 'support_ticket_messages_tenant_fk')->restrictOnDelete();
            $table->unsignedBigInteger('ticket_id');
            $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'support_ticket_messages_user_fk')->nullOnDelete();
            $table->string('author_side', 20);
            $table->text('message');
            $table->timestamps();

            $table->index(['tenant_id', 'ticket_id', 'id'], 'support_ticket_messages_ticket_ix');
            $table->foreign(['tenant_id', 'ticket_id'], 'support_ticket_messages_ticket_fk')
                ->references(['tenant_id', 'id'])->on('support_tickets')->cascadeOnDelete();
        });

        DB::statement("ALTER TABLE support_ticket_messages ADD CONSTRAINT support_ticket_messages_chk CHECK (
            author_side IN ('restaurant', 'platform')
        )");

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants', 'id', 'notification_templates_tenant_fk')->restrictOnDelete(); // restrict: MySQL 8 refuses CASCADE on a base column of a stored generated column
            $table->unsignedBigInteger('tenant_key')->storedAs('IFNULL(tenant_id, 0)');
            $table->string('channel', 10)->default('mail');
            $table->string('event_code', 40);
            $table->string('locale', 5);
            $table->string('subject', 150);
            $table->text('content');
            $table->foreignId('updated_by')->nullable()->constrained('users', 'id', 'notification_templates_updated_by_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_key', 'channel', 'event_code', 'locale'], 'notification_templates_uq');
        });

        DB::statement("ALTER TABLE notification_templates ADD CONSTRAINT notification_templates_chk CHECK (
            channel IN ('mail') AND locale IN ('en', 'sw')
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('platform_announcement_dismissals');
        Schema::dropIfExists('platform_announcements');
    }
};

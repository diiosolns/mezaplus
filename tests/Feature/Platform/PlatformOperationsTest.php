<?php

namespace Tests\Feature\Platform;

use App\Jobs\Analytics\CleanupReportExportsJob;
use App\Jobs\Analytics\GenerateDailyAnalyticsJob;
use App\Models\Audit\ActivityLog;
use App\Models\Platform\PlatformAnnouncement;
use App\Models\Platform\ScheduledTaskRun;
use App\Models\Platform\SupportTicket;
use App\Notifications\Operations\OperationalMail;
use App\Services\Analytics\AnalyticsService;
use App\Services\Audit\AuditService;
use App\Services\Notification\NotificationTemplateService;
use App\Services\Platform\ScheduledTaskMonitor;
use App\Support\Notification\NotificationEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Analytics\BuildsAnalytics;
use Tests\TestCase;

/**
 * ADR-0021 §13–19: platform analytics, announcements, support, audit logs, job health and
 * e-mail templates are each behind their own platform permission; support access to a
 * restaurant is recorded in that restaurant's audit log.
 */
class PlatformOperationsTest extends TestCase
{
    use BuildsAnalytics, RefreshDatabase;

    public function test_each_screen_needs_its_platform_permission(): void
    {
        $owner = $this->platformOwner();
        $admin = $this->platformOwner([], 'administrator');
        $support = $this->platformOwner([], 'support');

        foreach (['/platform/analytics', '/platform/announcements', '/platform/support', '/platform/audit-logs', '/platform/health', '/platform/settings/notifications', '/platform/dashboard'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
        foreach (['/platform/analytics', '/platform/announcements', '/platform/support', '/platform/health'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        $this->actingAs($support)->get('/platform/support')->assertOk();
        $this->actingAs($support)->get('/platform/health')->assertOk();
        $this->actingAs($support)->get('/platform/analytics')->assertForbidden();
        $this->actingAs($support)->get('/platform/announcements')->assertForbidden();
        $this->actingAs($support)->get('/platform/settings/notifications')->assertForbidden();
        $this->actingAs($support)->get('/platform/dashboard')->assertOk()->assertDontSee('Contracted monthly value');

        // Restaurant staff cannot reach the platform at all.
        $r = $this->livePortal('po-staff')['r'];
        $this->actingAs($r->owner)->get('/platform/health')->assertForbidden();
    }

    public function test_platform_figures_keep_contracted_value_and_payments_apart_and_hold_no_customer_data(): void
    {
        $owner = $this->platformOwner();
        $live = $this->livePortal('po-figures');
        $r = $live['r'];
        $this->scanAt($r, $this->tableCode($live)->id, now());
        app(AnalyticsService::class)->aggregateDaily($r->tenant, now($r->tenant->timezone)->format('Y-m-d'));
        $this->verifiedCustomer($r, 'private@example.com');

        $this->actingAs($owner)->get('/platform/dashboard')->assertOk()
            ->assertSee('Contracted monthly value')->assertSee('Confirmed payments this month')->assertDontSee('Revenue');
        $this->actingAs($owner)->get('/platform/analytics')->assertOk()
            ->assertSee('QR scans (30 days)')->assertDontSee('private@example.com')->assertDontSee('Revenue');
    }

    public function test_support_tickets_flow_between_restaurant_and_platform_and_access_is_audited(): void
    {
        $r = $this->livePortal('po-support')['r'];
        $agent = $this->platformOwner([], 'support');
        $admin = $this->platformOwner([], 'administrator');
        config(['mail.default' => 'smtp']);
        Notification::fake();

        // A waiter can read tickets but cannot open one; the owner can.
        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        $this->actingAs($waiter)->post($this->tenantUrl($r->tenant, 'support'), ['subject' => 'Help', 'message' => 'Menu does not load'])->assertForbidden();
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'support'), ['subject' => 'Menu does not load', 'message' => 'Since this morning', 'priority' => 'high'])->assertRedirect();
        $ticket = SupportTicket::acrossTenants()->where('tenant_id', $r->tenant->id)->sole();
        $this->assertSame('open', $ticket->status->value);
        Notification::assertSentOnDemand(OperationalMail::class);
        $this->actingAs($waiter)->get($this->tenantUrl($r->tenant, 'support/'.$ticket->public_id))->assertOk()->assertSee('Since this morning');

        // Platform support reads it: recorded in the restaurant's audit log.
        $this->actingAs($agent)->get('/platform/support/'.$ticket->public_id)->assertOk()->assertSee('Since this morning');
        $this->assertTrue(ActivityLog::query()->where('tenant_id', $r->tenant->id)->where('action', 'support.ticket_viewed')->where('actor_id', $agent->id)->exists());
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'audit-logs'))->assertOk()->assertSee('support.ticket_viewed');

        // Reply, assign and resolve.
        $this->actingAs($agent)->post('/platform/support/'.$ticket->public_id, ['message' => 'Fixed, please check.', 'status' => 'resolved', 'assign' => $admin->public_id])->assertRedirect();
        $ticket->refresh();
        $this->assertSame('resolved', $ticket->status->value);
        $this->assertSame($admin->id, (int) $ticket->assigned_to);
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'support/'.$ticket->public_id))->assertOk()->assertSee('Fixed, please check.');

        // The restaurant's reply reopens it. Only platform support with manage may reply.
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'support/'.$ticket->public_id.'/messages'), ['message' => 'Still broken'])->assertRedirect();
        $this->assertSame('open', $ticket->fresh()->status->value);
        $this->actingAs($this->platformOwner())->post('/platform/support/'.$ticket->public_id, ['assign' => $r->owner->public_id])->assertSessionHasErrors();

        // A restaurant never sees another restaurant's ticket.
        $other = $this->livePortal('po-support-other')['r'];
        $this->actingAs($other->owner)->get($this->tenantUrl($other->tenant, 'support/'.$ticket->public_id))->assertNotFound();
    }

    public function test_opening_a_restaurant_on_the_platform_is_recorded_as_support_access(): void
    {
        $r = $this->livePortal('po-view')['r'];
        $agent = $this->platformOwner([], 'support');

        $this->actingAs($agent)->get('/platform/tenants/'.$r->tenant->public_id)->assertOk();

        $this->assertTrue(ActivityLog::query()->where('tenant_id', $r->tenant->id)->where('action', 'support.tenant_viewed')->where('actor_id', $agent->id)->exists());
    }

    public function test_announcements_reach_their_audience_until_dismissed(): void
    {
        $owner = $this->platformOwner();
        $starter = $this->livePortal('po-ann-starter')['r'];
        $business = $this->livePortal('po-ann-business')['r'];
        DB::table('tenant_subscriptions')->where('tenant_id', $starter->tenant->id)
            ->update(['plan_id' => DB::table('subscription_plans')->where('code', 'starter')->value('id')]);
        $waiter = $this->addMember($business->tenant, 'waiter')->user;

        $this->actingAs($owner)->post('/platform/announcements', ['title' => 'Maintenance tonight', 'content' => "Short outage at 23:00.\n<script>x</script>", 'audience' => 'owners'])->assertRedirect();
        $this->actingAs($owner)->post('/platform/announcements', ['title' => 'Business news', 'content' => 'New exports', 'audience' => 'plans', 'plans' => ['business']])->assertRedirect();
        $this->actingAs($owner)->post('/platform/announcements', ['title' => 'Bad', 'content' => 'x', 'audience' => 'plans'])->assertSessionHasErrors();
        [$maintenance, $news] = PlatformAnnouncement::query()->orderBy('id')->get()->all();

        // Drafts are not shown.
        $this->actingAs($business->owner)->get($this->tenantUrl($business->tenant, 'dashboard'))->assertDontSee('Maintenance tonight');
        $this->actingAs($owner)->post('/platform/announcements/'.$maintenance->public_id.'/publish')->assertRedirect();
        $this->actingAs($owner)->post('/platform/announcements/'.$news->public_id.'/publish')->assertRedirect();

        $this->actingAs($business->owner)->get($this->tenantUrl($business->tenant, 'dashboard'))
            ->assertSee('Maintenance tonight')->assertSee('Business news')->assertDontSee('<script>x</script>', false);
        $this->actingAs($waiter)->get($this->tenantUrl($business->tenant, 'dashboard'))->assertDontSee('Maintenance tonight')->assertSee('Business news');
        $this->actingAs($starter->owner)->get($this->tenantUrl($starter->tenant, 'dashboard'))->assertSee('Maintenance tonight')->assertDontSee('Business news');

        $this->actingAs($business->owner)->post($this->tenantUrl($business->tenant, 'announcements/'.$maintenance->public_id.'/dismiss'))->assertRedirect();
        $this->actingAs($business->owner)->post($this->tenantUrl($business->tenant, 'announcements/'.$maintenance->public_id.'/dismiss'))->assertRedirect();
        $this->actingAs($business->owner)->get($this->tenantUrl($business->tenant, 'dashboard'))->assertDontSee('Maintenance tonight')->assertSee('Business news');

        $this->actingAs($owner)->post('/platform/announcements/'.$news->public_id.'/archive')->assertRedirect();
        $this->actingAs($waiter)->get($this->tenantUrl($business->tenant, 'dashboard'))->assertDontSee('Business news');
        $this->assertSame(5, ActivityLog::query()->whereNull('tenant_id')->where('action', 'like', 'announcement.%')->count());
    }

    public function test_failed_jobs_can_be_retried_or_deleted_only_with_jobs_manage(): void
    {
        $owner = $this->platformOwner();
        $admin = $this->platformOwner([], 'administrator');
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\Analytics\\AggregateAnalyticsJob', 'data' => ['command' => 'secret-customer-data']]),
            'exception' => "RuntimeException: boom\n#0 trace", 'failed_at' => now()]);

        $this->actingAs($admin)->get('/platform/health')->assertOk()->assertSee('AggregateAnalyticsJob')->assertDontSee('secret-customer-data')
            ->assertDontSee('failed-jobs/'.$uuid, false);
        $this->actingAs($owner)->get('/platform/health')->assertOk()->assertSee('failed-jobs/'.$uuid, false);
        $this->actingAs($admin)->delete('/platform/health/failed-jobs/'.$uuid)->assertForbidden();
        $this->actingAs($admin)->post('/platform/health/failed-jobs/'.$uuid.'/retry')->assertForbidden();

        $this->actingAs($owner)->delete('/platform/health/failed-jobs/'.$uuid)->assertRedirect();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertTrue(ActivityLog::query()->where('action', 'platform.job_deleted')->where('actor_id', $owner->id)->exists());
        $this->actingAs($owner)->post('/platform/health/failed-jobs/'.$uuid.'/retry')->assertSessionHas('error');
    }

    public function test_scheduled_tasks_report_heartbeats_and_overdue_runs(): void
    {
        $owner = $this->platformOwner();
        $monitor = app(ScheduledTaskMonitor::class);
        $tasks = collect($monitor->status())->keyBy('task');
        // 14 tasks since Phase 11, plus the daily backup (Phase 12, ADR-0022 §2).
        $this->assertCount(15, $tasks);
        $this->assertTrue($tasks['analytics:daily']['overdue'], 'never run');

        $monitor->dispatched('analytics:daily');
        $monitor->jobStarting(GenerateDailyAnalyticsJob::class);
        $monitor->jobFinished(GenerateDailyAnalyticsJob::class);
        $this->assertFalse(collect($monitor->status())->keyBy('task')['analytics:daily']['overdue']);

        $monitor->jobFailed(CleanupReportExportsJob::class, new \RuntimeException('disk full'));
        $run = ScheduledTaskRun::query()->where('task', 'analytics:cleanup-exports')->sole();
        $this->assertSame('failed', $run->last_status);
        $this->assertTrue($run->overdue());

        $this->travel(3)->days();
        $this->assertTrue(collect($monitor->status())->keyBy('task')['analytics:daily']['overdue']);
        $this->actingAs($owner)->get('/platform/health')->assertOk()->assertSee('analytics:daily')->assertSee('Overdue')->assertSee('disk full');

        // Every scheduled task is on the scheduler.
        Artisan::call('schedule:list');
        $list = Artisan::output();
        foreach (array_keys(config('operations.scheduled_tasks')) as $task) {
            $this->assertStringContainsString($task, $list);
        }
    }

    public function test_templates_render_with_fallback_and_never_change_placeholders_into_html(): void
    {
        $owner = $this->platformOwner();
        $templates = app(NotificationTemplateService::class);

        $built = $templates->render(NotificationEvents::FEEDBACK_REPLY, 'sw', ['restaurant' => 'Mama <b>', 'reply' => 'Asante']);
        $this->assertNotSame('', $built['subject']);
        $this->assertStringContainsString('Mama <b>', $built['subject'].implode(' ', $built['lines']));

        $this->actingAs($owner)->put('/platform/settings/notifications/'.NotificationEvents::FEEDBACK_REPLY.'/en', [
            'subject' => '{restaurant} replied', 'content' => "Hello,\n{reply}",
        ])->assertRedirect();
        $custom = app(NotificationTemplateService::class)->render(NotificationEvents::FEEDBACK_REPLY, 'en', ['restaurant' => 'Mama', 'reply' => 'Thanks']);
        $this->assertSame('Mama replied', $custom['subject']);
        $this->assertContains('Thanks', $custom['lines']);

        $this->actingAs($owner)->put('/platform/settings/notifications/unknown.event/en', ['subject' => 'x', 'content' => 'y'])->assertNotFound();
        $this->actingAs($this->platformOwner([], 'support'))->put('/platform/settings/notifications/'.NotificationEvents::FEEDBACK_REPLY.'/en', ['subject' => 'x', 'content' => 'y'])->assertForbidden();
    }

    public function test_the_restaurant_audit_log_shows_only_its_own_entries_to_permitted_staff(): void
    {
        $a = $this->livePortal('po-audit-a')['r'];
        $b = $this->livePortal('po-audit-b')['r'];
        $this->inTenant($a->tenant, fn () => app(AuditService::class)->record('menu.special_a', null, [], null, $a->owner));
        $this->inTenant($b->tenant, fn () => app(AuditService::class)->record('menu.special_b', null, [], null, $b->owner));

        $this->actingAs($a->owner)->get($this->tenantUrl($a->tenant, 'audit-logs'))->assertOk()->assertSee('menu.special_a')->assertDontSee('menu.special_b');
        $this->actingAs($a->owner)->get($this->tenantUrl($a->tenant, 'audit-logs').'?action=menu.special')->assertOk()->assertSee('menu.special_a');
        $manager = $this->addMember($a->tenant, 'manager')->user;
        $this->actingAs($manager)->get($this->tenantUrl($a->tenant, 'audit-logs'))->assertOk();
        $readOnly = $this->addMember($a->tenant, 'read_only')->user;
        $this->actingAs($readOnly)->get($this->tenantUrl($a->tenant, 'audit-logs'))->assertForbidden();

        $owner = $this->platformOwner();
        $this->actingAs($owner)->get('/platform/audit-logs?tenant=po-audit-b')->assertOk()->assertSee('menu.special_b')->assertDontSee('menu.special_a');
    }
}

<?php

namespace Tests\Feature\Feedback;

use App\Exceptions\Feedback\FeedbackRejected;
use App\Models\Feedback\CustomerFeedback;
use App\Services\Analytics\AnalyticsService;
use App\Services\Feedback\FeedbackService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Analytics\BuildsAnalytics;
use Tests\TestCase;

/**
 * Real MySQL/MariaDB with committed data and a second connection (ADR-0021 §3, §9): two
 * submissions of the same browser at once cannot both be stored (the unique dedupe key
 * waits for the other transaction), and an aggregation rerun replaces the day atomically, so
 * a reader never sees the day half written.
 */
class FeedbackConcurrencyTest extends TestCase
{
    use BuildsAnalytics, DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.mysql_second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        if (DB::connection('mysql_second')->transactionLevel() > 0) {
            DB::connection('mysql_second')->rollBack();
        }
        DB::purge('mysql_second');
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    private function dedupe($r, int $visitor): string
    {
        $day = now()->setTimezone($r->tenant->timezone)->format('Y-m-d');

        return hash_hmac('sha256', 'feedback|'.$r->tenant->id.'|'.$r->branch->id.'|'.$day.'|v:'.$visitor, (string) config('app.key'));
    }

    public function test_the_same_browser_cannot_store_two_feedbacks_at_once(): void
    {
        $r = $this->livePortal('fc-race')['r'];
        $visitor = $this->visitor($r);
        $second = DB::connection('mysql_second');

        // The other request has inserted, not yet committed.
        $second->beginTransaction();
        $second->table('customer_feedback')->insert([
            'tenant_id' => $r->tenant->id, 'public_id' => (string) Str::ulid(), 'branch_id' => $r->branch->id, 'visitor_id' => $visitor,
            'rating' => 5, 'status' => 'new', 'locale' => 'en', 'wants_reply' => 0, 'dedupe_key' => $this->dedupe($r, $visitor),
            'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            app(FeedbackService::class)->submit($r->tenant, $r->branch, null, $visitor, null, 1, 'Second tab', false, 'en');
            $this->fail('Expected to wait for the other request');
        } catch (QueryException $e) {
            $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0));
        } finally {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        // Once the other request commits, this one is a duplicate.
        $second->commit();
        try {
            app(FeedbackService::class)->submit($r->tenant, $r->branch, null, $visitor, null, 1, 'Second tab', false, 'en');
            $this->fail('duplicate accepted');
        } catch (FeedbackRejected $e) {
            $this->assertSame('duplicate', $e->reason);
        }
        $this->assertSame(1, CustomerFeedback::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
    }

    public function test_a_rerun_replaces_the_day_in_one_transaction(): void
    {
        $live = $this->livePortal('fc-rerun');
        $r = $live['r'];
        $qr = $this->tableCode($live);
        $this->scanAt($r, $qr->id, now());
        $date = now($r->tenant->timezone)->format('Y-m-d');
        app(AnalyticsService::class)->aggregateDaily($r->tenant, $date);

        // A reader on another connection holds a shared lock on the day's rows: the rerun's
        // delete waits instead of leaving the day empty or half written.
        $second = DB::connection('mysql_second');
        $second->beginTransaction();
        $rows = $second->table('analytics_daily')->where('tenant_id', $r->tenant->id)->where('metric_date', $date)->sharedLock()->count();
        $this->assertGreaterThan(0, $rows);

        $this->scanAt($r, $qr->id, now());
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            app(AnalyticsService::class)->aggregateDaily($r->tenant, $date);
            $this->fail('Expected to wait for the reader');
        } catch (QueryException $e) {
            $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0));
        } finally {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }
        $second->rollBack();

        // The failed run changed nothing; the next one writes the new figures.
        $this->assertSame('1', $this->figure($r, $date, 'qr.scans'));
        app(AnalyticsService::class)->aggregateDaily($r->tenant, $date);
        $this->assertSame('2', $this->figure($r, $date, 'qr.scans'));
    }
}

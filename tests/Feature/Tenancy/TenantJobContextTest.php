<?php

namespace Tests\Feature\Tenancy;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Exceptions\Tenancy\MissingTenantContext;
use App\Jobs\Concerns\TenantAware;
use App\Models\Tenancy\Branch;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Jobs carry their tenant explicitly and never inherit a worker's leftover context. */
class TenantJobContextTest extends TestCase
{
    use RefreshDatabase;

    private TenantRegistrationResult $a;

    private TenantRegistrationResult $b;

    protected function setUp(): void
    {
        parent::setUp();
        RecordTenantBranches::$seen = [];
        $this->a = $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha']);
        $this->b = $this->registerTenant(['restaurant_name' => 'Beta Grill', 'slug' => 'beta']);
    }

    public function test_job_runs_in_the_tenant_it_was_dispatched_for(): void
    {
        $this->inTenant($this->a->tenant, fn () => RecordTenantBranches::dispatch());
        $this->inTenant($this->b->tenant, fn () => RecordTenantBranches::dispatch());
        RecordTenantBranches::dispatch($this->a->tenant->id);

        $this->assertSame([
            [$this->a->tenant->id, [$this->a->branch->id]],
            [$this->b->tenant->id, [$this->b->branch->id]],
            [$this->a->tenant->id, [$this->a->branch->id]],
        ], RecordTenantBranches::$seen);
    }

    public function test_job_cannot_be_dispatched_without_a_tenant(): void
    {
        $this->expectException(MissingTenantContext::class);

        RecordTenantBranches::dispatch();
    }

    public function test_job_context_does_not_leak_and_previous_context_is_restored(): void
    {
        app(TenantContext::class)->set($this->b->tenant);

        RecordTenantBranches::dispatch($this->a->tenant->id);

        $this->assertSame($this->a->tenant->id, RecordTenantBranches::$seen[0][0]);
        $this->assertSame($this->b->tenant->id, app(TenantContext::class)->id());
    }

    public function test_worker_clears_context_before_each_job(): void
    {
        app(TenantContext::class)->set($this->a->tenant);

        $job = \Mockery::mock(Job::class)->shouldIgnoreMissing();
        $job->shouldReceive('payload')->andReturn([]);

        // Inline (sync) jobs keep the caller's context; real workers start every job clean.
        Event::dispatch(new JobProcessing('sync', $job));
        $this->assertTrue(app(TenantContext::class)->has());

        Event::dispatch(new JobProcessing('database', $job));
        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_job_for_a_deleted_tenant_does_not_run_without_context(): void
    {
        $job = new RecordTenantBranches(999999);
        $middleware = $job->middleware()[0];

        $result = $middleware->handle($job, fn () => RecordTenantBranches::$seen[] = 'ran');

        $this->assertNull($result);
        $this->assertSame([], RecordTenantBranches::$seen);
    }
}

/** Test job: records the tenant in context and the branches it can see. */
class RecordTenantBranches implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    /** @var list<mixed> */
    public static array $seen = [];

    public function __construct(?int $tenantId = null)
    {
        $this->captureTenant($tenantId);
    }

    public function handle(TenantContext $context): void
    {
        self::$seen[] = [$context->id(), Branch::query()->pluck('id')->all()];
    }
}

<?php

namespace Tests\Feature\Restaurant;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Models\Restaurant\RestaurantTable;
use App\Models\Tenancy\Branch;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** SRS §07.3 restaurant tables: CRUD, unique numbers per branch, branch scope, tenant isolation. */
class TableManagementTest extends TestCase
{
    use RefreshDatabase;

    private TenantRegistrationResult $r;

    private Branch $main;

    private Branch $airport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->r = $this->registerTenant(['slug' => 'tables-test', 'plan' => 'business']);
        $this->main = $this->inTenant($this->r->tenant, fn () => Branch::query()->where('is_primary', true)->firstOrFail());
        $this->airport = $this->addBranch($this->r->tenant, 'Airport');
    }

    private function url(Branch $branch, string $path = ''): string
    {
        return $this->tenantUrl($this->r->tenant, 'branches/'.$branch->public_id.'/tables'.($path !== '' ? '/'.$path : ''));
    }

    private function tables(?Branch $branch = null)
    {
        return $this->inTenant($this->r->tenant, fn () => RestaurantTable::query()->when($branch, fn ($q) => $q->where('branch_id', $branch->id))->orderBy('id')->get());
    }

    public function test_owner_manages_tables(): void
    {
        $this->actingAs($this->r->owner)->get($this->url($this->main))->assertOk()->assertSee('No tables yet');

        $this->post($this->url($this->main), ['table_number' => ' 12 ', 'name' => 'Window booth', 'capacity' => 4])->assertRedirect()->assertSessionHasNoErrors();
        $table = $this->tables($this->main)->first();
        $this->assertSame(['12', 'Window booth', 4, 'active'], [$table->table_number, $table->name, $table->capacity, $table->status->value]);

        $this->get($this->url($this->main))->assertSee('Window booth');
        $this->get($this->url($this->main, $table->public_id.'/edit'))->assertOk();
        $this->put($this->url($this->main, $table->public_id), ['table_number' => '12A', 'name' => '', 'capacity' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($this->url($this->main, $table->public_id.'/status'), ['status' => 'inactive'])->assertRedirect();

        $table->refresh();
        $this->assertSame(['12A', null, null, 'inactive'], [$table->table_number, $table->name, $table->capacity, $table->status->value]);

        $this->delete($this->url($this->main, $table->public_id))->assertRedirect();
        $this->assertCount(0, $this->tables());
    }

    public function test_duplicate_table_numbers_are_blocked_within_a_branch_only(): void
    {
        $this->actingAs($this->r->owner)->post($this->url($this->main), ['table_number' => 'T4'])->assertSessionHasNoErrors();

        $this->post($this->url($this->main), ['table_number' => 'T4'])->assertSessionHasErrors('table_number');
        $this->post($this->url($this->main), ['table_number' => 't4'])->assertSessionHasErrors('table_number'); // case-insensitive
        $this->post($this->url($this->airport), ['table_number' => 'T4'])->assertSessionHasNoErrors();             // other branch: fine

        $this->post($this->url($this->main), ['table_number' => 'T5'])->assertSessionHasNoErrors();
        $t5 = $this->tables($this->main)->firstWhere('table_number', 'T5');
        $this->put($this->url($this->main, $t5->public_id), ['table_number' => 'T4'])->assertSessionHasErrors('table_number');

        $this->assertSame(['T4', 'T5'], $this->tables($this->main)->pluck('table_number')->all());

        // The database enforces it as well.
        $this->expectException(QueryException::class);
        DB::table('restaurant_tables')->insert(['tenant_id' => $this->r->tenant->id, 'branch_id' => $this->main->id, 'public_id' => (string) Str::ulid(), 'table_number' => 'T4', 'status' => 'active']);
    }

    public function test_tables_can_be_added_as_a_range(): void
    {
        $this->actingAs($this->r->owner)->post($this->url($this->main, 'range'), ['prefix' => 'T', 'from' => 1, 'to' => 20, 'range_capacity' => 4])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(20, $this->tables($this->main));
        $this->assertSame(4, $this->tables($this->main)->first()->capacity);

        // Overlapping range is refused as a whole.
        $this->post($this->url($this->main, 'range'), ['prefix' => 'T', 'from' => 18, 'to' => 25])->assertSessionHasErrors('from', null, 'range');
        $this->assertCount(20, $this->tables($this->main));

        $this->post($this->url($this->main, 'range'), ['from' => 1, 'to' => 500])->assertSessionHasErrors('from', null, 'range');
        $this->post($this->url($this->main, 'range'), ['from' => 5, 'to' => 2])->assertSessionHasErrors('to', null, 'range');
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->actingAs($this->r->owner);
        $this->post($this->url($this->main), ['table_number' => ''])->assertSessionHasErrors('table_number');
        $this->post($this->url($this->main), ['table_number' => str_repeat('9', 21)])->assertSessionHasErrors('table_number');
        $this->post($this->url($this->main), ['table_number' => '<b>1</b>'])->assertSessionHasErrors('table_number');
        $this->post($this->url($this->main), ['table_number' => '7', 'capacity' => 0])->assertSessionHasErrors('capacity');
        $this->post($this->url($this->main), ['table_number' => '7', 'capacity' => 101])->assertSessionHasErrors('capacity');
        $this->assertCount(0, $this->tables());
    }

    public function test_branch_scope_limits_employees_to_their_branches(): void
    {
        $this->inTenant($this->r->tenant, fn () => RestaurantTable::query()->forceCreate(['branch_id' => $this->airport->id, 'table_number' => 'A1', 'public_id' => (string) Str::ulid()]));
        $airportTable = $this->tables($this->airport)->first();
        $manager = $this->limitToBranches($this->addMember($this->r->tenant, 'manager'), [$this->main]);
        $branchManager = $this->limitToBranches($this->addMember($this->r->tenant, 'branch_manager'), [$this->main]);
        $waiter = $this->addMember($this->r->tenant, 'waiter');

        // Manager limited to Main: full control there, nothing at the Airport.
        $this->actingAs($manager->user)->get($this->url($this->main))->assertOk();
        $this->post($this->url($this->main), ['table_number' => 'M1'])->assertSessionHasNoErrors();
        $this->get($this->url($this->airport))->assertForbidden();
        $this->post($this->url($this->airport), ['table_number' => 'X1'])->assertForbidden();
        $this->put($this->url($this->airport, $airportTable->public_id), ['table_number' => 'X1'])->assertForbidden();
        $this->delete($this->url($this->airport, $airportTable->public_id))->assertForbidden();

        // Branch Manager (branches.view only): sees Main's tables read-only.
        $this->actingAs($branchManager->user)->get($this->url($this->main))->assertOk()->assertDontSee('Add a table');
        $this->post($this->url($this->main), ['table_number' => 'BM1'])->assertForbidden();
        $this->get($this->url($this->airport))->assertForbidden();

        // Waiter: no branch permission.
        $this->actingAs($waiter->user)->get($this->url($this->main))->assertForbidden();

        $this->assertSame(['M1'], $this->tables($this->main)->pluck('table_number')->all());
        $this->assertSame('A1', $airportTable->refresh()->table_number);
    }

    public function test_a_table_is_only_reachable_through_its_own_branch_and_restaurant(): void
    {
        $this->actingAs($this->r->owner)->post($this->url($this->airport), ['table_number' => 'A1']);
        $airportTable = $this->tables($this->airport)->first();

        $this->get($this->url($this->main, $airportTable->public_id.'/edit'))->assertNotFound();
        $this->delete($this->url($this->main, $airportTable->public_id))->assertNotFound();

        $other = $this->registerTenant(['slug' => 'other-tables']);
        $this->actingAs($other->owner)->get($this->tenantUrl($other->tenant, 'branches/'.$this->airport->public_id.'/tables'))->assertNotFound();
        $this->assertNotNull($airportTable->fresh());
    }

    public function test_a_branch_with_tables_cannot_be_deleted(): void
    {
        $this->actingAs($this->r->owner)->post($this->url($this->airport), ['table_number' => 'A1']);

        $this->delete($this->tenantUrl($this->r->tenant, 'branches/'.$this->airport->public_id))->assertRedirect()->assertSessionHas('error');
        $this->assertNotNull($this->airport->fresh());
    }
}

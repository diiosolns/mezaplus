<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\Restaurant\TableStatus;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Restaurant\RestaurantTable;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Restaurant\TableService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** SRS §07.3 restaurant tables, per branch (view: branches.view; manage: branches.update). */
class TableController extends Controller
{
    public function __construct(private readonly TableService $tables) {}

    public function index(Request $request, Tenant $tenant, Branch $branch): View
    {
        Gate::authorize('view', $branch);
        $search = trim((string) $request->query('q', ''));

        return view('tenant.tables.index', [
            'tenant' => $tenant,
            'branch' => $branch,
            'tables' => $branch->tables()
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('table_number', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('name', 'like', '%'.addcslashes($search, '%_\\').'%')))
                ->orderByRaw('CHAR_LENGTH(table_number)')->orderBy('table_number')
                ->paginate(50)->withQueryString(),
            'search' => $search,
            'canManage' => Gate::allows('update', $branch),
            'maxRange' => TableService::MAX_RANGE,
        ]);
    }

    public function store(Request $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);

        try {
            $this->tables->create($branch, $this->validated($request), $request->user());
        } catch (RestaurantRuleViolation $e) {
            throw ValidationException::withMessages([$e->field ?? 'table_number' => $e->getMessage()]);
        }

        return back()->with('status', __('Table added.'));
    }

    public function storeRange(Request $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $data = $request->validateWithBag('range', [
            'from' => ['required', 'integer', 'min:1', 'max:9999'],
            'to' => ['required', 'integer', 'gte:from', 'max:9999'],
            'prefix' => ['nullable', 'string', 'max:10', 'regex:/^[\pL\pN -]*$/u'],
            'range_capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        try {
            $count = $this->tables->createRange($branch, (int) $data['from'], (int) $data['to'], (string) ($data['prefix'] ?? ''), isset($data['range_capacity']) ? (int) $data['range_capacity'] : null, $request->user());
        } catch (RestaurantRuleViolation $e) {
            throw ValidationException::withMessages(['from' => $e->getMessage()])->errorBag('range');
        }

        return back()->with('status', __(':count tables added.', ['count' => $count]));
    }

    public function edit(Tenant $tenant, Branch $branch, RestaurantTable $table): View
    {
        Gate::authorize('update', $branch);

        return view('tenant.tables.edit', ['tenant' => $tenant, 'branch' => $branch, 'table' => $table]);
    }

    public function update(Request $request, Tenant $tenant, Branch $branch, RestaurantTable $table): RedirectResponse
    {
        Gate::authorize('update', $branch);

        try {
            $this->tables->update($table, $this->validated($request), $request->user());
        } catch (RestaurantRuleViolation $e) {
            throw ValidationException::withMessages([$e->field ?? 'table_number' => $e->getMessage()]);
        }

        return redirect()->route('tenant.branches.tables.index', ['tenant' => $tenant, 'branch' => $branch])->with('status', __('Table saved.'));
    }

    public function updateStatus(Request $request, Tenant $tenant, Branch $branch, RestaurantTable $table): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $status = TableStatus::from($request->validate(['status' => ['required', Rule::enum(TableStatus::class)]])['status']);
        $this->tables->setStatus($table, $status, $request->user());

        return back()->with('status', __('Table status updated.'));
    }

    public function destroy(Request $request, Tenant $tenant, Branch $branch, RestaurantTable $table): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $this->tables->delete($table, $request->user());

        return redirect()->route('tenant.branches.tables.index', ['tenant' => $tenant, 'branch' => $branch])->with('status', __('Table deleted.'));
    }

    /** @return array{table_number: string, name: ?string, capacity: ?int} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'table_number' => ['required', 'string', 'max:20', 'regex:/^[\pL\pN][\pL\pN .\/-]*$/u'],
            'name' => ['nullable', 'string', 'max:60'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], ['table_number.regex' => __('Use letters, numbers, spaces, dots, slashes and hyphens.')]);

        return ['table_number' => $data['table_number'], 'name' => $data['name'] ?? null, 'capacity' => isset($data['capacity']) ? (int) $data['capacity'] : null];
    }
}

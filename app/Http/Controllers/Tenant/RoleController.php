<?php

namespace App\Http\Controllers\Tenant;

use App\Exceptions\Access\RoleProtected;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreRoleRequest;
use App\Models\Access\Role;
use App\Models\Tenancy\Tenant;
use App\Services\Access\AccessAuthority;
use App\Services\Access\RoleService;
use App\Services\Access\TenantAccessService;
use App\Support\Access\PermissionCatalog;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** SRS §09.2 tenant.roles.* — system roles (read-only, cloneable) and custom roles. */
class RoleController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly RoleService $roles,
        private readonly AccessAuthority $authority,
        private readonly TenantAccessService $access,
    ) {}

    public function index(): View
    {
        Gate::authorize('viewAny', Role::class);
        $tenant = $this->context->tenantOrFail();

        $roles = Role::query()->forTenant($tenant->id)
            ->withCount('permissions')
            ->orderByDesc('is_system')->orderBy('name')->get();
        $usage = DB::table('membership_roles')->where('tenant_id', $tenant->id)
            ->selectRaw('role_id, count(*) as members')->groupBy('role_id')->pluck('members', 'role_id');

        return view('tenant.roles.index', [
            'tenant' => $tenant,
            'roles' => $roles,
            'usage' => $usage,
            'canManage' => Gate::allows('create', Role::class),
        ]);
    }

    public function show(Tenant $tenant, Role $role): View
    {
        Gate::authorize('view', $role);

        return view('tenant.roles.show', [
            'tenant' => $this->context->tenantOrFail(),
            'role' => $role,
            'granted' => $role->permissions()->pluck('code')->all(),
            'modules' => $this->modules(),
            'canEdit' => Gate::allows('update', $role),
            'canClone' => Gate::allows('create', Role::class),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Role::class);

        $source = null;
        if ($request->filled('from')) {
            $source = Role::query()->forTenant((int) $this->context->id())->where('public_id', (string) $request->query('from'))->first();
        }

        return view('tenant.roles.form', [
            'tenant' => $this->context->tenantOrFail(),
            'role' => null,
            'name' => $source !== null ? __(':name (copy)', ['name' => __($source->name)]) : '',
            'description' => $source?->description,
            'granted' => $source?->permissions()->pluck('code')->all() ?? [],
            'modules' => $this->modules(),
            'held' => $this->held($request),
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $role = $this->roles->create($request->validated('name'), $request->validated('description'), $request->validated('permissions'), $request->user());

        return redirect()->route('tenant.roles.show', ['tenant' => $this->context->tenantOrFail(), 'role' => $role])
            ->with('status', __('Role created.'));
    }

    public function edit(Request $request, Tenant $tenant, Role $role): View
    {
        Gate::authorize('update', $role);

        return view('tenant.roles.form', [
            'tenant' => $this->context->tenantOrFail(),
            'role' => $role,
            'name' => $role->name,
            'description' => $role->description,
            'granted' => $role->permissions()->pluck('code')->all(),
            'modules' => $this->modules(),
            'held' => $this->held($request),
        ]);
    }

    public function update(StoreRoleRequest $request, Tenant $tenant, Role $role): RedirectResponse
    {
        try {
            $this->roles->update($role, $request->validated('name'), $request->validated('description'), $request->validated('permissions'), $request->user());
        } catch (RoleProtected $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        return redirect()->route('tenant.roles.show', ['tenant' => $this->context->tenantOrFail(), 'role' => $role])
            ->with('status', __('Role updated.'));
    }

    public function destroy(Request $request, Tenant $tenant, Role $role): RedirectResponse
    {
        Gate::authorize('delete', $role);

        try {
            $this->roles->delete($role, $request->user());
        } catch (RoleProtected $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tenant.roles.index', $this->context->tenantOrFail())->with('status', __('Role deleted.'));
    }

    /** @return array<string, list<string>> module => permission codes */
    private function modules(): array
    {
        $out = [];
        foreach (PermissionCatalog::tenantPermissions() as $code => [, $module]) {
            $out[$module][] = $code;
        }

        return $out;
    }

    /** @return list<string> */
    private function held(Request $request): array
    {
        $actor = $this->access->membershipFor($request->user(), $this->context->tenantOrFail());

        return $actor !== null
            ? array_values(array_intersect($this->authority->permissionsOf($actor), PermissionCatalog::assignableTenantPermissions()))
            : [];
    }
}

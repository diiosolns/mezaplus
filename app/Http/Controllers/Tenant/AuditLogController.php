<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\Tenant;
use App\Services\Audit\AuditLogQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Restaurant audit log (SRS §09.2 audit-logs, ADR-0021 §17): this restaurant's entries only. */
class AuditLogController extends Controller
{
    public function index(Request $request, Tenant $tenant, AuditLogQuery $query): View
    {
        Gate::authorize('audit_logs.view');

        return view('audit.index', [
            'tenant' => $tenant,
            'logs' => $query->search($tenant->id, $request->only(['action', 'actor', 'from', 'to']), $tenant->timezone),
            'timezone' => $tenant->timezone,
            'layout' => 'layouts.tenant',
            'platform' => false,
        ]);
    }
}

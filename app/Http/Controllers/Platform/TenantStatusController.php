<?php

namespace App\Http\Controllers\Platform;

use App\Exceptions\Tenancy\InvalidTenantTransition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdateTenantStatusRequest;
use App\Models\Tenancy\Tenant;
use App\Services\Tenancy\TenantStatusService;
use Illuminate\Http\RedirectResponse;

/** SRS §09.1 PATCH /platform/tenants/{tenant}/status (approve, activate, suspend, archive). */
class TenantStatusController extends Controller
{
    public function update(UpdateTenantStatusRequest $request, Tenant $tenant, TenantStatusService $statuses): RedirectResponse
    {
        $from = $tenant->status;

        try {
            $statuses->transition($tenant, $request->targetStatus(), $request->user(), $request->validated('reason'));
        } catch (InvalidTenantTransition $e) {
            return back()->withErrors(['status' => __('This status change is not allowed (current status: :status).', [
                'status' => $e->from->label(),
            ])]);
        }

        return redirect()->route('platform.tenants.show', ['tenant' => $tenant->public_id])
            ->with('status', __('Status changed from :from to :to.', ['from' => $from->label(), 'to' => $tenant->status->label()]));
    }
}

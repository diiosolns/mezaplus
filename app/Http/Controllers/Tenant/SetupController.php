<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Restaurant\PublishReadinessService;
use Illuminate\View\View;

/** SRS §03 onboarding progress: what is done and what is still needed to publish. */
class SetupController extends Controller
{
    public function show(Tenant $tenant, PublishReadinessService $readiness): View
    {
        return view('tenant.setup', [
            'tenant' => $tenant,
            'readiness' => $readiness->check(),
            'primaryBranch' => Branch::query()->where('is_primary', true)->first(),
            'draftMenu' => Menu::query()->orderBy('id')->first(),
        ]);
    }
}

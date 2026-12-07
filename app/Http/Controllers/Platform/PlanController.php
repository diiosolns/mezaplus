<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Billing\SubscriptionPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** SRS §09.1 platform.plans.* — list, create and edit (SubscriptionPlanBuilder). */
class PlanController extends Controller
{
    public function index(): View
    {
        Gate::authorize('platform.plans.view');

        $counts = DB::table('tenant_subscriptions')->selectRaw('plan_id, count(*) as c')->groupBy('plan_id')->pluck('c', 'plan_id');

        return view('platform.plans.index', [
            'plans' => SubscriptionPlan::query()->with('prices')->orderBy('sort_order')->orderBy('id')->get(),
            'counts' => $counts,
            'canManage' => Gate::allows('platform.plans.manage'),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('platform.plans.manage');

        return view('platform.plans.form', ['plan' => null]);
    }

    public function edit(SubscriptionPlan $plan): View
    {
        Gate::authorize('platform.plans.view');

        return view('platform.plans.form', ['plan' => $plan]);
    }
}

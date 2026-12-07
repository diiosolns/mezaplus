<?php

namespace App\Http\Controllers\Tenant;

use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Restaurant\BranchHourException;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Restaurant\BranchHoursService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** SRS §07.3 branch hours and exceptions (branches.update, branch scope). */
class BranchHoursController extends Controller
{
    public function __construct(private readonly BranchHoursService $hours) {}

    public function edit(Tenant $tenant, Branch $branch): View
    {
        Gate::authorize('update', $branch);
        $now = CarbonImmutable::now($tenant->timezone);

        return view('tenant.branches.hours', [
            'tenant' => $tenant,
            'branch' => $branch,
            'week' => $this->hours->week($branch),
            'hasHours' => $this->hours->hasHours($branch),
            'exceptions' => $branch->hourExceptions()->whereDate('date', '>=', $now->subDays(7)->toDateString())->get(),
            'openNow' => $this->hours->isOpenAt($branch, $now),
            'localNow' => $now,
            'max' => BranchHoursService::MAX_PERIODS,
        ]);
    }

    public function update(Request $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $data = $request->validate([
            'days' => ['nullable', 'array:1,2,3,4,5,6,7'],
            'days.*' => ['array', 'max:'.BranchHoursService::MAX_PERIODS],
            'days.*.*' => ['array:opens,closes'],
            'days.*.*.opens' => ['nullable', 'string', 'max:8'],
            'days.*.*.closes' => ['nullable', 'string', 'max:8'],
            'open' => ['nullable', 'array:1,2,3,4,5,6,7'],
            'open.*' => ['boolean'],
        ]);

        $week = [];
        foreach (range(1, 7) as $day) {
            $week[$day] = [];
            if (! ($data['open'][$day] ?? false)) {
                continue;
            }
            foreach ($data['days'][$day] ?? [] as $period) {
                if (($period['opens'] ?? '') === '' && ($period['closes'] ?? '') === '') {
                    continue;
                }
                $week[$day][] = ['opens' => (string) ($period['opens'] ?? ''), 'closes' => (string) ($period['closes'] ?? '')];
            }
            if ($week[$day] === []) {
                throw ValidationException::withMessages(["hours.$day" => __('Add opening times for :day, or mark it closed.', ['day' => BranchHoursService::dayName($day)])]);
            }
        }

        try {
            $this->hours->replaceWeek($branch, $week, $request->user());
        } catch (RestaurantRuleViolation $e) {
            throw ValidationException::withMessages([$e->field ?? 'hours' => $e->getMessage()]);
        }

        return back()->with('status', __('Opening hours saved.'));
    }

    public function storeException(Request $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $data = $request->validateWithBag('exception', [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.CarbonImmutable::now($tenant->timezone)->toDateString(), 'before:'.CarbonImmutable::now($tenant->timezone)->addYears(2)->toDateString()],
            'closed' => ['required', 'boolean'],
            'opens' => ['nullable', 'required_if:closed,0', 'string', 'max:8'],
            'closes' => ['nullable', 'required_if:closed,0', 'string', 'max:8'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $this->hours->saveException($branch, ['date' => $data['date'], 'closed' => (bool) $data['closed'], 'opens' => $data['opens'] ?? null, 'closes' => $data['closes'] ?? null, 'note' => $data['note'] ?? null], $request->user());
        } catch (RestaurantRuleViolation $e) {
            throw ValidationException::withMessages([$e->field ?? 'date' => $e->getMessage()])->errorBag('exception');
        }

        return back()->with('status', __('Special hours saved.'));
    }

    public function destroyException(Request $request, Tenant $tenant, Branch $branch, BranchHourException $hourException): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $this->hours->deleteException($hourException, $request->user());

        return back()->with('status', __('Special hours removed.'));
    }
}

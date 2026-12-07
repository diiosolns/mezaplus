<?php

namespace App\Services\Restaurant;

use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Models\Restaurant\BranchHour;
use App\Models\Restaurant\BranchHourException;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SRS §07.3 operating hours (ADR-0015).
 *
 * Times are local wall-clock times in the restaurant's timezone (tenants.timezone). A period
 * whose closing time is at or before its opening time runs past midnight (22:00–02:00; 00:00–
 * 00:00 is open 24 hours). A day may have up to MAX_PERIODS periods that never overlap, also
 * across midnight and from Sunday into Monday. A date exception replaces that date's regular
 * periods, including what they would spill into the next day.
 */
class BranchHoursService
{
    public const MAX_PERIODS = 3;

    private const DAY = 1440;

    private const WEEK = 7 * self::DAY;

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {}

    /**
     * Replaces the branch's weekly hours. Days missing from $week, or given as [], are closed.
     *
     * @param  array<int, list<array{opens: string, closes: string}>>  $week  ISO day (1-7) => periods
     */
    public function replaceWeek(Branch $branch, array $week, User $actor): void
    {
        $periods = [];
        foreach ($week as $day => $dayPeriods) {
            $day = (int) $day;
            if ($day < 1 || $day > 7) {
                throw new RestaurantRuleViolation(__('Unknown day of the week.'), 'hours');
            }
            if (count($dayPeriods) > self::MAX_PERIODS) {
                throw new RestaurantRuleViolation(__('At most :count opening periods per day.', ['count' => self::MAX_PERIODS]), "hours.$day");
            }
            foreach ($dayPeriods as $period) {
                $periods[] = ['day' => $day, 'opens' => self::time($period['opens'], "hours.$day"), 'closes' => self::time($period['closes'], "hours.$day")];
            }
        }

        $this->assertNoOverlap($periods);

        DB::transaction(function () use ($branch, $periods, $actor): void {
            $locked = Branch::query()->whereKey($branch->id)->lockForUpdate()->firstOrFail();
            BranchHour::query()->where('branch_id', $locked->id)->delete();

            $openDays = array_unique(array_column($periods, 'day'));
            $now = now();
            $rows = [];
            foreach ($periods as $p) {
                $rows[] = ['tenant_id' => $locked->tenant_id, 'branch_id' => $locked->id, 'day_of_week' => $p['day'], 'opens_at' => $p['opens'], 'closes_at' => $p['closes'], 'is_closed' => false, 'created_at' => $now, 'updated_at' => $now];
            }
            foreach (array_diff(range(1, 7), $openDays) as $day) {
                $rows[] = ['tenant_id' => $locked->tenant_id, 'branch_id' => $locked->id, 'day_of_week' => $day, 'opens_at' => null, 'closes_at' => null, 'is_closed' => true, 'created_at' => $now, 'updated_at' => $now];
            }
            BranchHour::query()->insert($rows);

            $this->audit->record('branch.hours_updated', $locked, ['periods' => count($periods), 'open_days' => count($openDays)], actor: $actor);
        });
    }

    /**
     * Creates or replaces the exception for one local date.
     *
     * @param  array{date: string, closed: bool, opens?: ?string, closes?: ?string, note?: ?string}  $data
     */
    public function saveException(Branch $branch, array $data, User $actor): BranchHourException
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $data['date']);
        if ($date === false || $date->format('Y-m-d') !== $data['date']) {
            throw new RestaurantRuleViolation(__('Enter a valid date.'), 'date');
        }

        $closed = (bool) $data['closed'];
        $opens = $closed ? null : self::time((string) ($data['opens'] ?? ''), 'opens');
        $closes = $closed ? null : self::time((string) ($data['closes'] ?? ''), 'closes');
        $note = ($n = trim((string) ($data['note'] ?? ''))) === '' ? null : $n;

        try {
            return DB::transaction(function () use ($branch, $date, $closed, $opens, $closes, $note, $actor): BranchHourException {
                $locked = Branch::query()->whereKey($branch->id)->lockForUpdate()->firstOrFail();
                $exception = BranchHourException::query()->where('branch_id', $locked->id)->whereDate('date', $date->toDateString())->first()
                    ?? new BranchHourException;
                $exception->forceFill(['branch_id' => $locked->id, 'date' => $date->toDateString(), 'is_closed' => $closed, 'opens_at' => $opens, 'closes_at' => $closes, 'note' => $note])->save();

                $this->audit->record('branch.hours_exception_saved', $locked, ['date' => $date->toDateString(), 'closed' => $closed], actor: $actor);

                return $exception;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RestaurantRuleViolation(__('This date already has special hours.'), 'date');
        }
    }

    public function deleteException(BranchHourException $exception, User $actor): void
    {
        DB::transaction(function () use ($exception, $actor): void {
            $this->audit->record('branch.hours_exception_deleted', Branch::query()->findOrFail($exception->branch_id), ['date' => $exception->date->toDateString()], actor: $actor);
            $exception->delete();
        });
    }

    public function hasHours(Branch $branch): bool
    {
        return BranchHour::query()->where('branch_id', $branch->id)->exists();
    }

    /**
     * Weekly periods for the editor and display.
     *
     * @return array<int, list<array{opens: string, closes: string}>> ISO day => periods (empty = closed)
     */
    public function week(Branch $branch): array
    {
        $week = array_fill_keys(range(1, 7), []);

        foreach (BranchHour::query()->where('branch_id', $branch->id)->where('is_closed', false)->orderBy('day_of_week')->orderBy('opens_at')->get() as $row) {
            $week[$row->day_of_week][] = ['opens' => substr((string) $row->opens_at, 0, 5), 'closes' => substr((string) $row->closes_at, 0, 5)];
        }

        return $week;
    }

    /**
     * Periods that START on a local date (exception first, else the weekday), as absolute
     * times in the restaurant's timezone. An overnight period ends on the next date.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function periodsOn(Branch $branch, CarbonImmutable $localDate): array
    {
        $tz = $this->timezone($branch);
        $date = $localDate->format('Y-m-d');

        $exception = BranchHourException::query()->where('branch_id', $branch->id)->whereDate('date', $date)->first();
        if ($exception !== null) {
            $raw = $exception->is_closed ? [] : [['opens' => (string) $exception->opens_at, 'closes' => (string) $exception->closes_at]];
        } else {
            $raw = BranchHour::query()->where('branch_id', $branch->id)->where('day_of_week', (int) $localDate->isoWeekday())
                ->where('is_closed', false)->orderBy('opens_at')->get()
                ->map(fn (BranchHour $h): array => ['opens' => (string) $h->opens_at, 'closes' => (string) $h->closes_at])->all();
        }

        $periods = [];
        foreach ($raw as $p) {
            $start = CarbonImmutable::parse($date.' '.$p['opens'], $tz);
            $endDate = self::minutes($p['closes']) <= self::minutes($p['opens']) ? $localDate->addDay()->format('Y-m-d') : $date;
            $periods[] = [$start, CarbonImmutable::parse($endDate.' '.$p['closes'], $tz)];
        }

        return $periods;
    }

    /** Open at that moment? Checks periods starting today and yesterday's overnight periods. */
    public function isOpenAt(Branch $branch, CarbonInterface $moment): bool
    {
        $local = CarbonImmutable::instance($moment)->setTimezone($this->timezone($branch));
        $today = $local->startOfDay();

        foreach ([$today->subDay(), $today] as $date) {
            foreach ($this->periodsOn($branch, $date) as [$start, $end]) {
                if ($local->greaterThanOrEqualTo($start) && $local->lessThan($end)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function timezone(Branch $branch): string
    {
        $tenant = $this->context->tenant();

        return $tenant !== null && $tenant->id === $branch->tenant_id
            ? $tenant->timezone
            : (string) DB::table('tenants')->where('id', $branch->tenant_id)->value('timezone');
    }

    /** "HH:MM" (or "HH:MM:SS" from the database) → "HH:MM:00"; anything else is refused. */
    public static function time(string $value, string $field): string
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', trim($value), $m) !== 1) {
            throw new RestaurantRuleViolation(__('Enter times as HH:MM (24-hour clock).'), $field);
        }

        return $m[1].':'.$m[2].':00';
    }

    private static function minutes(string $time): int
    {
        return ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
    }

    /** Length in minutes: closes <= opens runs past midnight (equal = 24 hours). */
    private static function length(string $opens, string $closes): int
    {
        $diff = self::minutes($closes) - self::minutes($opens);

        return $diff > 0 ? $diff : $diff + self::DAY;
    }

    /**
     * Periods as minute ranges on a circular week; any two that intersect are refused.
     *
     * @param  list<array{day: int, opens: string, closes: string}>  $periods
     */
    private function assertNoOverlap(array $periods): void
    {
        $ranges = array_map(function (array $p): array {
            $start = ($p['day'] - 1) * self::DAY + self::minutes($p['opens']);

            return [$start, $start + self::length($p['opens'], $p['closes']), $p['day']];
        }, $periods);

        foreach ($ranges as $i => [$aStart, $aEnd, $day]) {
            foreach ($ranges as $j => [$bStart, $bEnd]) {
                if ($j <= $i) {
                    continue;
                }
                foreach ([-self::WEEK, 0, self::WEEK] as $shift) {
                    if ($aStart < $bEnd + $shift && $bStart + $shift < $aEnd) {
                        throw new RestaurantRuleViolation(__('Opening periods overlap. Check :day.', ['day' => self::dayName($day)]), "hours.$day");
                    }
                }
            }
        }
    }

    public static function dayName(int $isoDay): string
    {
        return match ($isoDay) {
            1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'),
            5 => __('Friday'), 6 => __('Saturday'), default => __('Sunday'),
        };
    }
}

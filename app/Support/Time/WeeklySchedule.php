<?php

namespace App\Support\Time;

use App\Exceptions\Menu\MenuRuleViolation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Weekly time windows in a restaurant's local time (ADR-0016, same rules as branch hours in
 * ADR-0015): ISO days 1-7, "HH:MM" times, end <= start runs past midnight (equal = 24 h), no
 * overlaps on the circular week. Used for menu schedules; answers "active at" and "next
 * boundary" so caches can expire exactly when a menu starts or stops.
 */
final class WeeklySchedule
{
    private const DAY = 1440;

    private const WEEK = 7 * self::DAY;

    /**
     * @param  list<array{day: int, starts: string, ends: string}>  $periods  starts/ends "HH:MM:SS"
     */
    private function __construct(private readonly array $periods) {}

    /** @param  list<array{day: int, starts: string, ends: string}>  $periods */
    public static function of(array $periods): self
    {
        return new self($periods);
    }

    /**
     * Validates editor input and returns normalised periods.
     *
     * @param  array<int|string, list<array{starts?: ?string, ends?: ?string}>>  $week  ISO day => periods
     * @return list<array{day: int, starts: string, ends: string}>
     */
    public static function normalise(array $week, int $maxPerDay, string $field = 'schedule'): array
    {
        $periods = [];
        foreach ($week as $day => $dayPeriods) {
            $day = (int) $day;
            if ($day < 1 || $day > 7) {
                throw new MenuRuleViolation(__('Unknown day of the week.'), $field);
            }
            if (count($dayPeriods) > $maxPerDay) {
                throw new MenuRuleViolation(__('At most :count time windows per day.', ['count' => $maxPerDay]), "$field.$day");
            }
            foreach ($dayPeriods as $period) {
                $periods[] = [
                    'day' => $day,
                    'starts' => self::time((string) ($period['starts'] ?? ''), "$field.$day"),
                    'ends' => self::time((string) ($period['ends'] ?? ''), "$field.$day"),
                ];
            }
        }

        self::assertNoOverlap($periods, $field);
        usort($periods, fn (array $a, array $b): int => [$a['day'], $a['starts']] <=> [$b['day'], $b['starts']]);

        return $periods;
    }

    public function isEmpty(): bool
    {
        return $this->periods === [];
    }

    /** Active at that local moment? No periods means always active. */
    public function isActiveAt(CarbonInterface $local): bool
    {
        if ($this->isEmpty()) {
            return true;
        }

        $minute = self::weekMinute($local);
        foreach ($this->ranges() as [$start, $end]) {
            foreach ([-self::WEEK, 0] as $shift) {
                if ($minute >= $start + $shift && $minute < $end + $shift) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The next moment after $local when the active state can change (a window starts or
     * ends), or null when there are no windows (always active).
     */
    public function nextBoundary(CarbonInterface $local): ?CarbonImmutable
    {
        if ($this->isEmpty()) {
            return null;
        }

        $local = CarbonImmutable::instance($local)->startOfMinute();
        $minute = self::weekMinute($local);
        $best = null;
        foreach ($this->ranges() as [$start, $end]) {
            foreach ([$start, $end] as $edge) {
                foreach ([-self::WEEK, 0, self::WEEK, 2 * self::WEEK] as $shift) {
                    $delta = $edge + $shift - $minute;
                    if ($delta > 0 && ($best === null || $delta < $best)) {
                        $best = $delta;
                    }
                }
            }
        }

        return $best === null ? null : $local->addMinutes($best);
    }

    /** @return list<array{0: int, 1: int}> minute ranges on the week, end may pass the week end */
    private function ranges(): array
    {
        return array_map(function (array $p): array {
            $start = ($p['day'] - 1) * self::DAY + self::minutes($p['starts']);

            return [$start, $start + self::length($p['starts'], $p['ends'])];
        }, $this->periods);
    }

    private static function weekMinute(CarbonInterface $local): int
    {
        return ($local->isoWeekday() - 1) * self::DAY + $local->hour * 60 + $local->minute;
    }

    /** "HH:MM" (or "HH:MM:SS" from the database) → "HH:MM:00". */
    public static function time(string $value, string $field): string
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', trim($value), $m) !== 1) {
            throw new MenuRuleViolation(__('Enter times as HH:MM (24-hour clock).'), $field);
        }

        return $m[1].':'.$m[2].':00';
    }

    private static function minutes(string $time): int
    {
        return ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
    }

    private static function length(string $starts, string $ends): int
    {
        $diff = self::minutes($ends) - self::minutes($starts);

        return $diff > 0 ? $diff : $diff + self::DAY;
    }

    /** @param  list<array{day: int, starts: string, ends: string}>  $periods */
    private static function assertNoOverlap(array $periods, string $field): void
    {
        $ranges = array_map(function (array $p): array {
            $start = ($p['day'] - 1) * self::DAY + self::minutes($p['starts']);

            return [$start, $start + self::length($p['starts'], $p['ends']), $p['day']];
        }, $periods);

        foreach ($ranges as $i => [$aStart, $aEnd, $day]) {
            foreach ($ranges as $j => [$bStart, $bEnd]) {
                if ($j <= $i) {
                    continue;
                }
                foreach ([-self::WEEK, 0, self::WEEK] as $shift) {
                    if ($aStart < $bEnd + $shift && $bStart + $shift < $aEnd) {
                        throw new MenuRuleViolation(__('Time windows overlap. Check :day.', ['day' => self::dayName($day)]), "$field.$day");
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

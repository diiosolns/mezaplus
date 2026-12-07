<?php

namespace Tests\Unit\Support;

use App\Exceptions\Menu\MenuRuleViolation;
use App\Support\Time\WeeklySchedule;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Weekly windows for menu schedules (ADR-0016): ISO days, overnight, wrap-around, boundaries. */
class WeeklyScheduleTest extends TestCase
{
    private function at(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'Africa/Dar_es_Salaam');
    }

    public function test_empty_schedule_is_always_active_with_no_boundary(): void
    {
        $s = WeeklySchedule::of([]);
        $this->assertTrue($s->isEmpty());
        $this->assertTrue($s->isActiveAt($this->at('2026-12-14 03:00')));
        $this->assertNull($s->nextBoundary($this->at('2026-12-14 03:00')));
    }

    public function test_windows_including_overnight_and_sunday_to_monday(): void
    {
        $s = WeeklySchedule::of(WeeklySchedule::normalise([
            1 => [['starts' => '06:00', 'ends' => '10:30']],
            7 => [['starts' => '22:00', 'ends' => '01:00']],
        ], 3));

        // 2026-12-14 is a Monday, 2026-12-20 a Sunday.
        $this->assertFalse($s->isActiveAt($this->at('2026-12-14 05:59')));
        $this->assertTrue($s->isActiveAt($this->at('2026-12-14 06:00')));
        $this->assertTrue($s->isActiveAt($this->at('2026-12-14 10:29')));
        $this->assertFalse($s->isActiveAt($this->at('2026-12-14 10:30')), 'end is exclusive');
        $this->assertTrue($s->isActiveAt($this->at('2026-12-20 23:00')));
        $this->assertTrue($s->isActiveAt($this->at('2026-12-21 00:30')), 'Sunday night runs into Monday');
        $this->assertFalse($s->isActiveAt($this->at('2026-12-21 01:00')));

        $this->assertEquals($this->at('2026-12-14 06:00'), $s->nextBoundary($this->at('2026-12-14 05:00')));
        $this->assertEquals($this->at('2026-12-14 10:30'), $s->nextBoundary($this->at('2026-12-14 06:00')));
        $this->assertEquals($this->at('2026-12-20 22:00'), $s->nextBoundary($this->at('2026-12-14 11:00')));
        $this->assertEquals($this->at('2026-12-21 01:00'), $s->nextBoundary($this->at('2026-12-20 23:59')));
    }

    public function test_equal_start_and_end_means_the_whole_day(): void
    {
        $s = WeeklySchedule::of(WeeklySchedule::normalise([3 => [['starts' => '00:00', 'ends' => '00:00']]], 3));
        $this->assertTrue($s->isActiveAt($this->at('2026-12-16 00:00')));
        $this->assertTrue($s->isActiveAt($this->at('2026-12-16 23:59')));
        $this->assertFalse($s->isActiveAt($this->at('2026-12-17 00:00')));
    }

    public function test_invalid_input_is_refused(): void
    {
        foreach ([
            [8 => [['starts' => '10:00', 'ends' => '11:00']]],
            [1 => [['starts' => '9:00', 'ends' => '11:00']]],
            [1 => [['starts' => '10:00', 'ends' => '12:00'], ['starts' => '11:59', 'ends' => '13:00']]],
            [7 => [['starts' => '23:00', 'ends' => '02:00']], 1 => [['starts' => '01:00', 'ends' => '03:00']]],
            [1 => array_fill(0, 4, ['starts' => '10:00', 'ends' => '11:00'])],
        ] as $week) {
            try {
                WeeklySchedule::normalise($week, 3);
                $this->fail('accepted '.json_encode($week));
            } catch (MenuRuleViolation) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('09:05:00', WeeklySchedule::time('09:05', 'x'));
        $this->assertSame('09:05:00', WeeklySchedule::time('09:05:00', 'x'));
    }
}

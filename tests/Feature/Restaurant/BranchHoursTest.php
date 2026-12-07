<?php

namespace Tests\Feature\Restaurant;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Models\Restaurant\BranchHour;
use App\Models\Restaurant\BranchHourException;
use App\Models\Tenancy\Branch;
use App\Services\Restaurant\BranchHoursService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SRS §07.3 hours (ADR-0015): local wall-clock times in the restaurant's timezone, periods
 * past midnight (also Sunday into Monday), several periods a day, no overlaps, and date
 * exceptions replacing that date's hours including what they would spill into the next day.
 * 2026-12-11 is a Friday; Africa/Dar_es_Salaam is UTC+3.
 */
class BranchHoursTest extends TestCase
{
    use RefreshDatabase;

    private TenantRegistrationResult $r;

    private Branch $branch;

    private BranchHoursService $hours;

    protected function setUp(): void
    {
        parent::setUp();
        $this->r = $this->registerTenant(['slug' => 'hours-test']);
        $this->branch = $this->inTenant($this->r->tenant, fn () => Branch::query()->where('is_primary', true)->firstOrFail());
        $this->hours = app(BranchHoursService::class);
    }

    private function setWeek(array $week): void
    {
        $this->inTenant($this->r->tenant, fn () => $this->hours->replaceWeek($this->branch, $week, $this->r->owner));
    }

    /** Open at a local Dar es Salaam time? */
    private function openAt(string $local): bool
    {
        return $this->inTenant($this->r->tenant, fn () => $this->hours->isOpenAt($this->branch, CarbonImmutable::parse($local, 'Africa/Dar_es_Salaam')));
    }

    public function test_regular_and_split_hours(): void
    {
        $this->setWeek([1 => [['opens' => '08:00', 'closes' => '11:00'], ['opens' => '12:00', 'closes' => '22:00']], 5 => [['opens' => '08:00', 'closes' => '22:00']]]);

        $this->assertTrue($this->openAt('2026-12-07 08:00'));   // Monday, opening minute included
        $this->assertFalse($this->openAt('2026-12-07 11:30'));  // between the two periods
        $this->assertTrue($this->openAt('2026-12-07 21:59'));
        $this->assertFalse($this->openAt('2026-12-07 22:00'));  // closing minute excluded
        $this->assertFalse($this->openAt('2026-12-08 12:00'));  // Tuesday closed

        // Every day is stored: open days as periods, the others as closed rows.
        $rows = $this->inTenant($this->r->tenant, fn () => BranchHour::query()->where('branch_id', $this->branch->id)->get());
        $this->assertSame(3 + 5, $rows->count());
        $this->assertSame(5, $rows->where('is_closed', true)->count());
        $this->assertSame([['opens' => '08:00', 'closes' => '22:00']], $this->inTenant($this->r->tenant, fn () => $this->hours->week($this->branch))[5]);
    }

    public function test_overnight_periods_run_past_midnight_including_sunday_into_monday(): void
    {
        $this->setWeek([5 => [['opens' => '18:00', 'closes' => '02:00']], 7 => [['opens' => '20:00', 'closes' => '03:00']]]);

        $this->assertTrue($this->openAt('2026-12-11 23:30'));   // Friday night
        $this->assertTrue($this->openAt('2026-12-12 01:59'));   // Saturday early morning, from Friday
        $this->assertFalse($this->openAt('2026-12-12 02:00'));
        $this->assertFalse($this->openAt('2026-12-12 20:00'));  // Saturday itself closed
        $this->assertTrue($this->openAt('2026-12-14 02:30'));   // Monday 02:30, from Sunday
        $this->assertFalse($this->openAt('2026-12-14 03:00'));
    }

    public function test_equal_times_mean_open_24_hours(): void
    {
        $this->setWeek([3 => [['opens' => '00:00', 'closes' => '00:00']]]);

        $this->assertTrue($this->openAt('2026-12-09 00:00'));
        $this->assertTrue($this->openAt('2026-12-09 23:59'));
        $this->assertFalse($this->openAt('2026-12-10 00:00'));
    }

    public function test_the_restaurant_timezone_decides(): void
    {
        $this->setWeek([5 => [['opens' => '22:00', 'closes' => '23:00']]]);
        $utc = CarbonImmutable::parse('2026-12-11 19:30', 'UTC'); // 22:30 in Dar es Salaam

        $this->assertTrue($this->inTenant($this->r->tenant, fn () => $this->hours->isOpenAt($this->branch, $utc)));

        $this->r->tenant->forceFill(['timezone' => 'UTC'])->save();
        $this->assertFalse($this->inTenant($this->r->tenant->refresh(), fn () => $this->hours->isOpenAt($this->branch, $utc)), '19:30 in UTC is before opening');
        $this->assertTrue($this->inTenant($this->r->tenant, fn () => $this->hours->isOpenAt($this->branch, $utc->setTime(22, 15))));
    }

    /** @return array<string, array{0: array<int, list<array{opens: string, closes: string}>>}> */
    public static function invalidWeeks(): array
    {
        return [
            'overlap on one day' => [[1 => [['opens' => '08:00', 'closes' => '12:00'], ['opens' => '11:00', 'closes' => '15:00']]]],
            'overnight into next day opening' => [[1 => [['opens' => '20:00', 'closes' => '03:00']], 2 => [['opens' => '02:00', 'closes' => '10:00']]]],
            'sunday night into monday morning' => [[7 => [['opens' => '22:00', 'closes' => '06:00']], 1 => [['opens' => '05:00', 'closes' => '12:00']]]],
            'bad time' => [[1 => [['opens' => '8am', 'closes' => '17:00']]]],
            'hour 24' => [[1 => [['opens' => '08:00', 'closes' => '24:00']]]],
            'too many periods' => [[1 => [['opens' => '06:00', 'closes' => '07:00'], ['opens' => '08:00', 'closes' => '09:00'], ['opens' => '10:00', 'closes' => '11:00'], ['opens' => '12:00', 'closes' => '13:00']]]],
            'unknown day' => [[8 => [['opens' => '08:00', 'closes' => '09:00']]]],
        ];
    }

    #[DataProvider('invalidWeeks')]
    public function test_invalid_weeks_are_refused_and_change_nothing(array $week): void
    {
        $this->setWeek([1 => [['opens' => '09:00', 'closes' => '17:00']]]);

        try {
            $this->setWeek($week);
            $this->fail('accepted an invalid week');
        } catch (RestaurantRuleViolation) {
        }

        $this->assertSame([['opens' => '09:00', 'closes' => '17:00']], $this->inTenant($this->r->tenant, fn () => $this->hours->week($this->branch))[1]);
    }

    public function test_exceptions_replace_the_day_and_its_overnight_spill(): void
    {
        $this->setWeek([5 => [['opens' => '18:00', 'closes' => '02:00']], 6 => [['opens' => '10:00', 'closes' => '16:00']]]);
        $save = fn (array $data) => $this->inTenant($this->r->tenant, fn () => $this->hours->saveException($this->branch, $data, $this->r->owner));

        // Friday closed: neither Friday night nor its spill into Saturday morning.
        $save(['date' => '2026-12-11', 'closed' => true, 'note' => 'Staff party']);
        $this->assertFalse($this->openAt('2026-12-11 20:00'));
        $this->assertFalse($this->openAt('2026-12-12 01:00'));
        $this->assertTrue($this->openAt('2026-12-12 11:00'), 'Saturday keeps its regular hours');

        // Replaced by special late hours on the same date (one exception per date).
        $save(['date' => '2026-12-11', 'closed' => false, 'opens' => '20:00', 'closes' => '04:00']);
        $this->assertTrue($this->openAt('2026-12-12 03:30'));
        $this->assertSame(1, $this->inTenant($this->r->tenant, fn () => BranchHourException::query()->count()));

        // Saturday closed: Friday's spill into Saturday still applies.
        $save(['date' => '2026-12-12', 'closed' => true]);
        $this->assertTrue($this->openAt('2026-12-12 03:30'));
        $this->assertFalse($this->openAt('2026-12-12 11:00'));
    }

    public function test_hours_form_over_http(): void
    {
        $url = $this->tenantUrl($this->r->tenant, 'branches/'.$this->branch->public_id.'/hours');
        $this->actingAs($this->r->owner)->get($url)->assertOk()->assertSee('Weekly hours')->assertSee('Opening hours not set');

        $this->put($url, [
            'open' => [1 => '1', 2 => '0', 5 => '1'],
            'days' => [1 => [['opens' => '08:00', 'closes' => '17:00'], ['opens' => '', 'closes' => '']], 5 => [['opens' => '18:00', 'closes' => '02:00']]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($this->openAt('2026-12-12 01:00'));

        $this->put($url, ['open' => [3 => '1'], 'days' => [3 => [['opens' => '', 'closes' => '']]]])->assertSessionHasErrors('hours.3');
        $this->put($url, ['open' => [1 => '1'], 'days' => [1 => [['opens' => '08:00', 'closes' => '12:00'], ['opens' => '11:00', 'closes' => '13:00']]]])->assertSessionHasErrors('hours.1');

        $this->post($url = $this->tenantUrl($this->r->tenant, 'branches/'.$this->branch->public_id.'/hour-exceptions'), ['date' => '2020-01-01', 'closed' => '1'])
            ->assertSessionHasErrors('date', null, 'exception');
        $date = now('Africa/Dar_es_Salaam')->addDays(3)->toDateString();
        $this->post($url, ['date' => $date, 'closed' => '0', 'opens' => '10:00', 'closes' => '14:00', 'note' => 'Eid'])->assertSessionHasNoErrors();

        $exception = $this->inTenant($this->r->tenant, fn () => BranchHourException::query()->firstOrFail());
        $this->delete($url.'/'.$exception->public_id)->assertRedirect();
        $this->assertSame(0, $this->inTenant($this->r->tenant, fn () => BranchHourException::query()->count()));
    }

    public function test_branch_scope_applies_to_hours(): void
    {
        $other = $this->addBranch($this->r->tenant, 'Airport');
        $manager = $this->limitToBranches($this->addMember($this->r->tenant, 'manager'), [$this->branch]);
        $waiter = $this->addMember($this->r->tenant, 'waiter');

        $this->actingAs($manager->user)->get($this->tenantUrl($this->r->tenant, 'branches/'.$this->branch->public_id.'/hours'))->assertOk();
        $this->actingAs($manager->user)->get($this->tenantUrl($this->r->tenant, 'branches/'.$other->public_id.'/hours'))->assertForbidden();
        $this->actingAs($manager->user)->put($this->tenantUrl($this->r->tenant, 'branches/'.$other->public_id.'/hours'), ['open' => [1 => '1'], 'days' => [1 => [['opens' => '08:00', 'closes' => '17:00']]]])->assertForbidden();
        $this->actingAs($waiter->user)->get($this->tenantUrl($this->r->tenant, 'branches/'.$this->branch->public_id.'/hours'))->assertForbidden();

        // An exception of another branch cannot be deleted through this branch's URL.
        $exception = $this->inTenant($this->r->tenant, fn () => $this->hours->saveException($other, ['date' => now()->addDays(2)->toDateString(), 'closed' => true], $this->r->owner));
        $this->actingAs($this->r->owner)->delete($this->tenantUrl($this->r->tenant, 'branches/'.$this->branch->public_id.'/hour-exceptions/'.$exception->public_id))->assertNotFound();
    }

    public function test_hours_of_another_restaurant_are_not_reachable(): void
    {
        $b = $this->registerTenant(['slug' => 'other-hours']);
        $foreign = $this->inTenant($b->tenant, fn () => Branch::query()->firstOrFail());

        $this->actingAs($this->r->owner)->get($this->tenantUrl($this->r->tenant, 'branches/'.$foreign->public_id.'/hours'))->assertNotFound();
    }
}

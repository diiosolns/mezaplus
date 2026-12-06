<?php

namespace Tests\Unit;

use App\Support\DisplayTime;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DisplayTimeTest extends TestCase
{
    public function test_converts_utc_to_dar_es_salaam_without_mutating_source(): void
    {
        $utc = Carbon::parse('2026-12-06 21:30:00', 'UTC');

        $this->assertSame('Africa/Dar_es_Salaam', DisplayTime::timezone());
        $this->assertSame('07 Dec 2026, 00:30', DisplayTime::format($utc));
        $this->assertSame('UTC', $utc->getTimezone()->getName());
    }

    public function test_null_renders_empty_string(): void
    {
        $this->assertSame('', DisplayTime::format(null));
    }

    public function test_application_default_timezone_is_utc_and_currency_tzs(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('TZS', config('restaurant.default_currency'));
        $this->assertSame('Africa/Dar_es_Salaam', config('restaurant.default_timezone'));
    }
}

<?php

namespace Tests\Unit;

use App\DTOs\Platform\ContactDetails;
use App\Services\Platform\PlatformSettingsService;
use PHPUnit\Framework\TestCase;

class ContactDetailsTest extends TestCase
{
    public function test_tanzanian_number_formats(): void
    {
        $c = new ContactDetails('+255752194092', 'support@mezaplus.nizybit.pw');

        $this->assertSame('255752194092', $c->phoneDigits());
        $this->assertSame('+255 752 194 092', $c->phoneDisplay());
        $this->assertSame('https://wa.me/255752194092', $c->whatsappUrl());
    }

    public function test_phone_normalisation(): void
    {
        $this->assertSame('+255752194092', PlatformSettingsService::normalisePhone('255 752 19 40 92'));
    }
}

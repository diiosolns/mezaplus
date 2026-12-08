<?php

namespace Tests\Unit;

use App\Enums\Customer\VerificationChannel;
use App\Support\Customer\ContactIdentity;
use App\Support\Customer\ContactMask;
use App\Support\Receipt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Phase 09 contact normalisation, blind index and masking (ADR-0019 §6). */
class ContactIdentityTest extends TestCase
{
    /** @return array<string, array{mixed, ?string}> */
    public static function phones(): array
    {
        return [
            'local' => ['0712 345 678', '+255712345678'],
            'dashes' => ['0712-345-678', '+255712345678'],
            'country' => ['255 754 000 111', '+255754000111'],
            'plus' => ['+255 612 000 111', '+255612000111'],
            '00 prefix' => ['00255712345678', '+255712345678'],
            'nine digits' => ['712345678', '+255712345678'],
            'kenya' => ['+254 712 345 678', '+254712345678'],
            'tz landline' => ['0222 123 456', null],
            'tz too short' => ['+25571234567', null],
            'letters' => ['07l2345678', null],
            'empty' => ['', null],
            'array' => [['0712345678'], null],
            'too long' => [str_repeat('1', 31), null],
        ];
    }

    #[DataProvider('phones')]
    public function test_phone_numbers_are_normalised_to_e164(mixed $input, ?string $expected): void
    {
        $this->assertSame($expected, ContactIdentity::phone($input)?->value);
    }

    public function test_emails_are_trimmed_and_lower_cased(): void
    {
        $this->assertSame('amina@example.com', ContactIdentity::email('  Amina@Example.COM ')->value);
        $this->assertNull(ContactIdentity::email('not-an-email'));
        $this->assertNull(ContactIdentity::email(null));
        $this->assertNull(ContactIdentity::email(str_repeat('a', 250).'@x.com'));
        $this->assertSame(VerificationChannel::Email, ContactIdentity::for(VerificationChannel::Email, 'a@b.co')->channel);
    }

    public function test_the_blind_index_depends_on_restaurant_channel_and_key(): void
    {
        $email = ContactIdentity::email('a@example.com');
        $this->assertSame(64, strlen($email->hash(1)));
        $this->assertSame($email->hash(1), ContactIdentity::email('A@EXAMPLE.com')->hash(1));
        $this->assertNotSame($email->hash(1), $email->hash(2));
        $this->assertNotSame(ContactIdentity::hashOf(1, VerificationChannel::Email, 'x'), ContactIdentity::hashOf(1, VerificationChannel::Sms, 'x'));
        $this->assertNotSame(hash('sha256', 'a@example.com'), $email->hash(1));
        $before = $email->hash(1);
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->assertNotSame($before, $email->hash(1));
    }

    public function test_masks_keep_only_a_hint(): void
    {
        $this->assertSame('+2557•••••678', ContactMask::phone('+255712345678'));
        $this->assertSame('a•••@example.com', ContactMask::email('amina@example.com'));
        $this->assertSame('+2557•••••678', ContactIdentity::phone('0712345678')->masked());
    }

    public function test_receipts_are_normalised_for_comparison(): void
    {
        $this->assertSame(['INV 55', 'INV55'], Receipt::normalise(' INV  55 '));
        $this->assertSame(Receipt::normalise('inv-55')[1], Receipt::normalise('INV 55')[1]);
        $this->assertNull(Receipt::normalise(''));
        $this->assertNull(Receipt::normalise('<script>'));
    }
}

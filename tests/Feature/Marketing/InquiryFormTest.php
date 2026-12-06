<?php

namespace Tests\Feature\Marketing;

use App\Events\Platform\ContactInquirySubmitted;
use App\Livewire\Marketing\InquiryForm;
use App\Models\Platform\ContactInquiry;
use App\Notifications\Platform\ContactInquiryReceived;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class InquiryFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('inquiry:'.sha1('127.0.0.1'));
    }

    public function test_contact_request_is_stored_and_support_is_notified(): void
    {
        Notification::fake();

        Livewire::test(InquiryForm::class, ['type' => 'contact'])
            ->set('name', 'Neema Mushi')
            ->set('email', 'Neema@Example.com')
            ->set('message', 'I would like to learn more about MezaPlus.')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('sent', true);

        $inquiry = ContactInquiry::sole();
        $this->assertSame('contact', $inquiry->type->value);
        $this->assertSame('neema@example.com', $inquiry->email);
        $this->assertSame('new', $inquiry->status->value);
        $this->assertSame(26, strlen($inquiry->public_id));

        Notification::assertSentTo(
            new AnonymousNotifiable,
            ContactInquiryReceived::class,
            fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'support@mezaplus.nizybit.pw',
        );
    }

    public function test_demo_request_requires_phone_and_business_name(): void
    {
        Livewire::test(InquiryForm::class, ['type' => 'demo'])
            ->set('name', 'Juma')
            ->set('email', 'juma@example.com')
            ->set('message', 'We run two branches in Arusha.')
            ->call('submit')
            ->assertHasErrors(['phone' => 'required', 'business_name' => 'required']);

        $this->assertDatabaseCount('contact_inquiries', 0);
    }

    public function test_invalid_input_is_rejected(): void
    {
        Livewire::test(InquiryForm::class)
            ->set('name', '')
            ->set('email', 'not-an-email')
            ->set('message', 'short')
            ->call('submit')
            ->assertHasErrors(['name', 'email', 'message']);
    }

    public function test_type_cannot_be_tampered_with(): void
    {
        $this->expectException(\Throwable::class);

        Livewire::test(InquiryForm::class, ['type' => 'contact'])->set('type', 'demo');
    }

    public function test_honeypot_submissions_are_silently_discarded(): void
    {
        Event::fake([ContactInquirySubmitted::class]);

        Livewire::test(InquiryForm::class)
            ->set('name', 'Bot')
            ->set('email', 'bot@example.com')
            ->set('message', 'Buy cheap things now please')
            ->set('website', 'http://spam.example')
            ->call('submit')
            ->assertSet('sent', true);

        $this->assertDatabaseCount('contact_inquiries', 0);
        Event::assertNotDispatched(ContactInquirySubmitted::class);
    }

    public function test_submissions_are_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            Livewire::test(InquiryForm::class)
                ->set('name', 'Person '.$i)->set('email', "p{$i}@example.com")->set('message', 'Hello there, MezaPlus team.')
                ->call('submit')->assertHasNoErrors();
        }

        Livewire::test(InquiryForm::class)
            ->set('name', 'Person 6')->set('email', 'p6@example.com')->set('message', 'Hello there, MezaPlus team.')
            ->call('submit')
            ->assertHasErrors('message');

        $this->assertDatabaseCount('contact_inquiries', 5);
    }

    public function test_event_is_dispatched_only_after_commit(): void
    {
        Event::fake([ContactInquirySubmitted::class]);

        $this->assertInstanceOf(
            ShouldDispatchAfterCommit::class,
            new ContactInquirySubmitted(ContactInquiry::factory()->make()),
        );
    }
}

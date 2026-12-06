<?php

namespace App\Livewire\Marketing;

use App\DTOs\Platform\ContactInquiryData;
use App\Enums\ContactInquiryType;
use App\Services\Platform\ContactInquiryService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Contact / demo request form. Spam controls: honeypot field and 5 submissions per IP per hour.
 */
class InquiryForm extends Component
{
    #[Locked]
    public string $type = 'contact';

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $business_name = '';

    public string $message = '';

    /** Honeypot: hidden from people, often filled by bots. */
    public string $website = '';

    public bool $sent = false;

    public function mount(string $type = 'contact'): void
    {
        $this->type = ContactInquiryType::from($type)->value;
    }

    public function submit(ContactInquiryService $inquiries): void
    {
        $key = 'inquiry:'.sha1((string) request()->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'message' => __('Too many requests. Please try again in :minutes minutes.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]),
            ]);
        }

        $type = ContactInquiryType::from($this->type);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'phone' => [$type === ContactInquiryType::Demo ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ]{6,18}$/'],
            'business_name' => [$type === ContactInquiryType::Demo ? 'required' : 'nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        RateLimiter::hit($key, 3600);

        if ($this->website === '') {
            $inquiries->submit(ContactInquiryData::fromValidated($type, $validated, app()->getLocale()));
        }

        $this->reset('name', 'email', 'phone', 'business_name', 'message', 'website');
        $this->sent = true;
    }

    public function render(): View
    {
        return view('livewire.marketing.inquiry-form');
    }
}

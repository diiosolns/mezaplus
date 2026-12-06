<?php

namespace Database\Factories\Platform;

use App\Enums\ContactInquiryType;
use App\Models\Platform\ContactInquiry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactInquiry>
 */
class ContactInquiryFactory extends Factory
{
    protected $model = ContactInquiry::class;

    public function definition(): array
    {
        return [
            'type' => ContactInquiryType::Contact,
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'message' => fake()->sentence(12),
            'locale' => 'en',
        ];
    }
}

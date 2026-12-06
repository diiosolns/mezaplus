<?php

namespace App\Console\Commands;

use App\DTOs\Platform\ContactDetails;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Shows or changes the public contact details. The same values are editable by the
 * platform owner at /platform/settings.
 */
class PlatformContact extends Command
{
    protected $signature = 'mezaplus:platform:contact
        {--phone= : New public phone number, e.g. +255752194092}
        {--email= : New public support email}';

    protected $description = 'Show or update the public MezaPlus contact details';

    public function handle(PlatformSettingsService $settings): int
    {
        $current = $settings->contactDetails();

        if ($this->option('phone') === null && $this->option('email') === null) {
            $this->table(['Setting', 'Value'], [['phone', $current->phone], ['email', $current->email]]);

            return self::SUCCESS;
        }

        $input = [
            'phone' => (string) ($this->option('phone') ?? $current->phone),
            'email' => (string) ($this->option('email') ?? $current->email),
        ];

        $validator = Validator::make($input, PlatformSettingsService::contactRules());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $details = new ContactDetails(
            phone: PlatformSettingsService::normalisePhone($input['phone']),
            email: strtolower(trim($input['email'])),
        );
        $settings->updateContactDetails($details);

        $this->info("Contact details saved: {$details->phone}, {$details->email}");

        return self::SUCCESS;
    }
}

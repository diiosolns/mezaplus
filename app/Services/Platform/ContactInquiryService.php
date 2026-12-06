<?php

namespace App\Services\Platform;

use App\DTOs\Platform\ContactInquiryData;
use App\Events\Platform\ContactInquirySubmitted;
use App\Models\Platform\ContactInquiry;
use Illuminate\Support\Facades\DB;

class ContactInquiryService
{
    public function submit(ContactInquiryData $data): ContactInquiry
    {
        return DB::transaction(function () use ($data): ContactInquiry {
            $inquiry = ContactInquiry::query()->create([
                'type' => $data->type,
                'name' => $data->name,
                'email' => $data->email,
                'phone' => $data->phone,
                'business_name' => $data->businessName,
                'message' => $data->message,
                'locale' => $data->locale,
            ]);

            // ShouldDispatchAfterCommit: listeners run only once the row is committed.
            ContactInquirySubmitted::dispatch($inquiry);

            return $inquiry;
        });
    }
}

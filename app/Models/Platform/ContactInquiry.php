<?php

namespace App\Models\Platform;

use App\Enums\ContactInquiryStatus;
use App\Enums\ContactInquiryType;
use Database\Factories\Platform\ContactInquiryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A prospect's contact or demo request from the marketing site (ADR-0006).
 *
 * @property string $public_id
 * @property ContactInquiryType $type
 * @property ContactInquiryStatus $status
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $business_name
 * @property string $message
 * @property string $locale
 */
#[Table('contact_inquiries')]
#[Fillable(['type', 'name', 'email', 'phone', 'business_name', 'message', 'locale'])]
#[UseFactory(ContactInquiryFactory::class)]
class ContactInquiry extends Model
{
    /** @use HasFactory<ContactInquiryFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'new',
    ];

    protected static function booted(): void
    {
        static::creating(function (ContactInquiry $inquiry): void {
            $inquiry->public_id ??= (string) Str::ulid();
        });
    }

    protected function casts(): array
    {
        return [
            'type' => ContactInquiryType::class,
            'status' => ContactInquiryStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}

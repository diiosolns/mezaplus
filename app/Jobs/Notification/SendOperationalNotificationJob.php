<?php

namespace App\Jobs\Notification;

use App\Enums\Customer\VerificationChannel;
use App\Enums\Notification\NotificationStatus;
use App\Models\Customer\Customer;
use App\Models\Notification\NotificationLog;
use App\Models\User;
use App\Notifications\Operations\OperationalMail;
use App\Services\Notification\NotificationTemplateService;
use App\Support\Customer\ContactMask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Sends one operational e-mail (ADR-0021 §19) and records the outcome in notification_logs
 * (masked address, never the content). Dispatched after commit, so nothing is sent for a
 * change that rolled back. The address is read when the job runs: a user who is no longer
 * active, or a customer whose e-mail is not verified or who was erased, gets nothing (logged
 * as skipped).
 */
class SendOperationalNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param array<string, string|int> $values */
    public function __construct(
        public readonly string $event,
        public readonly ?int $tenantId,
        public readonly string $recipientType,
        public readonly int $recipientId,
        public readonly array $values,
        public readonly ?string $actionUrl = null,
        public readonly ?string $actionLabel = null,
    ) {
        $this->afterCommit();
    }

    public function handle(NotificationTemplateService $templates): void
    {
        [$address, $locale] = $this->recipient();
        if ($address === null) {
            $this->log(null, NotificationStatus::Skipped, 'no_verified_address');

            return;
        }
        $mail = $templates->render($this->event, $locale, $this->values);
        try {
            Notification::route('mail', $address)->notifyNow(new OperationalMail($mail['subject'], $mail['lines'], $this->actionUrl, $this->actionLabel !== null ? __($this->actionLabel, [], $locale) : null, $locale));
        } catch (Throwable $e) {
            report($e);
            $this->log($address, NotificationStatus::Failed, class_basename($e));

            return;
        }
        $this->log($address, NotificationStatus::Sent, null);
    }

    /** @return array{0: string|null, 1: string} */
    private function recipient(): array
    {
        if ($this->recipientType === 'user') {
            $user = User::query()->find($this->recipientId);
            $active = $user !== null && $user->status->canAuthenticate();

            return [$active ? $user->email : null, (string) ($user?->locale ?: 'en')];
        }
        $customer = Customer::acrossTenants()->where('tenant_id', $this->tenantId)->find($this->recipientId);
        $ok = $customer !== null && $customer->erased_at === null && $customer->email_verified_at !== null && $customer->email() !== null;

        return [$ok ? $customer->email() : null, (string) ($this->values['locale'] ?? 'en')];
    }

    private function log(?string $address, NotificationStatus $status, ?string $error): void
    {
        (new NotificationLog)->forceFill([
            'tenant_id' => $this->tenantId,
            'recipient_type' => $this->recipientType,
            'recipient_id' => $this->recipientId,
            'channel' => VerificationChannel::Email,
            'purpose' => mb_substr($this->event, 0, 40),
            'destination_hint' => $address !== null ? ContactMask::email($address) : null,
            'status' => $status,
            'provider' => $status === NotificationStatus::Sent ? mb_substr((string) config('mail.default'), 0, 30) : null,
            'error' => $error !== null ? mb_substr($error, 0, 255) : null,
            'sent_at' => $status === NotificationStatus::Sent ? now() : null,
        ])->save();
    }
}

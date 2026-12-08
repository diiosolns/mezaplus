<?php

namespace App\Services\Notification;

use App\Contracts\Notifications\SmsGateway;
use App\Enums\Customer\VerificationChannel;
use App\Enums\Notification\NotificationStatus;
use App\Models\Notification\NotificationLog;
use App\Notifications\Customer\VerificationCodeNotification;
use App\Support\Customer\ContactIdentity;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Delivers verification codes and records the outcome in notification_logs (SRS §07.8,
 * ADR-0019 §1, §15).
 *
 * - Email only with a real mailer: the "log" and "array" mailers would write or keep the code,
 *   so email verification is not offered with them (tests use Notification::fake()).
 * - SMS only through an approved provider (SmsGateway); with the default "none" driver phone
 *   verification is not offered.
 * - The log keeps the channel, the purpose, the masked address and the outcome, never the code
 *   or the message, and only the exception class on failure (provider messages can contain
 *   the address).
 */
class VerificationCodeSender
{
    public const PURPOSE = 'customer_verification';

    public function __construct(private readonly SmsGateway $sms) {}

    /** @return list<VerificationChannel> the channels customers can use now */
    public function channels(): array
    {
        $channels = [];
        if ($this->emailAvailable()) {
            $channels[] = VerificationChannel::Email;
        }
        if ($this->sms->available()) {
            $channels[] = VerificationChannel::Sms;
        }

        return $channels;
    }

    public function available(VerificationChannel $channel): bool
    {
        return in_array($channel, $this->channels(), true);
    }

    public function send(int $tenantId, ContactIdentity $to, #[\SensitiveParameter] string $code, ?int $customerId, string $restaurantName, string $locale): NotificationStatus
    {
        $minutes = (int) config('customers.verification.code_minutes', 10);
        $provider = $to->channel === VerificationChannel::Sms ? $this->sms->name() : (string) config('mail.default');

        try {
            if (! $this->available($to->channel)) {
                return $this->log($tenantId, $to, $customerId, NotificationStatus::Skipped, $provider, 'channel_unavailable');
            }
            if ($to->channel === VerificationChannel::Sms) {
                $this->sms->send($to->value, VerificationCodeNotification::smsText($restaurantName, $code, $minutes, $locale));
            } else {
                Notification::route('mail', $to->value)->notifyNow(new VerificationCodeNotification($restaurantName, $code, $minutes, $locale));
            }
        } catch (Throwable $e) {
            report($e);

            return $this->log($tenantId, $to, $customerId, NotificationStatus::Failed, $provider, class_basename($e));
        }

        return $this->log($tenantId, $to, $customerId, NotificationStatus::Sent, $provider, null);
    }

    /** A request that is deliberately not answered with a code (blocked customer). */
    public function skipped(int $tenantId, ContactIdentity $to, ?int $customerId, string $why): void
    {
        $this->log($tenantId, $to, $customerId, NotificationStatus::Skipped, null, $why);
    }

    private function emailAvailable(): bool
    {
        return (bool) config('customers.channels.email.enabled', true)
            && ! in_array((string) config('mail.default'), (array) config('customers.channels.email.unsafe_mailers', ['log', 'array']), true);
    }

    private function log(int $tenantId, ContactIdentity $to, ?int $customerId, NotificationStatus $status, ?string $provider, ?string $error): NotificationStatus
    {
        $log = new NotificationLog;
        $log->forceFill([
            'tenant_id' => $tenantId,
            'recipient_type' => 'customer',
            'recipient_id' => $customerId,
            'channel' => $to->channel,
            'purpose' => self::PURPOSE,
            'destination_hint' => $to->masked(),
            'status' => $status,
            'provider' => $provider !== null ? mb_substr($provider, 0, 30) : null,
            'error' => $error !== null ? mb_substr($error, 0, 255) : null,
            'sent_at' => $status === NotificationStatus::Sent ? now() : null,
        ])->save();

        return $status;
    }
}

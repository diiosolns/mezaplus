<?php

namespace App\Notifications\Customer;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The one-time sign-in code by email (ADR-0019 §2). Sent at once (notifyNow), never queued, so
 * the code is not stored in the jobs table; it is not logged either (the "log" mailer is
 * refused for verification). Written in the language the customer is using.
 */
class VerificationCodeNotification extends Notification
{
    public function __construct(
        public readonly string $restaurantName,
        #[\SensitiveParameter] public readonly string $code,
        public readonly int $minutes,
        public readonly string $mailLocale,
    ) {
        $this->locale = $mailLocale;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your :restaurant code: :code', ['restaurant' => $this->restaurantName, 'code' => $this->code]))
            ->line(__('Use this code to confirm your email address at :restaurant:', ['restaurant' => $this->restaurantName]))
            ->line('**'.$this->code.'**')
            ->line(__('The code expires in :minutes minutes and works once. Never share it: the restaurant will never ask you for it.', ['minutes' => $this->minutes]))
            ->line(__('If you did not ask for this code, you can ignore this email.'));
    }

    /** Short SMS text with the same content. */
    public static function smsText(string $restaurantName, string $code, int $minutes, string $locale): string
    {
        return __(':code is your :restaurant code. It expires in :minutes minutes. Never share it.', [
            'code' => $code, 'restaurant' => $restaurantName, 'minutes' => $minutes,
        ], $locale);
    }
}

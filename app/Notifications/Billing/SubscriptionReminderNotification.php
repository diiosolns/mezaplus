<?php

namespace App\Notifications\Billing;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Subscription emails to the restaurant owner (ADR-0014 decision 6): before the period
 * ends (7/3/1 days), when grace starts, and when the restaurant is restricted. Plain
 * values only; queued.
 */
class SubscriptionReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const BEFORE_END = 'before_end';

    public const GRACE = 'grace';

    public const RESTRICTED = 'restricted';

    public function __construct(
        public readonly string $kind,
        public readonly string $restaurantName,
        public readonly string $restaurantSlug,
        public readonly ?Carbon $date,
        public readonly bool $trial,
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
        $date = $this->date?->format('d M Y');
        $vars = ['restaurant' => $this->restaurantName, 'date' => $date];

        $message = match ($this->kind) {
            self::BEFORE_END => (new MailMessage)
                ->subject($this->trial
                    ? __('Your MezaPlus trial for :restaurant ends on :date', $vars)
                    : __('Your MezaPlus subscription for :restaurant renews on :date', $vars))
                ->line($this->trial
                    ? __('Your free trial ends on :date. Choose a plan and pay the invoice to keep using MezaPlus without interruption.', $vars)
                    : __('Your current period ends on :date. Please pay the renewal invoice before then.', $vars)),
            self::GRACE => (new MailMessage)
                ->subject(__('Payment overdue for :restaurant on MezaPlus', $vars))
                ->line(__('Your subscription period has ended. You still have full access until :date. After that, the workspace will be restricted until payment is received.', $vars)),
            default => (new MailMessage)
                ->subject(__(':restaurant is restricted on MezaPlus', $vars))
                ->line(__('Your subscription has ended, so most of the workspace is now restricted. Your data is kept safe. Renew to restore access immediately after payment is confirmed.')),
        };

        return $message->action(__('View subscription'), route('tenant.subscription.show', ['tenant' => $this->restaurantSlug]));
    }
}

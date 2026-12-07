<?php

namespace App\Notifications\Tenancy;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells an existing account that a restaurant added them directly (no token involved). */
class AddedToRestaurantNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $restaurantName,
        public readonly string $restaurantSlug,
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
            ->subject(__('You have been added to :restaurant on MezaPlus', ['restaurant' => $this->restaurantName]))
            ->line(__('You now have access to :restaurant. Sign in to open its workspace.', ['restaurant' => $this->restaurantName]))
            ->action(__('Open workspace'), route('tenant.dashboard', ['tenant' => $this->restaurantSlug]));
    }
}

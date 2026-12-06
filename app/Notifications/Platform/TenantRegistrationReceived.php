<?php

namespace App\Notifications\Platform;

use App\Models\Tenancy\Tenant;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TenantRegistrationReceived extends Notification
{
    public function __construct(
        public readonly Tenant $tenant,
        public readonly User $owner,
        public readonly string $source,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = $this->tenant;

        return (new MailMessage)
            ->subject('[MezaPlus] New restaurant registered: '.$t->name)
            ->line('Restaurant: '.$t->name.' ('.$t->slug.')')
            ->line('Status: '.$t->status->value)
            ->line('Owner: '.$this->owner->name.' <'.$this->owner->email.'>')
            ->line('Source: '.$this->source)
            ->line('Reference: '.$t->public_id)
            ->action('Review restaurant', route('platform.tenants.show', ['tenant' => $t->public_id]));
    }
}

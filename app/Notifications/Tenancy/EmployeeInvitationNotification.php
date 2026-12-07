<?php

namespace App\Notifications\Tenancy;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Invitation email with the single-use link (ADR-0013). Queued and ENCRYPTED: the plain
 * token is never stored in the database except inside this encrypted queue payload,
 * which is deleted once sent. Sent in the restaurant's language.
 */
class EmployeeInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $restaurantName,
        public readonly string $inviterName,
        #[\SensitiveParameter] public readonly string $plainToken,
        public readonly Carbon $expiresAt,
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
            ->subject(__('You are invited to join :restaurant on MezaPlus', ['restaurant' => $this->restaurantName]))
            ->line(__(':inviter has invited you to join the team at :restaurant.', ['inviter' => $this->inviterName, 'restaurant' => $this->restaurantName]))
            ->action(__('Accept invitation'), route('invitations.show', ['token' => $this->plainToken]))
            ->line(__('This invitation expires on :date. If you were not expecting it, you can ignore this email.', [
                'date' => $this->expiresAt->copy()->timezone((string) config('mezaplus.display_timezone'))->format('d M Y H:i'),
            ]));
    }
}

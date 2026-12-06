<?php

namespace App\Notifications\Platform;

use App\Models\Platform\ContactInquiry;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContactInquiryReceived extends Notification
{
    public function __construct(public readonly ContactInquiry $inquiry) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->inquiry;

        return (new MailMessage)
            ->subject('[MezaPlus] New '.$i->type->value.' request from '.$i->name)
            ->replyTo($i->email, $i->name)
            ->line('Type: '.$i->type->value)
            ->line('Name: '.$i->name)
            ->line('Email: '.$i->email)
            ->line('Phone: '.($i->phone ?? '-'))
            ->line('Business: '.($i->business_name ?? '-'))
            ->line('Language: '.$i->locale)
            ->line('Reference: '.$i->public_id)
            ->line('Message:')
            ->line($i->message);
    }
}

<?php

namespace App\Notifications\Operations;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One operational e-mail rendered from a template (ADR-0021 §19). Sent with notifyNow from
 * SendOperationalNotificationJob, which is itself queued after commit; every line is escaped
 * by the mail layout.
 */
class OperationalMail extends Notification
{
    /** @param list<string> $lines */
    public function __construct(
        public readonly string $subjectLine,
        public readonly array $lines,
        public readonly ?string $actionUrl,
        public readonly ?string $actionLabel,
        string $mailLocale,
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
        $mail = (new MailMessage)->subject($this->subjectLine);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }
        if ($this->actionUrl !== null) {
            $mail->action($this->actionLabel ?? __('Open'), $this->actionUrl);
        }

        return $mail;
    }
}

<?php

namespace App\Support\Notification;

/**
 * Operational e-mail events (ADR-0021 §19). No marketing message is ever sent from here.
 * Each event has a built-in subject and text (translated EN/SW through lang files) used when
 * the platform has not saved its own template, and the placeholders its text may use.
 * Placeholders are written {name}; values are plain text and escaped by the mail layout.
 */
final class NotificationEvents
{
    public const FEEDBACK_RECEIVED = 'feedback.received';

    public const FEEDBACK_REPLY = 'feedback.reply';

    public const SUPPORT_TICKET_CREATED = 'support.ticket_created';

    public const SUPPORT_REPLY = 'support.reply';

    /** @return array<string, array{name: string, recipient: string, placeholders: list<string>, subject: string, content: string}> */
    public static function all(): array
    {
        return [
            self::FEEDBACK_RECEIVED => [
                'name' => 'New customer feedback',
                'recipient' => 'Restaurant staff who can reply to feedback (can be switched off per restaurant)',
                'placeholders' => ['restaurant', 'branch', 'rating'],
                'subject' => 'New feedback for {restaurant}: {rating} of 5',
                'content' => "A customer left feedback for {restaurant} ({branch}).\nRating: {rating} of 5.\nOpen the workspace to read it and reply.",
            ],
            self::FEEDBACK_REPLY => [
                'name' => 'Reply to customer feedback',
                'recipient' => 'The customer, only when they asked for a reply by e-mail and their address is verified',
                'placeholders' => ['restaurant', 'reply'],
                'subject' => '{restaurant} replied to your feedback',
                'content' => "Thank you for your feedback. {restaurant} replied:\n{reply}",
            ],
            self::SUPPORT_TICKET_CREATED => [
                'name' => 'New support ticket',
                'recipient' => 'Platform support staff',
                'placeholders' => ['restaurant', 'subject', 'priority'],
                'subject' => 'New support ticket from {restaurant}: {subject}',
                'content' => "{restaurant} opened a support ticket.\nSubject: {subject}\nPriority: {priority}",
            ],
            self::SUPPORT_REPLY => [
                'name' => 'Support ticket reply',
                'recipient' => 'The other side of the ticket (the restaurant or platform support)',
                'placeholders' => ['restaurant', 'subject'],
                'subject' => 'New reply on support ticket: {subject}',
                'content' => "There is a new reply on the support ticket \"{subject}\" ({restaurant}).\nOpen the ticket to read it.",
            ],
        ];
    }

    public static function exists(string $event): bool
    {
        return array_key_exists($event, self::all());
    }
}

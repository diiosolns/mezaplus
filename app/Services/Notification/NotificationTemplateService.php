<?php

namespace App\Services\Notification;

use App\Models\Notification\NotificationTemplate;
use App\Models\User;
use App\Support\Notification\NotificationEvents;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Platform-wide e-mail templates per event and language (ADR-0021 §19). A saved template
 * replaces the built-in text; without one the built-in text (translated) is used. Per
 * restaurant templates are postponed (tenant_id stays NULL).
 */
class NotificationTemplateService
{
    private const CACHE_KEY = 'platform:notification-templates:v1';

    public const LOCALES = ['en', 'sw'];

    /**
     * @param  array<string, string|int>  $values
     * @return array{subject: string, lines: list<string>}
     */
    public function render(string $event, string $locale, array $values): array
    {
        if (! NotificationEvents::exists($event)) {
            throw new InvalidArgumentException("Unknown notification event {$event}");
        }
        $locale = in_array($locale, self::LOCALES, true) ? $locale : 'en';
        $saved = $this->saved()[$event.'|'.$locale] ?? null;
        $def = NotificationEvents::all()[$event];
        $subject = $saved['subject'] ?? __($def['subject'], [], $locale);
        $content = $saved['content'] ?? __($def['content'], [], $locale);

        $map = [];
        foreach ($def['placeholders'] as $name) {
            $map['{'.$name.'}'] = self::clean((string) ($values[$name] ?? ''));
        }
        $subject = mb_substr(self::singleLine(strtr($subject, $map)), 0, 150);
        $lines = array_values(array_filter(array_map('trim', explode("\n", strtr(str_replace("\r", '', $content), $map))), fn (string $l): bool => $l !== ''));

        return ['subject' => $subject, 'lines' => $lines];
    }

    /** @return array{subject: string, content: string}|null */
    public function find(string $event, string $locale): ?array
    {
        return $this->saved()[$event.'|'.$locale] ?? null;
    }

    public function save(string $event, string $locale, string $subject, string $content, User $actor): void
    {
        if (! NotificationEvents::exists($event) || ! in_array($locale, self::LOCALES, true)) {
            throw new InvalidArgumentException('Unknown event or language.');
        }
        DB::transaction(function () use ($event, $locale, $subject, $content, $actor): void {
            $template = NotificationTemplate::query()->whereNull('tenant_id')->where('channel', 'mail')
                ->where('event_code', $event)->where('locale', $locale)->first() ?? new NotificationTemplate;
            $template->forceFill(['tenant_id' => null, 'channel' => 'mail', 'event_code' => $event, 'locale' => $locale,
                'subject' => $subject, 'content' => $content, 'updated_by' => $actor->id])->save();
            DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
        });
    }

    /** Back to the built-in text. */
    public function reset(string $event, string $locale): void
    {
        NotificationTemplate::query()->whereNull('tenant_id')->where('event_code', $event)->where('locale', $locale)->delete();
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, array{subject: string, content: string}> */
    private function saved(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => NotificationTemplate::query()->whereNull('tenant_id')->where('channel', 'mail')->get()
            ->mapWithKeys(fn (NotificationTemplate $t): array => [$t->event_code.'|'.$t->locale => ['subject' => $t->subject, 'content' => $t->content]])->all());
    }

    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $value));
    }

    private static function singleLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}

<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushMessage;

class MishwarNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @param  string  $title  Arabic title (e.g. 'حجز مقعد جديد')
     * @param  string  $message  Arabic message details
     * @param  string  $type  Notification category: 'booking', 'location', 'offer', 'chat', 'rating', 'general'
     * @param  string  $icon  Name of a drawing in layouts/icons.blade.php
     * @param  string|null  $actionUrl  Target URL for navigation
     * @param  array  $extra  Additional payload metadata
     * @param  CarbonInterface|null  $phoneUntil  Until when it is worth an alert on a closed phone. Without it, it stays inside the app
     * @param  string|null  $alertText  What an alert says instead of the message, because other people can read a locked screen
     */
    public function __construct(
        public string $title,
        public string $message,
        public string $type = 'general',
        public string $icon = 'bell',
        public ?string $actionUrl = null,
        public array $extra = [],
        public ?CarbonInterface $phoneUntil = null,
        public ?string $alertText = null,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->phoneUntil === null ? ['database'] : ['database', PhoneChannel::class];
    }

    /**
     * Get the array representation of the notification for database storage.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'type' => $this->type,
            'icon' => $this->icon,
            'action_url' => self::pathOnly($this->actionUrl),
            'extra' => $this->extra,
            'alert_text' => $this->alertText,
            'reaches_phone' => $this->phoneUntil !== null,
            'created_at' => now()->toISOString(),
        ];
    }

    /**
     * What the phone shows while the app is closed. The push service drops it when it is not worth reading any more.
     */
    public function toWebPush(): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title)
            // An alert may have 4 KB in all
            ->body(Str::limit($this->alertText ?? $this->message, 300))
            ->icon('/images/icon-192.png')
            ->tag($this->id)
            ->dir('rtl')
            ->lang('ar')
            ->data(['url' => self::pathOnly($this->actionUrl) ?? '/'])
            ->options(['TTL' => (int) now()->diffInSeconds($this->phoneUntil), 'urgency' => 'high']);
    }

    /**
     * Keep only the path of a link, so a notification can never lead to another website.
     */
    public static function pathOnly(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $parts = parse_url($url) ?: [];
        $path = '/'.ltrim($parts['path'] ?? '', '/\\');

        return isset($parts['query']) ? "{$path}?{$parts['query']}" : $path;
    }
}

<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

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
     */
    public function __construct(
        public string $title,
        public string $message,
        public string $type = 'general',
        public string $icon = 'bell',
        public ?string $actionUrl = null,
        public array $extra = []
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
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
            'created_at' => now()->toISOString(),
        ];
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

<?php

namespace App\Notifications;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\WebPushChannel;
use RuntimeException;

/**
 * Hands one alert to the push service of one phone. Each phone has its own job, so a second try never repeats the alert on
 * a phone that already has it.
 */
class SendPhoneAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    /** Somebody who signed out in the meantime gets nothing. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public PushSubscription $phone, public MishwarNotification $notification)
    {
        // Never while somebody waits for an answer, whatever the server's settings say
        $this->onConnection('database');
    }

    public function handle(WebPushChannel $pushServices): void
    {
        if ($this->notification->phoneUntil->isPast() || $this->wasRead()) {
            return;
        }

        $reports = $pushServices->send(Notification::route('WebPush', new Collection([$this->phone])), $this->notification);

        foreach ($reports as $report) {
            // The channel itself forgets an address that no longer exists
            if (! $report->isSuccess() && ! $report->isSubscriptionExpired()) {
                throw new RuntimeException('Push service answered '.($report->getResponse()?->getStatusCode() ?? 'nothing'));
            }
        }
    }

    /**
     * Somebody who has read it inside the app needs no alert any more.
     */
    private function wasRead(): bool
    {
        return DatabaseNotification::query()->whereKey($this->notification->id)->whereNotNull('read_at')->exists();
    }
}

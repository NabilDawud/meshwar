<?php

namespace App\Notifications;

use App\Models\User;
use NotificationChannels\WebPush\PushSubscription;

/**
 * Passes a notification on to every phone of a person, for when the app is closed there.
 */
class PhoneChannel
{
    /**
     * The key a browser needs to give us an address. Without both keys no alerts can be sent.
     */
    public static function publicKey(): ?string
    {
        return config('webpush.vapid.private_key') ? config('webpush.vapid.public_key') : null;
    }

    /**
     * The jobs are saved in the same database as the booking they tell about, so a booking that fails takes them along.
     */
    public function send(User $person, MishwarNotification $notification): void
    {
        if (self::publicKey() === null) {
            return;
        }

        $person->pushSubscriptions()->get()
            ->each(fn (PushSubscription $phone) => SendPhoneAlert::dispatch($phone, $notification));
    }
}

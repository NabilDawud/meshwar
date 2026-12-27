<?php

namespace Tests;

use App\Models\User;
use Minishlink\WebPush\VAPID;
use NotificationChannels\WebPush\PushSubscription;

/**
 * Phones that get alerts while the app is closed. Each has an address at a push service and real keys, because the alerts
 * are really encrypted in the tests.
 */
trait HasPhones
{
    protected function setTheAlertKeys(): void
    {
        ['publicKey' => $public, 'privateKey' => $private] = VAPID::createVapidKeys();

        config(['webpush.vapid.public_key' => $public, 'webpush.vapid.private_key' => $private]);
    }

    /**
     * What a browser sends when somebody turns the alerts on.
     *
     * @return array{endpoint: string, keys: array{p256dh: string, auth: string}}
     */
    protected function phoneAddress(string $endpoint = 'https://fcm.googleapis.com/fcm/send/phone-1'): array
    {
        return ['endpoint' => $endpoint, 'keys' => [
            'p256dh' => VAPID::createVapidKeys()['publicKey'],
            'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
        ]];
    }

    protected function givePhone(User $person, string $endpoint = 'https://fcm.googleapis.com/fcm/send/phone-1'): PushSubscription
    {
        ['keys' => $keys] = $this->phoneAddress();

        return $person->updatePushSubscription($endpoint, $keys['p256dh'], $keys['auth']);
    }
}

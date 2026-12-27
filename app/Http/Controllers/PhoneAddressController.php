<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use NotificationChannels\WebPush\PushSubscription;

/**
 * Where a person's phone can be reached while the app is closed.
 */
class PhoneAddressController extends Controller
{
    /**
     * The push services of Chrome, Firefox, Safari and Edge. Our server calls these addresses, so it accepts no others.
     */
    private const string PUSH_SERVICES = '~^https://(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|[a-z0-9-]+\.push\.apple\.com|[a-z0-9-]+\.notify\.windows\.com)/[\w\-.:/?=&%+]*$~D';

    private const int MOST_PHONES = 10;

    public function store(Request $request): JsonResponse
    {
        $address = $request->validate([
            'endpoint' => ['required', 'string', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH, 'regex:'.self::PUSH_SERVICES],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'regex:/^[\w-]{87}=?$/D'],
            'keys.auth' => ['required', 'string', 'regex:/^[\w-]{22}(==)?$/D'],
        ]);

        $user = $request->user();
        $user->updatePushSubscription($address['endpoint'], $address['keys']['p256dh'], $address['keys']['auth']);

        $newest = $user->pushSubscriptions()->latest('id')->limit(self::MOST_PHONES)->pluck('id');
        $user->pushSubscriptions()->whereKeyNot($newest)->delete();

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->user()->deletePushSubscription($request->validate(['endpoint' => ['required', 'string']])['endpoint']);

        return response()->json(['ok' => true]);
    }
}

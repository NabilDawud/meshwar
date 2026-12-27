<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\SpecialOffer;
use App\Notifications\MishwarNotification;
use App\Services\GazaTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChatController extends Controller
{
    /**
     * Retrieve chat messages for a specific offer thread, all of them or only those after the last one on the phone. The
     * last half minute always comes along, because two messages written in the same moment can be saved in either order.
     */
    public function getMessages(Request $request, int $offerId): JsonResponse
    {
        $user = Auth::user();

        /** @var SpecialOffer $offer */
        $offer = SpecialOffer::with(['request.rider', 'driver'])->findOrFail($offerId);

        // Security check: only the bidding driver and requesting rider can view the chat
        if ($user->id !== $offer->driver_id && $user->id !== $offer->request->rider_id) {
            return response()->json(['error' => 'غير مصرح لك بالاطلاع على هذه المحادثة'], 403);
        }

        // Only while somebody looks at the page, because one in the background keeps asking too
        if ($request->boolean('seen')) {
            $user->unreadNotifications()->where('data->type', 'chat')->where('data->extra->offer_id', $offer->id)->update(['read_at' => now()]);
        }

        $after = $request->integer('after');

        $messages = ChatMessage::where('offer_id', $offer->id)
            ->when($after > 0, fn (Builder $query) => $query->where(fn (Builder $newer) => $newer
                ->where('id', '>', $after)
                ->orWhere('created_at', '>=', now()->subSeconds(30))))
            ->with('sender:id,name,role')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ChatMessage $m) => [
                'id' => $m->id,
                'client_mutation_id' => $m->client_mutation_id,
                'sender_id' => $m->sender_id,
                'sender_name' => $m->sender->name,
                'sender_role' => $m->sender->role,
                'is_me' => $m->sender_id === $user->id,
                'message' => $m->message,
                'created_at' => $m->created_at->toISOString(),
                'time_arabic' => GazaTime::at($m->created_at)->format('H:i'),
            ]);

        $isDriver = $user->id === $offer->driver_id;
        $otherPartyPhone = $isDriver ? $offer->rider_phone_for_driver : $offer->driver_phone_for_rider;

        return response()->json([
            'ok' => true,
            'offer_id' => $offer->id,
            'price_ils' => (float) $offer->price_ils,
            'status' => $offer->status,
            'status_arabic' => $offer->status_arabic,
            'can_send' => $offer->isChatOpen(),
            'other_party' => [
                'name' => $isDriver ? $offer->request->rider->name : $offer->driver->name,
                'phone' => $otherPartyPhone,
                'can_call' => ! empty($otherPartyPhone),
            ],
            'request' => [
                'origin' => $offer->request->origin_name,
                'destination' => $offer->request->destination_name,
            ],
            'messages' => $messages,
        ]);
    }

    /**
     * Send a new message in the chat thread.
     * Supports offline outbox mutation with client_mutation_id.
     */
    public function sendMessage(Request $request, int $offerId): JsonResponse
    {
        $user = Auth::user();

        /** @var SpecialOffer $offer */
        $offer = SpecialOffer::with('request')->findOrFail($offerId);

        if ($user->id !== $offer->driver_id && $user->id !== $offer->request->rider_id) {
            return response()->json(['error' => 'غير مصرح لك بالإرسال في هذه المحادثة'], 403);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'client_mutation_id' => ['nullable', 'string', 'max:64'],
        ]);

        $mutationId = $validated['client_mutation_id'] ?? null;

        // Offline idempotency
        if ($mutationId) {
            $existing = ChatMessage::where('sender_id', $user->id)
                ->where('client_mutation_id', $mutationId)
                ->with('sender:id,name,role')
                ->first();

            if ($existing) {
                return response()->json([
                    'ok' => true,
                    'already_synced' => true,
                    'message' => [
                        'id' => $existing->id,
                        'sender_id' => $existing->sender_id,
                        'sender_name' => $existing->sender->name,
                        'is_me' => true,
                        'message' => $existing->message,
                        'created_at' => $existing->created_at->toISOString(),
                        'time_arabic' => GazaTime::at($existing->created_at)->format('H:i'),
                    ],
                ]);
            }
        }

        if (! $offer->isChatOpen()) {
            return response()->json(['error' => 'أُغلقت هذه المحادثة لأن هذا العرض لم يعد قائماً.'], 422);
        }

        $chatMessage = ChatMessage::create([
            'offer_id' => $offer->id,
            'sender_id' => $user->id,
            'message' => $validated['message'],
            'client_mutation_id' => $mutationId,
        ]);

        $chatMessage->load('sender:id,name,role');

        // Notify recipient of new chat message
        $isDriver = $user->id === $offer->driver_id;
        $recipient = $isDriver ? $offer->request->rider : $offer->driver;
        if ($recipient) {
            $preview = mb_substr($validated['message'], 0, 40).(mb_strlen($validated['message']) > 40 ? '...' : '');
            $recipient->notify(new MishwarNotification(
                title: "رسالة جديدة من {$user->name}",
                message: $preview,
                type: 'chat',
                icon: 'chat',
                actionUrl: route('chat.thread', $offer->id),
                extra: ['offer_id' => $offer->id, 'sender_id' => $user->id],
                phoneUntil: now()->addDay(),
                alertText: 'افتح المحادثة لتقرأها.',
            ));
        }

        return response()->json([
            'ok' => true,
            'message' => [
                'id' => $chatMessage->id,
                'sender_id' => $chatMessage->sender_id,
                'sender_name' => $chatMessage->sender->name,
                'is_me' => true,
                'message' => $chatMessage->message,
                'created_at' => $chatMessage->created_at->toISOString(),
                'time_arabic' => GazaTime::at($chatMessage->created_at)->format('H:i'),
            ],
        ], 201);
    }
}

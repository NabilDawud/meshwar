<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\SpecialRequest;
use App\Models\User;
use App\Services\GazaTime;
use App\Services\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Show the user's profile and edit form.
     */
    public function show(): View
    {
        /** @var User $user */
        $user = Auth::user();

        return view('profile.show', compact('user'));
    }

    /**
     * Update the user's name and mobile phone number.
     *
     * @throws ValidationException
     */
    public function update(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        // Safety enforcement: cannot change identity or phone during an active in-progress trip
        $problem = $this->tripOfNow($user);

        if ($problem !== null) {
            throw ValidationException::withMessages(['profile' => $problem]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'phone' => ['required', 'string', 'regex:'.PhoneNumber::PATTERN],
        ], [
            'name.required' => 'الاسم مطلوب.',
            'name.min' => 'يجب ألا يقل الاسم عن 3 أحرف.',
            'name.max' => 'يجب ألا يتجاوز الاسم 60 حرفاً.',
            'phone.required' => 'رقم الجوال مطلوب للتواصل وتنسيق الرحلات.',
            'phone.regex' => 'يرجى إدخال رقم جوال فلسطيني صحيح (مثال: 0599123456 أو 0569123456).',
        ]);

        $cleanName = trim(strip_tags($validated['name']));
        $isPhoneChanging = PhoneNumber::saved($validated['phone']) !== $user->phone;

        if ($isPhoneChanging) {
            $cacheKey = "user_phone_updates_{$user->id}";
            $history = Cache::get($cacheKey, []);
            $cutoff = now()->subHours(24)->timestamp;
            $recentUpdates = array_filter($history, fn ($timestamp) => $timestamp > $cutoff);

            if (count($recentUpdates) >= 3) {
                throw ValidationException::withMessages([
                    'phone' => 'لقد استنفدت الحد المسموح لتعديل رقم الجوال (3 مرات خلال 24 ساعة). يرجى المحاولة لاحقاً.',
                ]);
            }

            $recentUpdates[] = now()->timestamp;
            Cache::put($cacheKey, $recentUpdates, now()->addHours(24));
        }

        $user->update([
            'name' => $cleanName,
            'phone' => $validated['phone'],
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'تم تحديث بياناتك الشخصية بنجاح.',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'role' => $user->role,
                ],
            ]);
        }

        return redirect()->route('profile.show')->with('status', 'تم تحديث بياناتك الشخصية بنجاح.');
    }

    /**
     * The trip that is happening now and how to finish it, or null when there is none. A trip of an earlier day that
     * nobody finished doesn't count.
     */
    private function tripOfNow(User $user): ?string
    {
        $isDriver = $user->role === 'driver';

        $boarded = Booking::query()
            ->where('status', 'boarded')
            ->onDay(GazaTime::today())
            ->when(
                $isDriver,
                fn (Builder $query) => $query->whereIn('route_id', $user->driverRoutes()->select('id')),
                fn (Builder $query) => $query->where('rider_id', $user->id),
            )
            ->first();

        if ($boarded !== null) {
            $trip = $boarded->pickup_stop === null ? '' : " من {$boarded->pickup_stop} إلى {$boarded->dropoff_stop}";

            return $isDriver
                ? "معك الآن راكب{$trip}. أكّد وصوله في كشف الركاب، ثم عدّل بياناتك."
                : "أنت الآن في رحلة{$trip}. عدّل بياناتك بعد أن يؤكد السائق وصولك.";
        }

        $special = SpecialRequest::query()
            ->whereDate('departure_date', GazaTime::today())
            ->when(
                $isDriver,
                fn (Builder $query) => $query->acceptedFrom($user),
                fn (Builder $query) => $query->where('status', 'accepted')->where('rider_id', $user->id),
            )
            ->first();

        if ($special === null) {
            return null;
        }

        return "لديك مشوار خاص اليوم من {$special->origin_name} إلى {$special->destination_name}. ".($isDriver
            ? 'اضغط «إنهاء المشوار بعد الوصول» في صفحة المشاوير الخاصة، ثم عدّل بياناتك.'
            : 'عدّل بياناتك بعد أن يؤكد السائق انتهاءه، أو بعد أن تلغيه.');
    }
}

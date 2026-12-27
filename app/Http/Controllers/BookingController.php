<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\DemoBooking;
use App\Models\DriverRoute;
use App\Models\StreetPassenger;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\MishwarNotification;
use App\Services\GazaTime;
use App\Services\GazetteerService;
use App\Services\RouteDriftService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(
        protected RouteDriftService $driftService,
        protected GazetteerService $gazetteer,
    ) {}

    /**
     * Reserve a seat on a transit route.
     * Every booking of one vehicle waits for the one before it, so its seats are never sold twice.
     */
    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user->role === 'driver') {
            return response()->json([
                'ok' => false,
                'error' => 'حساب السائق مخصص لإدارة الرحلات واستقبال الركاب، ولا يمكن حجز مقاعد كراكب بنفس الحساب.',
            ], 403);
        }

        $validated = $request->validate([
            'route_id' => ['bail', 'required', 'integer', Rule::exists('driver_routes', 'id')->withoutTrashed()],
            'travel_date' => ['nullable', 'date', 'after_or_equal:'.GazaTime::today()->toDateString(), 'before_or_equal:'.GazaTime::today()->addDays(Booking::MAX_DAYS_AHEAD)->toDateString()],
            'seats' => ['nullable', 'integer', 'min:1', 'max:10'],
            'pickup_stop' => ['nullable', 'string', 'max:150'],
            'dropoff_stop' => ['nullable', 'string', 'max:150'],
            'client_mutation_id' => ['nullable', 'string', 'max:64'],
            'book_again' => ['nullable', 'boolean'],
        ], [
            'travel_date.after_or_equal' => 'مضى موعد هذه الرحلة. اختر اليوم أو يوماً بعده.',
            'travel_date.before_or_equal' => 'يمكنك الحجز حتى '.Booking::MAX_DAYS_AHEAD.' يوماً من اليوم. اختر يوماً أقرب.',
        ]);

        $seatsRequested = (int) ($validated['seats'] ?? 1);
        $mutationId = $validated['client_mutation_id'] ?? null;
        $travelDate = ! empty($validated['travel_date'])
            ? Carbon::parse($validated['travel_date'])->toDateString()
            : GazaTime::today()->toDateString();
        $isToday = ($travelDate === GazaTime::today()->toDateString());

        // Offline idempotency: If this mutation was already processed, return existing booking
        if ($mutationId) {
            $existing = Booking::where('rider_id', $user->id)
                ->where('client_mutation_id', $mutationId)
                ->with(['route.driver.vehicle'])
                ->first();

            if ($existing) {
                return response()->json([
                    'ok' => true,
                    'already_synced' => true,
                    'message' => 'تم استرجاع الحجز المؤكد مسبقاً',
                    'booking' => $this->formatBookingForRider($existing),
                ]);
            }
        }

        $upcomingBookings = Booking::where('rider_id', $user->id)
            ->where('status', 'confirmed')
            ->whereDate('travel_date', '>=', GazaTime::today())
            ->count();

        if ($upcomingBookings >= Booking::MAX_UPCOMING_PER_RIDER) {
            return response()->json([
                'ok' => false,
                'error' => 'لديك '.Booking::MAX_UPCOMING_PER_RIDER.' حجوزات قادمة، وهو الحد الأقصى. يمكنك الحجز من جديد بعد انتهاء إحدى رحلاتك.',
            ], 422);
        }

        return DB::transaction(function () use ($user, $validated, $seatsRequested, $mutationId, $travelDate, $isToday) {
            /** @var DriverRoute $route */
            $route = DriverRoute::query()->lockForUpdate()->findOrFail($validated['route_id']);
            $pickup = $validated['pickup_stop'] ?? $route->stops[0]['name'] ?? null;
            $dropoff = $validated['dropoff_stop'] ?? Arr::last($route->stops)['name'] ?? null;
            $closed = $this->gazetteer->closedReason($pickup, $dropoff);

            if ($closed !== null) {
                return response()->json(['ok' => false, 'error' => "{$closed} اختر محطة أخرى."], 422);
            }

            // The driver's other routes use the same vehicle, so locking this route alone is not enough
            $vehicle = Vehicle::with('driver.driverRoutes', 'driver.schedules')
                ->where('driver_id', $route->driver_id)
                ->lockForUpdate()
                ->first();
            $day = Carbon::parse($travelDate);
            $problem = $vehicle === null
                ? 'لا توجد مركبة على هذا الخط الآن. اختر مركبة أخرى.'
                : $vehicle->whyNotRunning($route, $day) ?? $route->whyNoTripBetween($pickup, $dropoff);

            if ($problem !== null) {
                return response()->json(['ok' => false, 'error' => $problem], 422);
            }

            $taken = Booking::query()
                ->whereIn('route_id', $vehicle->driver->driverRoutes->modelKeys())
                ->onDay($day)
                ->takingSeats()
                ->lockForUpdate()
                ->get();

            $freeSeats = $vehicle->freeSeats($taken->groupBy('route_id')->map->sum('seats'), StreetPassenger::seatsByDriver($day));

            if ($freeSeats < $seatsRequested) {
                return response()->json([
                    'ok' => false,
                    'error' => "عذراً، لم تتبقَ مقاعد كافية على هذه الرحلة (المقاعد المتاحة: {$freeSeats})",
                    'free_seats' => $freeSeats,
                ], 422);
            }

            $sameTrip = $taken->where('rider_id', $user->id)
                ->where('route_id', $route->id)
                ->where('pickup_stop', $pickup)
                ->where('dropoff_stop', $dropoff);

            if ($sameTrip->isNotEmpty() && ! ($validated['book_again'] ?? false)) {
                return response()->json([
                    'ok' => false,
                    'already_booked' => true,
                    'error' => "لديك حجز على هذه الرحلة في اليوم نفسه، وعدد مقاعده {$sameTrip->sum('seats')}.",
                ], 409);
            }

            // The fare always comes from the driver's own stops, never from the rider's phone
            $fare = $route->calculateSegmentFare($pickup, $dropoff, $seatsRequested);

            /** @var Booking $booking */
            $booking = Booking::create([
                'rider_id' => $user->id,
                'route_id' => $route->id,
                'travel_date' => $travelDate,
                'seats' => $seatsRequested,
                'pickup_stop' => $pickup,
                'dropoff_stop' => $dropoff,
                'fare_ils' => $fare,
                'status' => 'confirmed',
                'client_mutation_id' => $mutationId,
            ]);

            $booking->load(['route.driver.vehicle']);

            // Notify driver of the new booking
            $driver = $route->driver;
            if ($driver) {
                $dateLabel = $isToday ? 'اليوم' : "يوم {$travelDate}";
                $notifTitle = $isToday ? 'حجز مقعد جديد' : 'حجز مسبق جديد';
                $driver->notify(new MishwarNotification(
                    title: $notifTitle,
                    message: "حجز {$user->name} على رحلتك {$dateLabel}، من {$booking->pickup_stop} إلى {$booking->dropoff_stop}. المقاعد: {$seatsRequested}.",
                    type: 'booking',
                    icon: $isToday ? 'van' : 'week',
                    actionUrl: route('driver.manifest', ['date' => $travelDate]),
                    extra: ['booking_id' => $booking->id, 'travel_date' => $travelDate],
                    phoneUntil: GazaTime::endOf($booking->day()),
                ));
            }

            return response()->json([
                'ok' => true,
                'message' => 'تم تأكيد حجزك بنجاح',
                'booking' => $this->formatBookingForRider($booking),
            ], 201);
        });
    }

    /**
     * Get pre-formatted bookings collection for a rider.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getRiderBookings(User $user): Collection
    {
        return Booking::where('rider_id', $user->id)
            ->with(['route.driver.vehicle', 'locationShare'])
            ->latest()
            ->get()
            ->map(fn (Booking $b) => $this->formatBookingForRider($b));
    }

    /**
     * Render the rider's bookings page with preloaded initial bookings.
     */
    public function riderBookingsPage(): View
    {
        $user = Auth::user();
        $initialBookings = $this->getRiderBookings($user);

        return view('rider.bookings', [
            'initialBookings' => $initialBookings,
            'offersAlerts' => $initialBookings->isNotEmpty(),
            'demoBookings' => DemoBooking::query()->where('rider_id', $user->id)->madeToday()->latest('id')->get(),
        ]);
    }

    /**
     * Get the authenticated rider's bookings with driver contact and drift warning.
     */
    public function riderBookings(): JsonResponse
    {
        $user = Auth::user();

        if ($user->role === 'driver') {
            return response()->json(['error' => 'حساب الراكب مطلوب'], 403);
        }

        $bookings = $this->getRiderBookings($user);

        return response()->json([
            'ok' => true,
            'count' => $bookings->count(),
            'bookings' => $bookings,
        ]);
    }

    /**
     * Driver views manifest of booked riders for pre-trip confirmation.
     */
    public function driverManifest(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $dateParam = trim((string) $request->query('date', ''));
        $targetDate = $dateParam !== '' ? $dateParam : GazaTime::today()->toDateString();
        try {
            $parsedDate = Carbon::parse($targetDate);
        } catch (\Exception $e) {
            $parsedDate = GazaTime::today();
            $targetDate = $parsedDate->toDateString();
        }

        $dayOfWeek = $parsedDate->dayOfWeek;
        $isToday = GazaTime::isToday($parsedDate);

        $route = $user->routeOn($dayOfWeek);

        if (! $route) {
            return response()->json(['error' => 'لا يوجد مسار مسجل للسائق'], 404);
        }

        $onThisVehicle = Booking::query()->whereIn('route_id', $user->driverRoutes->modelKeys());
        $ofThisDay = (clone $onThisVehicle)
            ->onDay($parsedDate)
            ->with(['rider', 'locationShare', 'route'])
            ->latest('id')
            ->get()
            ->sort(fn (Booking $a, Booking $b): int => [$a->route->first_trip_time, $a->route_id] <=> [$b->route->first_trip_time, $b->route_id])
            ->values();

        $bookings = $ofThisDay
            ->map(function (Booking $b) {
                // Privacy Enforcement: phone unlocked if status is confirmed, boarded, or completed
                $canCall = in_array($b->status, ['confirmed', 'boarded', 'completed']);
                $share = $b->locationShare;

                return [
                    'id' => $b->id,
                    'rider_id' => $b->rider_id,
                    'rider_name' => $b->rider->name,
                    'rider_phone' => $canCall ? $b->rider->phone : null,
                    'can_call' => $canCall,
                    'seats' => $b->seats,
                    'travel_date' => $b->travel_date ? Carbon::parse($b->travel_date)->toDateString() : GazaTime::at($b->created_at)->toDateString(),
                    'route_name' => $b->route->name,
                    'pickup_stop' => $b->pickup_stop,
                    'dropoff_stop' => $b->dropoff_stop,
                    'closed_stop_reason' => $this->closedStopReason($b),
                    'fare_ils' => $b->fare_ils,
                    'status' => $b->status,
                    'status_arabic' => $b->status_arabic,
                    'cancellation_reason' => $b->cancellation_reason,
                    'created_at' => $b->created_at->toISOString(),
                    'location_share' => $share ? [
                        'id' => $share->id,
                        'status' => $share->status,
                        'status_arabic' => $share->status_arabic,
                        'is_active' => $share->isActive(),
                        'nearest_stop' => $share->isActive() && $share->last_latitude !== null
                            ? $this->driftService->nearestStopName($b->route, $share->last_latitude, $share->last_longitude)
                            : null,
                        'last_latitude' => $share->isActive() ? $share->last_latitude : null,
                        'last_longitude' => $share->isActive() ? $share->last_longitude : null,
                        'last_shared_at' => $share->last_shared_at?->toISOString(),
                    ] : null,
                ];
            });

        $takenByRoute = $ofThisDay->whereIn('status', Booking::TAKING_SEATS)->groupBy('route_id')->map->sum('seats');
        $streetByDriver = StreetPassenger::seatsByDriver($parsedDate);

        return response()->json([
            'ok' => true,
            'route_id' => $route->id,
            'route_name' => $route->name,
            'target_date' => $targetDate,
            'is_today' => $isToday,
            'today_count' => (clone $onThisVehicle)->takingSeats()->onDay(GazaTime::today())->count(),
            'tomorrow_count' => (clone $onThisVehicle)->takingSeats()->onDay(GazaTime::today()->addDay())->count(),
            'is_trip_active' => (bool) $route->is_trip_active,
            'booked_seats' => $takenByRoute->sum(),
            'street_seats' => (int) $streetByDriver->get($user->id, 0),
            'free_seats' => $user->vehicle?->freeSeats($takenByRoute, $streetByDriver) ?? 0,
            'manifest' => $bookings,
        ]);
    }

    /**
     * The rider cancels their own booking. The phone may ask twice when the first answer was lost.
     */
    public function cancelByRider(int $id): JsonResponse
    {
        $user = Auth::user();

        /** @var Booking $booking */
        $booking = Booking::with('route.driver.vehicle')->findOrFail($id);

        if ($booking->rider_id !== $user->id) {
            return response()->json(['error' => 'غير مصرح لك بإلغاء هذا الحجز'], 403);
        }

        if ($booking->status !== 'cancelled_by_rider') {
            $problem = $booking->whyNotCancellable();

            if ($problem !== null || ! $booking->moveOn('confirmed', ['status' => 'cancelled_by_rider'])) {
                return response()->json(['ok' => false, 'error' => $problem ?? $booking->whyNotCancellable()], 422);
            }

            $day = $booking->day()->toDateString();
            $booking->route->driver->notify(new MishwarNotification(
                title: 'ألغى راكب حجزه',
                message: "ألغى الراكب {$user->name} حجزه ليوم {$day} ({$booking->pickup_stop} إلى {$booking->dropoff_stop}). المقاعد التي عادت متاحة: {$booking->seats}.",
                type: 'booking',
                icon: 'warn',
                actionUrl: route('driver.manifest', ['date' => $day]),
                extra: ['booking_id' => $booking->id, 'status' => $booking->status],
                phoneUntil: GazaTime::endOf($booking->day()),
            ));
        }

        return response()->json([
            'ok' => true,
            'message' => 'أُلغي حجزك وأخبرنا السائق.',
            'booking' => $this->formatBookingForRider($booking),
        ]);
    }

    /**
     * Driver cancels an unready rider before starting the trip.
     */
    public function cancelByDriver(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();

        /** @var Booking $booking */
        $booking = Booking::with('route')->findOrFail($id);

        if ($booking->route->driver_id !== $user->id) {
            return response()->json(['error' => 'غير مصرح لك بإلغاء هذا الحجز'], 403);
        }

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? 'تم إلغاء حجزك من قِبل السائق لعدم الجاهزية عند بدء الرحلة';

        if (! $booking->moveOn('confirmed', ['status' => 'cancelled_by_driver', 'cancellation_reason' => $reason])) {
            return $this->refuseStep($booking, 'لا يمكن إلغاء هذا الحجز.');
        }

        // Notify rider of cancellation
        $rider = $booking->rider;
        if ($rider) {
            $rider->notify(new MishwarNotification(
                title: 'إلغاء الحجز من قِبل السائق',
                message: "تم إلغاء حجزك على رحلة {$booking->route->name}. السبب: {$reason}",
                type: 'booking',
                icon: 'warn',
                actionUrl: route('rider.bookings'),
                extra: ['booking_id' => $booking->id, 'status' => 'cancelled_by_driver'],
                phoneUntil: GazaTime::endOf($booking->day()),
            ));
        }

        return response()->json([
            'ok' => true,
            'message' => 'تم إلغاء الحجز لعدم جاهزية الراكب',
            'booking_id' => $booking->id,
            'status' => 'cancelled_by_driver',
        ]);
    }

    /**
     * Driver marks rider confirmed / boarded at pickup.
     */
    public function confirmByDriver(int $id): JsonResponse
    {
        $user = Auth::user();

        /** @var Booking $booking */
        $booking = Booking::with('route')->findOrFail($id);

        if ($booking->route->driver_id !== $user->id) {
            return response()->json(['error' => 'غير مصرح لك بتأكيد هذا الحجز'], 403);
        }

        if ($booking->status !== 'confirmed') {
            return $this->refuseStep($booking, 'لا يمكن تأكيد الصعود.');
        }

        // Bookings saved before travel dates existed have none and count as today's
        if ($booking->travel_date && ! GazaTime::isToday($booking->travel_date)) {
            return response()->json(['ok' => false, 'error' => 'يمكنك تأكيد الصعود في يوم الرحلة فقط.'], 422);
        }

        if (! $booking->moveOn('confirmed', ['status' => 'boarded'])) {
            return $this->refuseStep($booking, 'لا يمكن تأكيد الصعود.');
        }

        // Notify rider of confirmed boarding
        $rider = $booking->rider;
        if ($rider) {
            $rider->notify(new MishwarNotification(
                title: 'تم تأكيد صعودك للمركبة',
                message: "أكد السائق {$user->name} صعودك للمركبة. نتمنى لك رحلة آمنة ومريحة.",
                type: 'booking',
                icon: 'check',
                actionUrl: route('rider.bookings'),
                extra: ['booking_id' => $booking->id, 'status' => 'boarded']
            ));
        }

        return response()->json([
            'ok' => true,
            'message' => 'تم تأكيد صعود الراكب للمركبة بنجاح',
            'booking_id' => $booking->id,
            'status' => 'boarded',
            'status_arabic' => 'تم الصعود للمركبة',
        ]);
    }

    /**
     * Driver marks a boarded rider's trip as completed after reaching the destination,
     * and may record the amount that was really collected.
     */
    public function completeBooking(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();

        /** @var Booking $booking */
        $booking = Booking::with('route')->findOrFail($id);

        if ($booking->route->driver_id !== $user->id) {
            return response()->json(['error' => 'غير مصرح لك بإنهاء هذا الحجز'], 403);
        }

        if ($booking->status !== 'boarded') {
            return $this->refuseStep($booking, 'لا يمكن إنهاء هذه الرحلة قبل تأكيد صعود الراكب.');
        }

        $validated = $request->validate([
            'fare_ils' => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ]);

        $updates = ['status' => 'completed'];

        if (isset($validated['fare_ils']) && is_numeric($validated['fare_ils'])) {
            $updates['fare_ils'] = (float) $validated['fare_ils'];
        } elseif ($booking->fare_ils === null) {
            $updates['fare_ils'] = $booking->route->calculateSegmentFare(
                $booking->pickup_stop,
                $booking->dropoff_stop,
                max(1, (int) $booking->seats)
            );
        }

        if (! $booking->moveOn('boarded', $updates)) {
            return $this->refuseStep($booking, 'لا يمكن إنهاء هذه الرحلة قبل تأكيد صعود الراكب.');
        }

        // Notify rider to rate the trip
        $rider = $booking->rider;
        if ($rider) {
            $rider->notify(new MishwarNotification(
                title: 'اكتملت رحلتك بنجاح!',
                message: "وصلت بالسلامة مع السائق {$booking->route?->driver?->name}. شاركنا تقييمك للرحلة لمساعدتنا في تحسين الخدمة.",
                type: 'rating',
                icon: 'star',
                actionUrl: route('rides.history'),
                extra: ['booking_id' => $booking->id]
            ));
        }

        return response()->json([
            'ok' => true,
            'message' => 'تم إنهاء الرحلة وتأكيد الوصول بنجاح',
            'booking_id' => $booking->id,
            'status' => 'completed',
            'status_arabic' => 'مكتمل',
        ]);
    }

    /**
     * Refuse a step this booking cannot take. A booking only moves from confirmed to boarded
     * to completed, or from confirmed to cancelled.
     */
    private function refuseStep(Booking $booking, string $reason): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => "{$reason} حالة الحجز الآن: {$booking->status_arabic}.",
        ], 422);
    }

    /**
     * Why a stop of this booking closed after it was booked. Only matters while the trip is still ahead or under way.
     */
    private function closedStopReason(Booking $booking): ?string
    {
        return in_array($booking->status, ['confirmed', 'boarded'])
            ? $this->gazetteer->closedReason($booking->pickup_stop, $booking->dropoff_stop)
            : null;
    }

    /**
     * Format a booking payload for the rider, applying strict privacy gating.
     *
     * @return array<string, mixed>
     */
    protected function formatBookingForRider(Booking $booking): array
    {
        $route = $booking->route;
        $driver = $route?->driver;
        $vehicle = $driver?->vehicle;

        // Route drift calculation ONLY needed for active rides (confirmed or boarded)
        $isRideActive = in_array($booking->status, ['confirmed', 'boarded']);
        $driftInfo = ($isRideActive && $route) ? $this->driftService->checkDrift($route) : ['drifting' => false];

        // Privacy Rule: driver phone is disclosed when booking is confirmed, boarded, or completed
        $driverPhone = in_array($booking->status, ['confirmed', 'boarded', 'completed']) ? $driver?->phone : null;

        $locationShare = $booking->locationShare;
        $isLive = $isRideActive && $route?->hasLivePosition();

        return [
            'id' => $booking->id,
            'travel_date' => $booking->travel_date ? Carbon::parse($booking->travel_date)->toDateString() : GazaTime::at($booking->created_at)->toDateString(),
            'status' => $booking->status,
            'status_arabic' => $booking->status_arabic,
            'cancellation_reason' => $booking->cancellation_reason,
            'can_cancel' => $booking->whyNotCancellable() === null,
            'seats' => $booking->seats,
            'pickup_stop' => $booking->pickup_stop,
            'dropoff_stop' => $booking->dropoff_stop,
            'closed_stop_reason' => $this->closedStopReason($booking),
            'fare_ils' => $booking->fare_ils,
            'created_at' => $booking->created_at->toISOString(),
            'route' => $route ? [
                'id' => $route->id,
                'name' => $route->name,
                'is_trip_active' => $isLive,
                'last_landmark' => $isLive ? $route->last_landmark : null,
                'last_position_at' => $isLive ? $route->last_position_at->toISOString() : null,
                'position_age_arabic' => $isLive ? $route->position_age_arabic : null,
                'is_two_way' => $route->isTwoWay(),
                'active_direction' => $route->active_direction,
                'stops' => $isRideActive ? array_map(fn (array $stop): array => Arr::only($stop, ['name', 'status']), $route->stops) : [],
                'drifting' => $driftInfo['drifting'],
                'drift_alert' => $driftInfo['alert'] ?? null,
            ] : null,
            'driver' => $driver ? [
                'name' => $driver->name,
                'phone' => $driverPhone,
                'can_call' => ! empty($driverPhone),
            ] : null,
            'vehicle' => $vehicle ? [
                'type' => $vehicle->type,
                'type_arabic' => $vehicle->type_arabic,
            ] : null,
            'location_share' => $locationShare ? [
                'id' => $locationShare->id,
                'status' => $locationShare->status,
                'status_arabic' => $locationShare->status_arabic,
                'is_active' => $locationShare->isActive(),
                'expires_at' => $locationShare->expires_at->toISOString(),
            ] : null,
        ];
    }
}

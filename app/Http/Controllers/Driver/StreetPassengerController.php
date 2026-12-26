<?php

namespace App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\SpecialRequest;
use App\Models\StreetPassenger;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\GazaTime;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class StreetPassengerController extends Controller
{
    /**
     * Today's street passengers, where the riders of today's route get on and off, and what all other passengers paid today.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        abort_if($driver->role !== 'driver', 403);

        $today = GazaTime::today();
        $app = Booking::query()
            ->whereIn('route_id', $driver->driverRoutes()->withTrashed()->select('id'))
            ->where('status', 'completed')
            ->whereDate('travel_date', $today)
            ->get(['seats', 'fare_ils']);
        $private = SpecialRequest::query()
            ->where('status', 'completed')
            ->whereDate('departure_date', $today)
            ->whereHas('acceptedOffer', fn ($offer) => $offer->where('driver_id', $driver->id))
            ->with('acceptedOffer')
            ->get();

        return response()->json([
            'ok' => true,
            'day' => $today->toDateString(),
            'passengers' => StreetPassenger::query()
                ->where('driver_id', $driver->id)
                ->whereDate('travel_date', $today)
                ->oldest('id')
                ->get()
                ->map($this->forDriver(...)),
            'free_seats' => $driver->vehicle ? $this->seats($driver->vehicle)['free'] : null,
            'rides' => Booking::query()
                ->where('route_id', $driver->todaysRoute()?->id)
                ->whereIn('status', [...Booking::TAKING_SEATS, 'completed'])
                ->onDay($today)
                ->get()
                ->map(fn (Booking $booking): array => [
                    'from' => $booking->pickup_stop,
                    'to' => $booking->dropoff_stop,
                    'seats' => $booking->seats,
                    'status' => $booking->status,
                ]),
            'app' => [
                'passengers' => (int) $app->sum('seats'),
                'ils' => round((float) $app->sum('fare_ils'), 2),
                'without_amount' => $app->whereNull('fare_ils')->count(),
            ],
            'private' => [
                'trips' => $private->count(),
                'ils' => round((float) $private->sum('acceptedOffer.price_ils'), 2),
            ],
        ], options: JSON_UNESCAPED_UNICODE);
    }

    /**
     * Save a new entry, or what changed in one. The phone may send a message twice, or an older one after a newer one, so
     * only a higher revision changes anything.
     */
    public function store(Request $request): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        abort_if($driver->role !== 'driver', 403);

        if ($driver->vehicle === null) {
            return response()->json(['ok' => false, 'error' => 'سجّل مركبتك أولاً، لنعرف عدد مقاعدها.'], 422);
        }

        $validated = $this->validated($request, $driver->vehicle->seat_count);

        return DB::transaction(function () use ($driver, $validated): JsonResponse {
            // A booking locks the vehicle too, so both always count the seats one after the other
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($driver->vehicle->id);
            $passenger = StreetPassenger::withTrashed()->firstOrNew(
                ['driver_id' => $driver->id, 'key' => $validated['key']],
                ['travel_date' => Carbon::parse($validated['day'])],
            );

            if (! $passenger->exists && ! isset($validated['seats'])) {
                return response()->json(['ok' => false, 'error' => 'لم نجد هذا الراكب. أضفه من جديد.'], 422);
            }

            $before = $passenger->exists ? $passenger->seats - $passenger->got_off : 0;

            if ($validated['revision'] > (int) $passenger->revision) {
                $passenger->fill(Arr::except($validated, ['key', 'day', 'is_removed']));
                $passenger->got_off = min($passenger->got_off, $passenger->seats);

                if ($validated['is_removed'] ?? false) {
                    $passenger->fill(['name' => null, 'phone' => null])->setAttribute('deleted_at', now());
                }

                $passenger->save();
            }

            $seats = $this->seats($vehicle);
            $hasMorePeople = $passenger->seats - $passenger->got_off > $before;

            return response()->json([
                'ok' => true,
                'passenger' => $passenger->trashed() ? null : $this->forDriver($passenger),
                'free_seats' => $seats['free'],
                'warning' => $hasMorePeople && $vehicle->seat_count < $seats['booked'] + $seats['street']
                    ? "سجّلنا الراكب، لكن الركاب والحجوزات أكثر من مقاعد مركبتك. المقاعد: {$vehicle->seat_count}، ركاب بدون حجز: {$seats['street']}، محجوزة في التطبيق: {$seats['booked']}."
                    : null,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, int $seatCount): array
    {
        $today = GazaTime::today();

        return $request->validate([
            'key' => ['bail', 'required', 'string', 'max:36'],
            'revision' => ['bail', 'required', 'integer', 'min:1', 'max:1000000'],
            'day' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$today->copy()->subDays(StreetPassenger::MAX_DAYS_LATE)->toDateString(), 'before_or_equal:'.$today->toDateString()],
            'seats' => ['bail', 'sometimes', 'required', 'integer', 'min:1', "max:{$seatCount}"],
            'got_off' => ['bail', 'sometimes', 'required', 'integer', 'min:0', 'max:1000'],
            'paid_ils' => ['bail', 'nullable', 'numeric', 'min:0', 'max:9999'],
            'paid_by' => ['nullable', 'in:cash,bank'],
            'name' => ['bail', 'nullable', 'string', 'max:60'],
            'phone' => ['bail', 'nullable', 'string', 'regex:/^\+?\d[\d ]{6,18}$/'],
            'is_removed' => ['boolean'],
        ], [
            'key.*' => 'لم يصل هذا الراكب كاملاً. أضفه من جديد.',
            'revision.*' => 'لم يصل هذا الراكب كاملاً. أضفه من جديد.',
            'day.before_or_equal' => 'تاريخ هاتفك بعد تاريخ اليوم في غزة. صحّح تاريخ الهاتف ثم أضف الراكب.',
            'day.*' => 'مضى على هذا الراكب أكثر من '.StreetPassenger::MAX_DAYS_LATE.' أيام، فلا يمكن تسجيله.',
            'seats.max' => "مقاعد مركبتك {$seatCount}. اكتب عدداً لا يزيد عنها.",
            'seats.*' => 'اكتب عدد الركاب، واحداً أو أكثر.',
            'got_off.*' => 'اكتب كم راكباً نزل.',
            'paid_ils.*' => 'اكتب المبلغ بالأرقام، من 0 إلى 9999 شيكل.',
            'paid_by.*' => 'اختر نقداً أو بنك.',
            'name.*' => 'اكتب اسماً لا يزيد عن 60 حرفاً.',
            'phone.*' => 'اكتب رقم الهاتف بالأرقام، مثل 0599123456.',
        ]);
    }

    /**
     * @return array{street: int, booked: int, free: int}
     */
    private function seats(Vehicle $vehicle): array
    {
        $street = StreetPassenger::seatsByDriver(GazaTime::today());
        $bookedByRoute = Booking::query()
            ->whereIn('route_id', $vehicle->driver->driverRoutes->modelKeys())
            ->onDay(GazaTime::today())
            ->takingSeats()
            ->get()
            ->groupBy('route_id')
            ->map->sum('seats');

        return [
            'street' => (int) $street->get($vehicle->driver_id, 0),
            'booked' => (int) $bookedByRoute->sum(),
            'free' => $vehicle->freeSeats($bookedByRoute, $street),
        ];
    }

    /**
     * One entry for its driver, without the details nobody filled in: a full day stays small on weak internet.
     *
     * @return array<string, mixed>
     */
    private function forDriver(StreetPassenger $passenger): array
    {
        return array_filter([
            'key' => $passenger->key,
            'revision' => $passenger->revision,
            'seats' => $passenger->seats,
            'got_off' => $passenger->got_off,
            'paid_ils' => $passenger->paid_ils === null ? null : (float) $passenger->paid_ils,
            'paid_by' => $passenger->paid_by,
            'name' => $passenger->name,
            'phone' => $passenger->phone,
        ], fn (mixed $value): bool => $value !== null);
    }
}

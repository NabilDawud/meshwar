<?php

namespace App\Http\Controllers;

use App\Models\DemoBooking;
use App\Models\DemoMode;
use App\Services\DemoCars;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DemoBookingController extends Controller
{
    /**
     * Book a demo car, to try how booking works. Nobody is told about it and no real seat is taken.
     */
    public function store(Request $request, DemoCars $demo): JsonResponse
    {
        $rider = $request->user();

        if ($rider->role !== 'rider') {
            return $this->refuse('الحجز التجريبي متاح لحساب الراكب فقط.', 403);
        }

        $wanted = $request->validate([
            'car' => ['required', 'integer'],
            'travel_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'seats' => ['required', 'integer', 'min:1'],
            'pickup_stop' => ['required', 'string', 'max:150'],
            'dropoff_stop' => ['required', 'string', 'max:150'],
        ]);

        return DB::transaction(function () use ($rider, $wanted, $demo): JsonResponse {
            // Turning the demo off waits for this booking and then deletes it with the others
            DemoMode::query()->sharedLock()->sole();

            $car = $demo->forRiders($wanted['pickup_stop'], $wanted['dropoff_stop'])->firstWhere('id', (int) $wanted['car']);

            if ($car === null) {
                return $this->refuse('لم تعد هذه السيارة التجريبية متاحة. حدّث الصفحة.');
            }

            if ($wanted['seats'] > $car['seat_count']) {
                return $this->refuse("عدد مقاعد هذه السيارة التجريبية: {$car['seat_count']}.");
            }

            if (DemoBooking::query()->where('rider_id', $rider->id)->madeToday()->count() >= DemoBooking::MAX_PER_DAY) {
                return $this->refuse('جرّبت الحجز '.DemoBooking::MAX_PER_DAY.' مرات اليوم، وهو الحد الأقصى. يمكنك التجربة من جديد غداً.');
            }

            DemoBooking::create([
                'rider_id' => $rider->id,
                'route_name' => $car['route_name'],
                'travel_date' => $wanted['travel_date'],
                'seats' => $wanted['seats'],
                'pickup_stop' => $wanted['pickup_stop'],
                'dropoff_stop' => $wanted['dropoff_stop'],
                'fare_ils' => $demo->fare($car, $wanted['pickup_stop'], $wanted['dropoff_stop']) * $wanted['seats'],
            ]);

            return response()->json(['ok' => true], 201);
        });
    }

    private function refuse(string $reason, int $status = 422): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $reason], $status);
    }
}

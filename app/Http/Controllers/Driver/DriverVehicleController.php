<?php

namespace App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehiclePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DriverVehicleController extends Controller
{
    /**
     * Get the authenticated driver's vehicle.
     */
    public function show(): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $vehicle = $user->vehicle;

        return response()->json([
            'ok' => true,
            'vehicle' => $vehicle,
            'has_vehicle' => $vehicle !== null,
        ]);
    }

    /**
     * Store or update the authenticated driver's single vehicle.
     * Enforces the 1:1 driver to vehicle rule.
     */
    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:car,bus,ajala'],
            'seat_count' => ['required', 'integer', 'min:1', 'max:60'],
            'license_plate' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'in:active,maintenance'],
            'photos' => ['nullable', 'array', 'max:4'],
        ], [
            'type.required' => 'نوع المركبة مطلوب (عجلة أو سيارة أو باص).',
            'type.in' => 'نوع المركبة غير صالح.',
            'seat_count.required' => 'عدد المقاعد مطلوب.',
            'seat_count.min' => 'عدد المقاعد يجب أن يكون مقعداً واحداً على الأقل.',
            'seat_count.max' => 'عدد المقاعد لا يتجاوز 60 مقعداً.',
            'photos.max' => 'الحد الأقصى للصور هو 4 صور.',
        ]);

        $mayStay = [...Vehicle::SAMPLE_PHOTOS, ...$user->vehicle?->photoFiles()->get(['hash'])->map->address() ?? []];
        $addresses = [];
        $newPhotos = [];
        foreach (array_values($validated['photos'] ?? []) as $index => $photo) {
            if (! in_array($photo, $mayStay, true)) {
                $newPhotos[] = $newPhoto = VehiclePhoto::fromForm($photo) ?? throw ValidationException::withMessages([
                    'photos' => 'الصورة رقم '.($index + 1).' غير مقبولة. احذفها واختر صورة JPEG أو PNG أو WebP لا تزيد عن 1 ميجابايت.',
                ]);
                $photo = $newPhoto->address();
            }

            $addresses[] = $photo;
        }

        $vehicle = DB::transaction(function () use ($user, $validated, $addresses, $newPhotos): Vehicle {
            $vehicle = Vehicle::updateOrCreate(
                ['driver_id' => $user->id],
                [
                    'type' => $validated['type'],
                    'seat_count' => $validated['seat_count'],
                    'license_plate' => $validated['license_plate'] ?? null,
                    'status' => $validated['status'] ?? 'active',
                    'photos' => $addresses,
                ]
            );

            foreach ($newPhotos as $photo) {
                $vehicle->photoFiles()->firstOrCreate(['hash' => $photo->hash], $photo->only('type', 'content'));
            }
            $vehicle->photoFiles()->whereNotIn('hash', array_map(basename(...), $addresses))->delete();

            return $vehicle;
        });

        return response()->json([
            'ok' => true,
            'message' => 'تم حفظ بيانات المركبة بنجاح',
            'vehicle' => $vehicle,
        ]);
    }
}

<?php

namespace App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DriverVehicleController extends Controller
{
    /**
     * The vehicle page shrinks a photo to 1200 pixels, which is usually under 400 KB.
     */
    private const int MAX_PHOTO_BYTES = 1024 * 1024;

    private const int MAX_PHOTO_PIXELS = 2000;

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

        $photos = [];
        foreach (array_values($validated['photos'] ?? []) as $index => $photo) {
            $photos[] = $this->realPhoto($photo) ?? throw ValidationException::withMessages([
                'photos' => 'الصورة رقم '.($index + 1).' غير مقبولة. احذفها واختر صورة JPEG أو PNG أو WebP لا تزيد عن 1 ميجابايت.',
            ]);
        }

        $vehicle = Vehicle::updateOrCreate(
            ['driver_id' => $user->id],
            [
                'type' => $validated['type'],
                'seat_count' => $validated['seat_count'],
                'license_plate' => $validated['license_plate'] ?? null,
                'status' => $validated['status'] ?? 'active',
                'photos' => $photos,
            ]
        );

        return response()->json([
            'ok' => true,
            'message' => 'تم حفظ بيانات المركبة بنجاح',
            'vehicle' => $vehicle,
        ]);
    }

    /**
     * Return the photo as it can be saved and shown to riders, or null when it isn't a real photo.
     * Its type is read from the picture itself and the text is rebuilt here, so nothing else can come with it.
     */
    private function realPhoto(mixed $photo): ?string
    {
        if (in_array($photo, Vehicle::SAMPLE_PHOTOS, true)) {
            return $photo;
        }

        if (! is_string($photo) || ! str_starts_with($photo, 'data:image/')) {
            return null;
        }

        $picture = base64_decode(Str::after($photo, ';base64,'), true);

        if ($picture === false || strlen($picture) > self::MAX_PHOTO_BYTES) {
            return null;
        }

        $details = @getimagesizefromstring($picture);

        if (
            $details === false
            || ! in_array($details['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            || max($details[0], $details[1]) > self::MAX_PHOTO_PIXELS
        ) {
            return null;
        }

        return "data:{$details['mime']};base64,".base64_encode($picture);
    }
}

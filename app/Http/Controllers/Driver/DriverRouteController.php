<?php

namespace App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Models\DriverRoute;
use App\Services\GazetteerService;
use App\Services\RouteDriftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class DriverRouteController extends Controller
{
    /**
     * List all saved routes belonging to the authenticated driver.
     */
    public function index(): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $routes = $user->driverRoutes()->orderBy('id', 'asc')->get();

        return response()->json([
            'ok' => true,
            'count' => $routes->count(),
            'routes' => $routes,
        ]);
    }

    /**
     * Get the authenticated driver's primary route.
     */
    public function show(): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $route = $user->driverRoute;

        return response()->json([
            'ok' => true,
            'route' => $route,
            'has_route' => $route !== null,
        ]);
    }

    /**
     * Store or update the authenticated driver's single main route with ordered stops and leg fares.
     */
    public function store(Request $request, GazetteerService $gazetteer): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'first_trip_time' => ['required', 'string', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/'],
            'status' => ['nullable', 'string', 'in:on_route,temporary_route,off_route,skip_work'],
            'is_two_way' => ['nullable', 'boolean'],
            'stops' => ['required', 'array', 'min:2', 'max:30'],
            'stops.*.order' => ['required', 'integer'],
            'stops.*.id' => ['nullable', 'string'],
            'stops.*.name' => ['required', 'string', 'max:150'],
            'stops.*.fare_ils' => ['nullable', 'numeric', 'min:0', 'max:999'],
        ], [
            'name.required' => 'اسم مسار الخط مطلوب.',
            'first_trip_time.required' => 'توقيت أول رحلة صباحية مطلوب.',
            'stops.required' => 'يجب تحديد محطات الخط.',
            'stops.min' => 'يجب اختيار محطتين على الأقل (نقطة بداية ونقطة نهاية).',
            'stops.max' => 'الحد الأقصى هو 30 محطة في الخط الواحد.',
            'stops.*.fare_ils.numeric' => 'اكتب أجرة المقطع بالأرقام فقط.',
            'stops.*.fare_ils.max' => 'أجرة المقطع لا تزيد عن 999 شيكل.',
        ]);

        $validated['stops'] = $this->stopsFromOurList($validated['stops'], $gazetteer);
        $validated['start_point'] = $validated['stops'][0]['name'];

        $routeId = $request->input('id');
        $isNewRoute = $request->boolean('new_route', false);

        if (! $routeId && $isNewRoute && $user->driverRoutes()->count() >= DriverRoute::MAX_PER_DRIVER) {
            throw ValidationException::withMessages([
                'new_route' => 'لديك '.DriverRoute::MAX_PER_DRIVER.' خطوط سير، وهو الحد الأقصى. احذف خطاً قديماً لتضيف خطاً جديداً.',
            ]);
        }

        if ($routeId) {
            $route = DriverRoute::where('driver_id', $user->id)->findOrFail($routeId);
            $route->update([
                'name' => $validated['name'],
                'start_point' => $validated['start_point'],
                'first_trip_time' => $validated['first_trip_time'],
                'status' => $validated['status'] ?? 'on_route',
                'is_two_way' => $request->has('is_two_way') ? $request->boolean('is_two_way') : true,
                'stops' => $validated['stops'],
            ]);
        } elseif ($isNewRoute) {
            $route = DriverRoute::create([
                'driver_id' => $user->id,
                'name' => $validated['name'],
                'start_point' => $validated['start_point'],
                'first_trip_time' => $validated['first_trip_time'],
                'status' => $validated['status'] ?? 'on_route',
                'is_active' => $user->driverRoutes()->where('is_active', true)->doesntExist(),
                'is_two_way' => $request->has('is_two_way') ? $request->boolean('is_two_way') : true,
                'stops' => $validated['stops'],
            ]);
        } else {
            $route = $user->driverRoute ?? $user->driverRoutes()->first();
            if ($route) {
                $route->update([
                    'name' => $validated['name'],
                    'start_point' => $validated['start_point'],
                    'first_trip_time' => $validated['first_trip_time'],
                    'status' => $validated['status'] ?? 'on_route',
                    'is_two_way' => $request->has('is_two_way') ? $request->boolean('is_two_way') : true,
                    'stops' => $validated['stops'],
                ]);
            } else {
                $route = DriverRoute::create([
                    'driver_id' => $user->id,
                    'name' => $validated['name'],
                    'start_point' => $validated['start_point'],
                    'first_trip_time' => $validated['first_trip_time'],
                    'status' => $validated['status'] ?? 'on_route',
                    'is_active' => true,
                    'is_two_way' => $request->has('is_two_way') ? $request->boolean('is_two_way') : true,
                    'stops' => $validated['stops'],
                ]);
            }
        }

        return response()->json([
            'ok' => true,
            'message' => 'تم حفظ خط السير والمحطات بنجاح',
            'route' => $route,
        ]);
    }

    /**
     * Take the name and place of every stop from our own list. The phone only says which stops, in what order
     * and at what fare, so nobody can put a made-up place or their own text on the map.
     *
     * @param  list<array<string, mixed>>  $stops
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function stopsFromOurList(array $stops, GazetteerService $gazetteer): array
    {
        return array_map(function (array $stop) use ($gazetteer): array {
            $known = $gazetteer->find($stop['id'] ?? null, $stop['name']);

            if ($known === null) {
                throw ValidationException::withMessages([
                    'stops' => "المحطة «{$stop['name']}» ليست في قائمة محطات مشوار. احذفها واختر محطة من القائمة.",
                ]);
            }

            $closed = $gazetteer->closedReason($known['name_ar']);

            if ($closed !== null) {
                throw ValidationException::withMessages(['stops' => "{$closed} اختر محطة أخرى."]);
            }

            return [
                'order' => $stop['order'],
                'id' => $known['id'],
                'name' => $known['name_ar'],
                'lat' => $known['lat'],
                'lng' => $known['lng'],
                'fare_ils' => $stop['fare_ils'] ?? 0,
            ];
        }, array_values($stops));
    }

    /**
     * Update operational status (on_route, temporary_route, off_route, skip_work).
     */
    public function updateStatus(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:on_route,temporary_route,off_route,skip_work'],
        ]);

        $route = $user->todaysRoute();
        if (! $route) {
            return response()->json(['error' => 'لا يوجد خط سير مسجل بعد'], 404);
        }

        $route->update(['status' => $validated['status']]);

        return response()->json([
            'ok' => true,
            'message' => 'تم تحديث حالة المسار التشغيلية',
            'status' => $route->status,
            'status_arabic' => $route->status_arabic,
        ]);
    }

    /**
     * Update active trip direction (outbound vs return).
     */
    public function updateDirection(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $route = $user->todaysRoute();
        if (! $route) {
            return response()->json(['error' => 'لا يوجد خط سير مسجل بعد'], 404);
        }

        $validated = $request->validate([
            'direction' => ['required', 'string', 'in:outbound,return'],
        ], [
            'direction.required' => 'يجب تحديد اتجاه الرحلة.',
            'direction.in' => 'الاتجاه يجب أن يكون إما رحلة الذهاب أو رحلة العودة.',
        ]);

        $route->update(['active_direction' => $validated['direction']]);

        return response()->json([
            'ok' => true,
            'message' => 'تم تحديث اتجاه الرحلة الحالي',
            'active_direction' => $route->active_direction,
            'active_direction_arabic' => $route->active_direction_arabic,
        ]);
    }

    /**
     * Toggle route corridor type (two-way round-trip vs one-way).
     */
    public function updateTwoWay(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $route = $user->todaysRoute();
        if (! $route) {
            return response()->json(['error' => 'لا يوجد خط سير مسجل بعد'], 404);
        }

        $validated = $request->validate([
            'is_two_way' => ['required', 'boolean'],
        ]);

        $route->update(['is_two_way' => $validated['is_two_way']]);

        return response()->json([
            'ok' => true,
            'message' => 'تم تحديث طبيعة المسار بنجاح',
            'is_two_way' => (bool) $route->is_two_way,
        ]);
    }

    /**
     * Broadcast live GPS position during active trip.
     * Ending the trip deletes the last position instead of saving it again.
     */
    public function updatePosition(Request $request, RouteDriftService $drift): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $route = $user->todaysRoute();
        if (! $route) {
            return response()->json(['error' => 'لا يوجد خط سير مسجل'], 404);
        }

        $validated = $request->validate([
            'lat' => ['required_unless:is_trip_active,false', 'numeric', 'between:31.1,31.7'],
            'lng' => ['required_unless:is_trip_active,false', 'numeric', 'between:34.1,34.6'],
            'is_trip_active' => ['nullable', 'boolean'],
        ]);

        if (! ($validated['is_trip_active'] ?? $route->is_trip_active)) {
            $user->driverRoutes()->update(DriverRoute::NO_LIVE_TRIP);

            return response()->json([
                'ok' => true,
                'message' => 'انتهت الرحلة وتم حذف آخر موقع',
                'position' => null,
            ]);
        }

        $user->endTripsOnOtherRoutes();
        $drift->follow($route, round((float) $validated['lat'], 5), round((float) $validated['lng'], 5));

        return response()->json([
            'ok' => true,
            'message' => 'تم تحديث الموقع المباشر بنجاح',
            'route_id' => $route->id,
            'position' => [
                'lat' => (float) $route->last_latitude,
                'lng' => (float) $route->last_longitude,
                'landmark' => $route->last_landmark,
                'last_position_at' => $route->last_position_at?->toISOString(),
                'position_age_arabic' => $route->position_age_arabic,
                'is_trip_active' => (bool) $route->is_trip_active,
            ],
        ]);
    }

    /**
     * Delete a saved route if the driver has more than one route.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $route = DriverRoute::where('driver_id', $user->id)->findOrFail($id);

        if ($user->driverRoutes()->count() <= 1) {
            return response()->json([
                'ok' => false,
                'error' => 'لا يمكنك حذف مسارك الوحيد المتبقي. يجب أن تمتلك مساراً واحداً على الأقل.',
            ], 422);
        }

        $route->delete();

        if ($user->driverRoutes()->where('is_active', true)->doesntExist()) {
            $user->driverRoutes()->oldest('id')->first()->update(['is_active' => true]);
        }

        return response()->json([
            'ok' => true,
            'message' => 'تم حذف المسار بنجاح',
        ]);
    }

    /**
     * Set a specific route as the driver's primary default route.
     */
    public function makePrimary(int $id): JsonResponse
    {
        $user = Auth::user();

        if ($user->role !== 'driver') {
            return response()->json(['error' => 'حساب السائق مطلوب'], 403);
        }

        $targetRoute = DriverRoute::where('driver_id', $user->id)->findOrFail($id);

        $user->driverRoutes()->where('id', '!=', $id)->update(['is_active' => false]);
        $targetRoute->update(['is_active' => true]);
        $user->endTripsOnOtherRoutes();

        return response()->json([
            'ok' => true,
            'message' => 'تم تعيين المسار كمسار رئيسي بنجاح',
            'route' => $targetRoute,
        ]);
    }
}

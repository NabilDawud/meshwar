<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\Booking;
use App\Models\DriverRoute;
use App\Models\StopStatus;
use App\Services\GazaTime;
use App\Services\GazetteerService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StopController extends Controller
{
    /**
     * Every stop by its state, those that need attention first.
     */
    public function index(GazetteerService $gazetteer): View
    {
        $stops = $gazetteer->all()->groupBy(fn (array $stop): string => $stop['status'] ?? 'open');

        return view('admin.stops', [
            'groups' => collect(['closed', 'warning', 'open'])
                ->mapWithKeys(fn (string $status): array => [$status => $stops->get($status, [])])
                ->filter(fn (iterable $group): bool => count($group) > 0),
            'gazetteer' => $gazetteer,
        ]);
    }

    /**
     * Say what the change does and whom it affects, before anything is saved.
     */
    public function confirm(string $stop, string $status, GazetteerService $gazetteer): View
    {
        $stop = $gazetteer->find($stop, null) ?? abort(404);
        $opensDanger = $this->opensDanger($gazetteer, $stop, $status);

        return view('admin.stop-confirm', [
            'stop' => $stop,
            'status' => $status,
            'isSameStatus' => ($stop['status'] ?? 'open') === $status,
            'opensDanger' => $opensDanger,
            // A stop in the danger area needs a date the admin chose, not one that was already filled in
            'suggestedDate' => $opensDanger ? null : GazaTime::today()->toDateString(),
            'daysToChoose' => $this->daysToChoose($stop['status_checked_on'] ?? null),
            'driversAffected' => $this->driversUsing($stop),
            'ridersAffected' => Booking::query()
                ->upcoming()
                ->where(fn (Builder $booking) => $booking->where('pickup_stop', $stop['name_ar'])->orWhere('dropoff_stop', $stop['name_ar']))
                ->distinct()
                ->count('rider_id'),
        ]);
    }

    public function update(Request $request, string $stop, string $status, GazetteerService $gazetteer): RedirectResponse
    {
        $stop = $gazetteer->find($stop, null) ?? abort(404);

        $checkedOn = $request->validate([
            'checked_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.($stop['status_checked_on'] ?? '2026-01-01'), 'before_or_equal:'.GazaTime::today()->toDateString()],
            'danger_checked' => $this->opensDanger($gazetteer, $stop, $status) ? ['accepted'] : [],
        ], [
            'checked_on.required' => 'اكتب تاريخ فحص المحطة.',
            'checked_on.date_format' => 'اختر التاريخ من التقويم.',
            'checked_on.after_or_equal' => 'هذا التاريخ أقدم من آخر فحص مسجّل للمحطة.',
            'checked_on.before_or_equal' => 'لا يمكن أن يكون تاريخ الفحص بعد اليوم.',
            'danger_checked.accepted' => 'أكّد أنك تحققت من سلامة الوصول إلى المحطة.',
        ])['checked_on'];

        if (($stop['status'] ?? 'open') !== $status || ($stop['status_checked_on'] ?? null) !== $checkedOn) {
            DB::transaction(function () use ($request, $stop, $status, $checkedOn): void {
                StopStatus::updateOrCreate(['stop_id' => $stop['id']], ['status' => $status, 'checked_on' => $checkedOn]);

                AdminAction::create([
                    'admin_id' => $request->user()->id,
                    'action' => 'stop_status',
                    'subject' => $stop['name_ar'],
                    'before' => $this->describe($stop['status'] ?? 'open', $stop['status_checked_on'] ?? null),
                    'after' => $this->describe($status, $checkedOn),
                ]);
            });
        }

        return redirect()->route('admin.stops')->with('status', "محطة «{$stop['name_ar']}»: ".$this->describe($status, $checkedOn).'.');
    }

    /**
     * Whether this change sends people to a stop that the map puts inside the danger area.
     *
     * @param  array<string, mixed>  $stop
     */
    private function opensDanger(GazetteerService $gazetteer, array $stop, string $status): bool
    {
        return $status !== 'closed' && $gazetteer->isInsideDanger($stop['id']);
    }

    /**
     * @param  array<string, mixed>  $stop
     */
    private function driversUsing(array $stop): int
    {
        return DriverRoute::query()
            ->whereHas('driver', fn (Builder $driver) => $driver->whereNull('suspended_at'))
            ->get()
            ->filter(fn (DriverRoute $route): bool => $route->includesStop($stop))
            ->unique('driver_id')
            ->count();
    }

    private function describe(string $status, ?string $checkedOn): string
    {
        return StopStatus::LABELS[$status].($checkedOn ? "، فحص {$checkedOn}" : '');
    }

    /**
     * The days a check can be dated: from today back to the last one, or two months back.
     *
     * @return array<string, string>
     */
    private function daysToChoose(?string $lastCheck): array
    {
        $days = [];

        for ($ago = 0; $ago <= 60; $ago++) {
            $day = GazaTime::today()->subDays($ago)->toDateString();

            if ($lastCheck !== null && $day < $lastCheck) {
                break;
            }

            $days[$day] = ['اليوم', 'أمس'][$ago] ?? $day;
        }

        return $days;
    }
}

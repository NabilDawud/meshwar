<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\DemoBooking;
use App\Models\DemoMode;
use App\Services\DemoCars;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DemoController extends Controller
{
    public function index(DemoCars $demo): View
    {
        return view('admin.demo', ['isOn' => $demo->isOn(), 'cars' => $demo->all()]);
    }

    /**
     * Say what the switch does and how many people it affects, before anything is saved.
     */
    public function confirm(string $state): View
    {
        return view('admin.demo-confirm', [
            'state' => $state,
            'bookings' => DemoBooking::query()->count(),
            'people' => DemoBooking::query()->distinct()->count('rider_id'),
        ]);
    }

    public function update(Request $request, string $state): RedirectResponse
    {
        $isOn = $state === 'on';

        DB::transaction(function () use ($request, $isOn): void {
            $mode = DemoMode::query()->lockForUpdate()->sole();

            if ($mode->is_on === $isOn) {
                return;
            }

            $mode->update(['is_on' => $isOn]);
            $deleted = DemoBooking::query()->delete();

            AdminAction::create([
                'admin_id' => $request->user()->id,
                'action' => 'demo_switch',
                'subject' => 'خمس سيارات',
                'before' => $isOn ? 'متوقفة' : 'تعمل',
                'after' => $isOn ? 'تعمل' : "متوقفة، حجوزات تجريبية حُذفت: {$deleted}",
            ]);
        });

        return redirect()->route('admin.demo')->with('status', $isOn ? 'السيارات التجريبية تعمل الآن.' : 'توقفت السيارات التجريبية، وحُذفت حجوزاتها.');
    }
}

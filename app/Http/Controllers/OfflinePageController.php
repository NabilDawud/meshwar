<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class OfflinePageController extends Controller
{
    private const array VIEWS = [
        'home' => 'rider.home',
        'plan' => 'rides.plan',
        'bookings' => 'rider.bookings',
        'other' => 'layouts.needs-internet',
    ];

    /**
     * A page for the phone to save and open while it has no connection. Its route starts no session, so the page
     * can't know who asks: what a person sees in it comes from their own phone.
     */
    public function __invoke(string $page): View
    {
        return view(self::VIEWS[$page] ?? abort(404), ['isSavedCopy' => true, 'demoBookings' => collect()]);
    }
}

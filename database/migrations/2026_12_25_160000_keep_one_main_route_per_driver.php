<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Adding a route used to leave a driver with several main routes. The oldest one is kept, because the app already
     * used that one. It cannot be undone, and no route is deleted.
     */
    public function up(): void
    {
        foreach (DB::table('driver_routes')->distinct()->pluck('driver_id') as $driverId) {
            $routes = DB::table('driver_routes')->where('driver_id', $driverId);
            $main = (clone $routes)->orderByDesc('is_active')->orderBy('id')->value('id');

            (clone $routes)->where('id', '!=', $main)->update(['is_active' => false]);
            (clone $routes)->where('id', $main)->update(['is_active' => true]);
        }
    }
};

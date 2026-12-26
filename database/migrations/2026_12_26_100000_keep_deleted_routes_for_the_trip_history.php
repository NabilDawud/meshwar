<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Removing a route from the database would take its bookings and past trips with it.
     */
    public function up(): void
    {
        Schema::table('driver_routes', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('driver_routes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a vehicle on a live trip was first seen away from its route.
     */
    public function up(): void
    {
        Schema::table('driver_routes', function (Blueprint $table) {
            $table->timestamp('left_route_at')->nullable()->after('last_position_at');
        });
    }

    public function down(): void
    {
        Schema::table('driver_routes', function (Blueprint $table) {
            $table->dropColumn('left_route_at');
        });
    }
};

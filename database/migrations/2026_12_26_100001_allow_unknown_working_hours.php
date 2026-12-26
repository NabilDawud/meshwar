<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An hour that no driver typed stays empty. Before, the database itself filled in 07:00 and 16:00.
     */
    public function up(): void
    {
        Schema::table('driver_schedules', function (Blueprint $table) {
            $table->string('start_time', 5)->nullable()->change();
            $table->string('end_time', 5)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('driver_schedules')->whereNull('start_time')->update(['start_time' => '07:00']);
        DB::table('driver_schedules')->whereNull('end_time')->update(['end_time' => '16:00']);

        Schema::table('driver_schedules', function (Blueprint $table) {
            $table->string('start_time', 5)->default('07:00')->change();
            $table->string('end_time', 5)->default('16:00')->change();
        });
    }
};

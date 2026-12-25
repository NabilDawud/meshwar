<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('demo_mode', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_on')->default(false);
            $table->timestamp('updated_at')->nullable();
        });

        // The only row there will ever be
        DB::table('demo_mode')->insert(['is_on' => false]);

        Schema::create('demo_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rider_id')->constrained('users')->cascadeOnDelete();
            $table->string('route_name');
            $table->date('travel_date');
            $table->unsignedTinyInteger('seats');
            $table->string('pickup_stop');
            $table->string('dropoff_stop');
            $table->unsignedSmallInteger('fare_ils');
            $table->timestamp('created_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('demo_bookings');
        Schema::dropIfExists('demo_mode');
    }
};

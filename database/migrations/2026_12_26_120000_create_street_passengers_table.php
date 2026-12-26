<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * People who got on without a booking, as their driver counts them. An empty amount means that nobody recorded one.
     */
    public function up(): void
    {
        Schema::create('street_passengers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->string('key', 36);
            $table->unsignedInteger('revision');
            $table->date('travel_date');
            $table->unsignedSmallInteger('seats');
            $table->unsignedSmallInteger('got_off')->default(0);
            $table->decimal('paid_ils', 8, 2)->nullable();
            $table->string('paid_by', 10)->nullable();
            $table->string('name', 60)->nullable();
            $table->string('phone', 20)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['driver_id', 'key']);
            $table->index(['travel_date', 'driver_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('street_passengers');
    }
};

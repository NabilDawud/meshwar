<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who sends the rows of each table.
     */
    private const array SENDERS = [
        'bookings' => 'rider_id',
        'special_requests' => 'rider_id',
        'special_offers' => 'driver_id',
        'chat_messages' => 'sender_id',
    ];

    /**
     * A phone gives everything it sends a mark, so that sending it twice saves it once. Two people may have the same mark.
     */
    public function up(): void
    {
        foreach (self::SENDERS as $table => $sender) {
            Schema::table($table, function (Blueprint $table) use ($sender) {
                $table->unique([$sender, 'client_mutation_id']);
                $table->dropUnique(['client_mutation_id']);
            });
        }
    }

    public function down(): void
    {
        // MySQL needs an index for the link to the sender, and in this table only the new one has it
        Schema::table('chat_messages', fn (Blueprint $table) => $table->index('sender_id'));

        foreach (self::SENDERS as $table => $sender) {
            Schema::table($table, function (Blueprint $table) use ($sender) {
                $table->unique('client_mutation_id');
                $table->dropUnique([$sender, 'client_mutation_id']);
            });
        }
    }
};

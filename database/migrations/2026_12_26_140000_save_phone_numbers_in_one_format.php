<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 599123456, 970599123456 and +972599123456 all become 0599123456. Any other number stays as it is.
     */
    public function up(): void
    {
        DB::table('users')->whereNotNull('phone')->select(['id', 'phone'])->lazyById()->each(function (object $user): void {
            $number = preg_replace('/^(?:\+?97[02])?(5[69]\d{7})$/', '0$1', $user->phone);

            if ($number !== $user->phone) {
                DB::table('users')->where('id', $user->id)->update(['phone' => $number]);
            }
        });
    }

    /**
     * How each person typed their number is not kept, and every format still works.
     */
    public function down(): void {}
};

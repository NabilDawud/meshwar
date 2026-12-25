<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The app has only ever offered Google sign-in, so a password on a Google account may have
     * been set by someone who registered that email first. Close every way in except Google.
     * The owner signs in with Google once more; nothing else in the account changes.
     */
    public function up(): void
    {
        $accounts = DB::table('users')->whereNotNull('google_id')->whereNotNull('password')->select('id');

        DB::table('sessions')->whereIn('user_id', $accounts)->delete();
        DB::table('passkeys')->whereIn('user_id', $accounts)->delete();
        DB::table('users')->whereNotNull('google_id')->whereNotNull('password')->update([
            'password' => null,
            'remember_token' => null,
        ]);
    }

    /**
     * Removed passwords cannot be restored.
     */
    public function down(): void
    {
        //
    }
};

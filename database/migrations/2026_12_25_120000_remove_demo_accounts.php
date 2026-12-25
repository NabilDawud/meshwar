<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Accounts the demo loader created on every start, with the exact mark it gave each one.
     */
    private const LOADED = [
        'driver@meshwar.local' => 'seed-driver-google-1',
        'driver2@meshwar.local' => 'seed-driver-google-2',
        'rider@meshwar.local' => 'seed-rider-google-1',
    ];

    /**
     * Remove the demo accounts. Their cars, routes, bookings, requests, offers and chats go with them.
     *
     * The ratings they wrote go first: MySQL refuses to delete a rider together with a booking that the rider has rated.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $demo = DB::table('users')->get(['id', 'email', 'google_id'])
                ->filter(fn (object $user): bool => $this->isDemo($user->email, $user->google_id))
                ->pluck('id');

            $this->reopenRequestsWonBy($demo->all());

            DB::table('sessions')->whereIn('user_id', $demo)->delete();
            DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id', $demo)->delete();
            DB::table('trip_ratings')->whereIn('rider_id', $demo)->delete();
            DB::table('users')->whereIn('id', $demo)->delete();
        });
    }

    /**
     * Removed accounts cannot be restored here. The database backup has them.
     */
    public function down(): void
    {
        //
    }

    /**
     * A real Google account has a number as its Google ID. Demo accounts have the mark of the code that made them.
     */
    private function isDemo(string $email, ?string $googleId): bool
    {
        if ($googleId === null) {
            return preg_match('/^(driver|rider)\.sim\.\d+@meshwar\.local$/D', $email) === 1;
        }

        return $googleId === (self::LOADED[$email] ?? null)
            || in_array($googleId, ['mock-google-'.md5($email), 'qa-google-'.md5($email)], true);
    }

    /**
     * A real rider must not keep a confirmed trip with a driver who never existed.
     *
     * @param  list<int>  $demo
     */
    private function reopenRequestsWonBy(array $demo): void
    {
        $requests = DB::table('special_requests')->whereNotIn('rider_id', $demo)
            ->whereIn('accepted_offer_id', DB::table('special_offers')->whereIn('driver_id', $demo)->pluck('id'));
        $waiting = (clone $requests)->where('status', 'accepted')->pluck('id');

        $requests->update(['accepted_offer_id' => null]);
        DB::table('special_requests')->whereIn('id', $waiting)->update(['status' => 'open']);
        DB::table('special_offers')->whereIn('request_id', $waiting)->where('status', 'rejected')->update(['status' => 'pending']);
    }
};

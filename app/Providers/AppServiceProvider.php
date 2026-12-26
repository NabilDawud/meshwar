<?php

namespace App\Providers;

use App\Models\StopStatus;
use App\Services\GazetteerService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GazetteerService::class, fn (): GazetteerService => new GazetteerService(
            File::json(base_path('data/gaza-gazetteer.json')),
            StopStatus::all(),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Anything else is not found. A longer number would be too large for the database.
        Route::patterns(array_fill_keys(['id', 'offer_id', 'offerId', 'account'], '[0-9]{1,18}'));

        if (
            $this->app->environment('production') ||
            str_starts_with((string) config('app.url'), 'https://') ||
            (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        ) {
            URL::forceScheme('https');
        }

        // Only the pages that a phone saves for the time without internet say otherwise
        View::share('isSavedCopy', false);

        $this->limitUse();
    }

    /**
     * Limits far above normal use, so that nobody can flood the app or its AI service.
     */
    private function limitUse(): void
    {
        // Many phones in Gaza share one internet address, so guests get a larger limit together
        RateLimiter::for('planner', fn (Request $request): Limit => $request->user()
            ? Limit::perMinute(30)->by('person:'.$request->user()->id)
            : Limit::perMinute(120)->by('address:'.$request->ip()));

        // Each action is counted on its own, so a long chat can't stop anyone from ending a location share
        RateLimiter::for('actions', fn (Request $request): Limit => $request->isMethodSafe()
            ? Limit::none()
            : Limit::perMinute(60)->by($request->user()->id.':'.$request->route()->getName()));
    }
}

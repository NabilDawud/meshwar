<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Sign-in is through Google only, so none of Fortify's password, registration,
     * two-factor or passkey addresses are opened.
     */
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }
}

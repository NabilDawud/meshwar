<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SignOutSuspendedAccount
{
    /**
     * Sign a suspended account out of every phone, at the first thing that phone asks for.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::user()?->suspended_at === null) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json(['ok' => false, 'error' => User::SUSPENDED], 403)
            : redirect()->route('login')->withErrors(['auth' => User::SUSPENDED]);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoleSelected
{
    /**
     * Send people to finish their account until both a role and a phone number are saved.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || ($user->role && $user->phone)) {
            return $next($request);
        }

        if ($request->routeIs('logout', $user->role ? 'profile.*' : 'role.choice*')) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            // What guests can use stays open. Everything behind sign-in waits for a finished account.
            return in_array('auth', $request->route()->gatherMiddleware(), true)
                ? response()->json(['ok' => false, 'error' => 'أكمل حسابك أولاً: اختر نوع الحساب وأضف رقم جوالك.'], 403)
                : $next($request);
        }

        return $user->role
            ? redirect()->route('profile.show')->withErrors(['profile' => 'أضف رقم جوالك أولاً حتى تتمكن من متابعة استخدام مشوار.'])
            : redirect()->route('role.choice');
    }
}

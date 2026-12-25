<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireAdmin
{
    /**
     * Answer everyone but the admin as if the address did not exist. It runs right after the session starts
     * (see bootstrap/app.php), because every later check would give the address away with another answer.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) Auth::user()?->is_admin, 404, "The route {$request->path()} could not be found.");

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}

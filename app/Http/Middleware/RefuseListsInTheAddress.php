<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RefuseListsInTheAddress
{
    /**
     * Every question in an address of this app has one value. A list, as in "?date[]=x", never comes from our own pages.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (array_filter($request->query(), is_array(...)) === []) {
            return $next($request);
        }

        abort_unless($request->is('api/*'), 404);

        $reason = 'في العنوان قيمة غير مفهومة. افتح الصفحة من جديد.';

        return response()->json(['ok' => false, 'error' => $reason, 'message' => $reason], 422);
    }
}

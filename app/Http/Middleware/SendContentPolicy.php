<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SendContentPolicy
{
    /**
     * Tell the browser what a page may load, so that foreign code in a page does not run. Our own scripts carry a word that
     * is different in every answer. Alpine needs 'unsafe-eval', because it reads its code from the page's attributes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $word = Vite::useCspNonce();
        $response = $next($request);

        // While somebody works on the styles and scripts, Vite sends them from another address
        if (Vite::isRunningHot() || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$word}' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https://*.googleusercontent.com",
            "connect-src 'self' https://tile.openstreetmap.org",
            "worker-src 'self' blob:",
            "child-src 'self' blob:", // The same for the map on iPhones that don't know worker-src
            "form-action 'self'",
            "object-src 'none'",
            "base-uri 'none'",
            "frame-ancestors 'none'",
        ]));

        return $response;
    }
}

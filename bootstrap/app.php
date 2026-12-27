<?php

use App\Http\Middleware\EnsureRoleSelected;
use App\Http\Middleware\RefuseListsInTheAddress;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\SendContentPolicy;
use App\Http\Middleware\SignOutSuspendedAccount;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only the server's own proxy may say who the visitor is and whether the link is secure.
        // X-Forwarded-Host is never trusted, so nobody can put another website's name in our links.
        $middleware->trustProxies(
            at: ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1', 'fc00::/7'],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Around everything else, so that error pages have it too
        $middleware->append(SendContentPolicy::class);

        $middleware->web(append: [
            RefuseListsInTheAddress::class,
            SignOutSuspendedAccount::class,
            EnsureRoleSelected::class,
        ]);

        // Before every other check, or a wrong form token would show that an admin address exists
        $middleware->appendToPriorityList(StartSession::class, RequireAdmin::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            $reason = 'محاولات كثيرة في وقت قصير. انتظر دقيقة ثم حاول مرة أخرى.';

            return response()->json(['ok' => false, 'error' => $reason, 'message' => $reason], 429, $exception->getHeaders());
        });

        // Laravel's own words are English, and name the parts of the app
        $exceptions->render(function (NotFoundHttpException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') || preg_match('/\p{Arabic}/u', $exception->getMessage()) === 1) {
                return null;
            }

            $reason = 'لم نجد ما تطلبه. ربما حُذف أو تغيّر عنوانه.';

            return response()->json(['ok' => false, 'error' => $reason, 'message' => $reason], 404);
        });

        // While developing, the answer keeps the details of what went wrong
        $exceptions->respond(fn (Response $response, Throwable $exception, Request $request): Response => $request->is('api/*') && $response->getStatusCode() === 500 && ! config('app.debug')
            ? response()->json(['ok' => false, 'message' => 'حدث خطأ في مشوار. حاول مرة أخرى بعد قليل.'], 500)
            : $response);
    })->create();

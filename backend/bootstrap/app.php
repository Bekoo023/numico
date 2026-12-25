<?php

use App\Services\AppErrors;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // There is no server-rendered login page: API guests get a JSON 401, others go to the React login.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : config('numico.frontend_url').'/login');

        // Behind a load balancer (Laravel Cloud, Forge + proxy) set TRUSTED_PROXIES so client IPs,
        // HTTPS detection and signed e-mail links are correct. Leave empty when PHP faces the internet directly.
        $proxies = env('TRUSTED_PROXIES');
        if ($proxies) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Throwable $e): void {
            AppErrors::count($e);
        });

        // The API is consumed by the React app only: always answer with JSON, never an HTML error page.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // Framework messages name internal models ("No query results for model …"); users get Dutch text.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Niet gevonden. Misschien is dit al verwijderd.'], 404) : null);
        $exceptions->render(fn (InvalidSignatureException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Deze link is ongeldig of verlopen. Vraag een nieuwe link aan.'], 403) : null);
    })->create();

<?php

use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\FreshPages;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            FreshPages::class,
        ]);
        $middleware->alias([
            'apikey' => AuthenticateApiKey::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'trello/webhook',
        ]);
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->redirectUsersTo('/admin/devices');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The site and the app show these messages as they are. The partner API keeps the English ones.
        $forPeople = fn (Request $request): bool => $request->is('api/*') && ! $request->is('api/v1/*');

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) use ($forPeople) {
            if (! $forPeople($request)) {
                return null;
            }

            return response()->json(['message' => match (true) {
                $request->is('api/pins/*') => 'Този пин вече го няма.',
                $request->is('api/venues/*') => 'Това място вече го няма.',
                default => 'Няма такъв адрес.',
            }], 404);
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) use ($forPeople) {
            return $forPeople($request)
                ? response()->json(['message' => 'Твърде много опити. Изчакай една минута.'], 429, $exception->getHeaders())
                : null;
        });
    })
    ->withCommands()
    ->create();

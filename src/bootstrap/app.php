<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ThrottlePerPlayer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Game actions are limited per player and per action, not per shared venue IP address.
        $middleware->alias(['throttle' => ThrottlePerPlayer::class]);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A page acting on a game state that changed meanwhile (a computer played first, a timer ran out):
        // instead of Inertia's raw "409 Conflict" window, go back to the up-to-date page with a readable message.
        $exceptions->render(function (ConflictHttpException $exception, Request $request) {
            if ($request->header('X-Inertia') && ! $request->isMethod('GET')) {
                return back(303)->withErrors(['conflict' => 'La partie a changé entre-temps : la page est à jour, recommencez si besoin.']);
            }

            return null;
        });
    })->create();

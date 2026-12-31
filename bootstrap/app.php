<?php

use App\Exceptions\OutOfStockException;
use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureAllowed;
use App\Http\Middleware\EnsureOwner;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->web(append: EnsureActive::class);
        $middleware->alias(['owner' => EnsureOwner::class, 'allow' => EnsureAllowed::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Tell the user which product ran out instead of failing with a 500.
        $exceptions->render(fn (OutOfStockException $e) => response()->json(['message' => $e->getMessage()], 422));
        $exceptions->dontReport(OutOfStockException::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

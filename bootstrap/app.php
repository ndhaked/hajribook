<?php

use App\Http\Api\ApiResponse;
use App\Http\Middleware\AuthenticateApp;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Http\Middleware\RequireDevKey;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin.active' => EnsureAdminIsActive::class,
            'app.auth' => AuthenticateApp::class,
            'dev.key' => RequireDevKey::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The app API always answers in its envelope (API.md §1.1), never with an HTML error page
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('v1/*'));
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('v1/*') ? ApiResponse::fromException($e) : null);
    })->create();

<?php

use App\Http\Middleware\EnsureAdminPermission;
use App\Http\Middleware\StorefrontPreferences;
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
        $middleware->encryptCookies(except: [
            StorefrontPreferences::LOCALE_COOKIE,
            StorefrontPreferences::VAT_COOKIE,
        ]);

        $middleware->web(append: [
            StorefrontPreferences::class,
        ]);

        $middleware->alias([
            'admin.permission' => EnsureAdminPermission::class,
        ]);

        $middleware->redirectGuestsTo(
            fn (Request $request): string => ($request->is('admin') || $request->is('admin/*')) ? '/admin/login' : '/login',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

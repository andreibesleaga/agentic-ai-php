<?php

declare(strict_types=1);

use App\Bootstrap\LoadEnvironmentVariablesIfPresent;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

// CLI-first: the frontend (Vite, JS, CSS, Blade views, `routes/web.php`, `public/`)
// has been stripped from this skeleton, so no web routing is registered here.
$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

// `Application::bootstrapWith()` resolves every bootstrapper out of the container,
// so replacing one is a binding rather than a kernel subclass. This example ships
// no `.env`; the class explains why the stock loader is the wrong one here.
$app->bind(LoadEnvironmentVariables::class, LoadEnvironmentVariablesIfPresent::class);

return $app;

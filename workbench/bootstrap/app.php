<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

use function Orchestra\Testbench\default_skeleton_path;

$basePath = $APP_BASE_PATH ?? default_skeleton_path();

return Application::configure(basePath: $basePath)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->booting(function (Application $app) {
        // Point the view finder at our workbench views in addition to the skeleton views.
        $app->afterResolving('view', function ($view) {
            $view->addLocation(__DIR__.'/../resources/views');
        });
    })
    ->create();

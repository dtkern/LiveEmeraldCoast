<?php

declare(strict_types=1);

use App\Http\Middleware\CanonicalHost;
use App\Services\Seo\RedirectResolver;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/site.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [CanonicalHost::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A managed redirect answers an address the site would 404 on (live pages always win).
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
                return null;
            }

            $redirect = app(RedirectResolver::class)->resolve($request->getPathInfo());

            return $redirect === null ? null : redirect()->to($redirect->to_url, $redirect->status_code);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

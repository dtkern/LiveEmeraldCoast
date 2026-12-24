<?php

declare(strict_types=1);

use App\Http\Middleware\CanonicalHost;
use App\Services\Seo\RedirectResolver;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ValidateSignature;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/site.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // In production Caddy ends TLS and proxies from the Docker network
        // (compose.prod.yml, IPv4 and a ULA IPv6 subnet): only a private
        // address may say the visit was https, from where, and for which host. Caddy passes a client's own
        // X-Forwarded-Port and X-Forwarded-Prefix through, so those are never trusted.
        $middleware->trustProxies(
            at: ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->web(prepend: [CanonicalHost::class]);
        // A signed link is checked before its subscriber is looked up, so a bad
        // signature answers 403 whether or not the id exists.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ValidateSignature::class);
        // Mailbox providers post the one-click unsubscribe without a token;
        // the route's signature is what protects it.
        $middleware->preventRequestForgery(except: ['newsletter/unsubscribe/*']);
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

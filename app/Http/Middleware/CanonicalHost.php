<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Seo\SeoMetaBuilder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One address per page: `www.` + APP_URL's host goes to APP_URL's host, and
 * a trailing slash (but on `/`) is dropped, both with a 301 that keeps the
 * query. Other hosts (local, the browser suite) pass untouched. Reads only.
 */
final class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $siteHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $host = strtolower($request->getHost());

        if ($siteHost === '' || ($host !== $siteHost && $host !== 'www.'.$siteHost)) {
            return $next($request);
        }

        $path = $request->getPathInfo();
        $trimmed = $path === '/' ? '/' : rtrim($path, '/');

        if ($host === $siteHost && $trimmed === $path) {
            return $next($request);
        }

        $query = $request->getQueryString();

        return redirect()->to(SeoMetaBuilder::canonicalFor('/').ltrim($trimmed, '/').($query === null ? '' : '?'.$query), 301);
    }
}

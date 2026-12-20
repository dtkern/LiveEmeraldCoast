<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Repositories\TownRepository;
use App\Services\Location\CurrentTown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * POST /town: remembers the visitor's town in the `lec_town` cookie and goes
 * back to the page they were on (same host only, else home). An unknown or
 * hidden town changes nothing.
 */
final class ChooseTownController
{
    public function __invoke(Request $request, TownRepository $towns): RedirectResponse
    {
        $redirect = redirect()->to($this->backUrl($request));
        $slug = $request->input('town');
        $town = is_string($slug) && $slug !== '' ? $towns->findVisibleBySlug($slug) : null;

        if ($town === null) {
            return $redirect;
        }

        return $redirect->withCookie(cookie(CurrentTown::COOKIE, $town->slug, CurrentTown::COOKIE_DAYS * 24 * 60));
    }

    private function backUrl(Request $request): string
    {
        $referer = $request->headers->get('referer');

        if (is_string($referer) && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
            return $referer;
        }

        return url('/');
    }
}

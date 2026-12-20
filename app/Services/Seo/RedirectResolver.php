<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Models\Redirect;
use App\Repositories\RedirectRepository;
use App\Support\SitePath;

/**
 * The redirect of a path (compared normalized), its hit recorded. Asked only
 * when the site would answer 404 (bootstrap/app.php): live pages always win.
 */
final readonly class RedirectResolver
{
    public function __construct(private RedirectRepository $redirects) {}

    public function resolve(string $path): ?Redirect
    {
        $redirect = $this->redirects->findByFromPath(SitePath::normalize($path));

        if ($redirect !== null) {
            $this->redirects->recordHit($redirect);
        }

        return $redirect;
    }
}

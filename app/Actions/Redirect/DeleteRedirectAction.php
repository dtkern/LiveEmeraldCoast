<?php

declare(strict_types=1);

namespace App\Actions\Redirect;

use App\Models\Redirect;
use App\Repositories\RedirectRepository;

final readonly class DeleteRedirectAction
{
    public function __construct(private RedirectRepository $redirects) {}

    public function execute(Redirect $redirect): void
    {
        $this->redirects->delete($redirect);
    }
}

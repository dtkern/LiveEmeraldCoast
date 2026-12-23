<?php

declare(strict_types=1);

namespace App\Actions\Activity;

use App\Models\Activity;
use App\Repositories\ActivityRepository;

/**
 * Hands an activity back to its partner's import: the next run overwrites
 * the owner's changes again.
 */
final readonly class UnlockActivityAction
{
    public function __construct(private ActivityRepository $activities) {}

    public function execute(Activity $activity): Activity
    {
        return $this->activities->update($activity, ['locked_fields' => null]);
    }
}

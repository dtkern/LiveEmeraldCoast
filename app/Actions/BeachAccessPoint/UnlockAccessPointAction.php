<?php

declare(strict_types=1);

namespace App\Actions\BeachAccessPoint;

use App\Models\BeachAccessPoint;
use App\Repositories\BeachAccessPointRepository;

/**
 * Hands an access point back to its import: the next run overwrites the
 * owner's changes again.
 */
final readonly class UnlockAccessPointAction
{
    public function __construct(private BeachAccessPointRepository $points) {}

    public function execute(BeachAccessPoint $point): BeachAccessPoint
    {
        return $this->points->update($point, ['locked_fields' => null]);
    }
}

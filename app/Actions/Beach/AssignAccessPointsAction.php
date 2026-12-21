<?php

declare(strict_types=1);

namespace App\Actions\Beach;

use App\Repositories\BeachAccessPointRepository;
use App\Repositories\BeachRepository;
use App\Services\Beaches\BeachAssigner;

/**
 * Puts every access point whose beach the owner did not pick on the beach
 * BeachAssigner finds for it (or on none).
 */
final readonly class AssignAccessPointsAction
{
    public function __construct(
        private BeachRepository $beaches,
        private BeachAccessPointRepository $points,
        private BeachAssigner $assigner,
    ) {}

    /**
     * @return int how many points changed beach
     */
    public function execute(): int
    {
        $beaches = $this->beaches->assignable();
        $moved = 0;

        foreach ($this->points->unlockedForAssignment() as $point) {
            $beachId = $this->assigner->beachFor($point, $beaches)?->id;

            if ($beachId !== $point->beach_id) {
                $this->points->update($point, ['beach_id' => $beachId]);
                $moved++;
            }
        }

        return $moved;
    }
}

<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\ConditionsSnapshot;
use App\Models\Town;

/**
 * The beach conditions shown in the strip at the bottom of the hero. Bound to
 * NullConditionsProvider until plan 1B binds the real one.
 */
interface ConditionsProvider
{
    /**
     * The current conditions near the town; null when there are none to show.
     */
    public function forTown(Town $town): ?ConditionsSnapshot;
}

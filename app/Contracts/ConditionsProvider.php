<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\ConditionsSnapshot;
use App\Models\Beach;
use App\Models\Town;

/**
 * The beach conditions shown in the strip at the bottom of the hero
 * (BeachConditionsProvider).
 */
interface ConditionsProvider
{
    /**
     * The current conditions near the town; null when there are none to show.
     */
    public function forTown(Town $town): ?ConditionsSnapshot;

    /**
     * The current conditions at the beach; null when there are none to show.
     */
    public function forBeach(Beach $beach): ?ConditionsSnapshot;
}

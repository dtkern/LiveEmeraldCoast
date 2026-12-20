<?php

declare(strict_types=1);

namespace App\Services\Conditions;

use App\Contracts\ConditionsProvider;
use App\Data\ConditionsSnapshot;
use App\Models\Town;

/**
 * No conditions yet: the strip renders nothing.
 */
final class NullConditionsProvider implements ConditionsProvider
{
    public function forTown(Town $town): ?ConditionsSnapshot
    {
        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Data;

/**
 * What one import changed, and what it noticed without failing.
 */
final readonly class ImportResult
{
    /**
     * @param  list<string>  $warnings
     */
    public function __construct(
        public int $created = 0,
        public int $updated = 0,
        public int $hidden = 0,
        public int $unchanged = 0,
        public array $warnings = [],
    ) {}
}

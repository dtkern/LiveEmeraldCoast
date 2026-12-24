<?php

declare(strict_types=1);

namespace App\Data;

/**
 * One reading of the conditions strip ("Water", "79°"). Tone colors it:
 * neutral, good, caution or danger. Credit names its source, for the strip's
 * credit line.
 */
final readonly class ConditionsItem
{
    public const array TONES = ['neutral', 'good', 'caution', 'danger'];

    public function __construct(
        public string $label,
        public string $value,
        public string $tone = 'neutral',
        public string $credit = '',
    ) {}
}

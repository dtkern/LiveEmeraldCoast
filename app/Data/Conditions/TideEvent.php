<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use Carbon\CarbonImmutable;

/**
 * A predicted high or low tide, height above mean lower low water.
 */
final readonly class TideEvent
{
    public function __construct(
        public CarbonImmutable $at,
        public float $heightFt,
        public bool $isHigh,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['at' => DateField::write($this->at), 'height_ft' => $this->heightFt, 'is_high' => $this->isHigh];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            at: DateField::read($data['at'] ?? null) ?? CarbonImmutable::now(),
            heightFt: (float) ($data['height_ft'] ?? 0),
            isHigh: (bool) ($data['is_high'] ?? false),
        );
    }
}

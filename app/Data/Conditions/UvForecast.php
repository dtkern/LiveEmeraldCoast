<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use App\Enums\UvLevel;
use Carbon\CarbonImmutable;

/**
 * The EPA's noon UV index forecast for a ZIP code, for a date on the coast.
 */
final readonly class UvForecast
{
    public function __construct(
        public string $zip,
        public int $index,
        public CarbonImmutable $date,
    ) {}

    public function level(): UvLevel
    {
        return UvLevel::fromIndex($this->index);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['zip' => $this->zip, 'index' => $this->index, 'date' => $this->date->toDateString()];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            zip: (string) ($data['zip'] ?? ''),
            index: (int) ($data['index'] ?? 0),
            date: CarbonImmutable::parse((string) ($data['date'] ?? 'today')),
        );
    }
}

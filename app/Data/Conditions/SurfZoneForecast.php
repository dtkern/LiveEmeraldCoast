<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use Carbon\CarbonImmutable;

/**
 * A surf zone's forecast as issued: day 1 is the issue date (a coast
 * date), day 2 the next. Asked for a date, it answers with the day that
 * falls on it, so a forecast issued yesterday answers today with its
 * second day and nothing after that.
 */
final readonly class SurfZoneForecast
{
    /**
     * @param  list<SurfZoneDay>  $days
     */
    public function __construct(
        public string $zone,
        public CarbonImmutable $issuedOn,
        public array $days,
    ) {}

    public function forDate(CarbonImmutable $date): ?SurfZoneDay
    {
        $index = (int) CarbonImmutable::parse($this->issuedOn->toDateString())->diffInDays(CarbonImmutable::parse($date->toDateString()), false);

        return $index >= 0 ? ($this->days[$index] ?? null) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'zone' => $this->zone,
            'issued_on' => $this->issuedOn->toDateString(),
            'days' => array_map(fn (SurfZoneDay $day): array => $day->toArray(), $this->days),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $days = is_array($data['days'] ?? null) ? $data['days'] : [];

        return new self(
            zone: (string) ($data['zone'] ?? ''),
            issuedOn: CarbonImmutable::parse((string) ($data['issued_on'] ?? 'today')),
            days: array_values(array_map(fn (array $day): SurfZoneDay => SurfZoneDay::fromArray($day), $days)),
        );
    }
}

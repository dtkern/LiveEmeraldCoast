<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use App\Enums\RipCurrentRisk;

/**
 * One day of a surf zone forecast, in the words NWS writes ("Around 1
 * foot.", "Moderate", "in the upper 50s"). Missing texts are null.
 */
final readonly class SurfZoneDay
{
    public function __construct(
        public string $period,
        public ?RipCurrentRisk $rip,
        public ?string $surf,
        public ?string $uv,
        public ?string $waterTemperature,
    ) {}

    /**
     * A row of the NWS beach forecast map service.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function fromNws(array $attributes): self
    {
        return new self(
            period: self::text($attributes['period'] ?? null) ?? '',
            rip: RipCurrentRisk::fromNws(self::text($attributes['rip'] ?? null)),
            surf: self::text($attributes['surf'] ?? null),
            uv: self::text($attributes['uv'] ?? null),
            waterTemperature: self::text($attributes['wtemp'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'period' => $this->period,
            'rip' => $this->rip?->value,
            'surf' => $this->surf,
            'uv' => $this->uv,
            'water_temperature' => $this->waterTemperature,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            period: (string) ($data['period'] ?? ''),
            rip: is_string($data['rip'] ?? null) ? RipCurrentRisk::tryFrom($data['rip']) : null,
            surf: isset($data['surf']) ? (string) $data['surf'] : null,
            uv: isset($data['uv']) ? (string) $data['uv'] : null,
            waterTemperature: isset($data['water_temperature']) ? (string) $data['water_temperature'] : null,
        );
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' || strtoupper($text) === 'N/A' ? null : $text;
    }
}

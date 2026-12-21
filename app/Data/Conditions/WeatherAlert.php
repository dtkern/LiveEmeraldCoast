<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use Carbon\CarbonImmutable;

/**
 * An active NWS alert. `endsAt` is when the hazard ends (`ends`), or the
 * message's expiry when NWS gives no end: `expires` alone can come before
 * the hazard even starts.
 */
final readonly class WeatherAlert
{
    public function __construct(
        public string $id,
        public string $event,
        public string $headline,
        public string $severity,
        public ?CarbonImmutable $onset,
        public ?CarbonImmutable $endsAt,
    ) {}

    public function isCurrent(CarbonImmutable $now): bool
    {
        return $this->endsAt === null || $this->endsAt->gt($now);
    }

    public function startsLater(CarbonImmutable $now): bool
    {
        return $this->onset !== null && $this->onset->gt($now);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'headline' => $this->headline,
            'severity' => $this->severity,
            'onset' => DateField::write($this->onset),
            'ends_at' => DateField::write($this->endsAt),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            event: (string) $data['event'],
            headline: (string) ($data['headline'] ?? ''),
            severity: (string) ($data['severity'] ?? 'Unknown'),
            onset: DateField::read($data['onset'] ?? null),
            endsAt: DateField::read($data['ends_at'] ?? null),
        );
    }
}

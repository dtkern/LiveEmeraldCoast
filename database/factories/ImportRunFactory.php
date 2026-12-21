<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ImportRunStatus;
use App\Enums\ImportSource;
use App\Models\ImportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportRun>
 */
final class ImportRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source' => ImportSource::NwsAlerts,
            'status' => ImportRunStatus::Running,
            'started_at' => now(),
        ];
    }

    public function succeeded(): self
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ImportRunStatus::Succeeded,
            'finished_at' => $attributes['started_at'] ?? now(),
        ]);
    }

    public function failed(string $error): self
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ImportRunStatus::Failed,
            'finished_at' => $attributes['started_at'] ?? now(),
            'error' => $error,
        ]);
    }
}

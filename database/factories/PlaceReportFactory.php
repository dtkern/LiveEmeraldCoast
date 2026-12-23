<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PlaceReportReason;
use App\Enums\PlaceReportStatus;
use App\Models\Place;
use App\Models\PlaceReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaceReport>
 */
final class PlaceReportFactory extends Factory
{
    protected $model = PlaceReport::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'place_id' => Place::factory(),
            'reason' => PlaceReportReason::Closed,
            'note' => null,
            'status' => PlaceReportStatus::Open,
            'reporter_hash' => hash('sha256', fake()->unique()->ipv4()),
        ];
    }
}

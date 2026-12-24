<?php

declare(strict_types=1);

namespace App\Services\Affiliates;

use App\Enums\AffiliateProgram;
use App\Enums\PlaceCategory;
use App\Models\Place;
use App\Models\Town;
use App\Services\Settings\Settings;

/**
 * The booking links of the switched-on affiliate programs: "Check rates"
 * on a place to stay (Booking.com, Expedia) and "More tours" for a town
 * (GetYourGuide). A program gives no link until it has a pattern and is on.
 */
final readonly class AffiliateLinks
{
    /** @var list<AffiliateProgram> */
    private const array STAY_PROGRAMS = [AffiliateProgram::Booking, AffiliateProgram::Expedia];

    public function __construct(private Settings $settings) {}

    /**
     * @return list<array{program: AffiliateProgram, label: string, url: string}>
     */
    public function forStay(Place $place): array
    {
        if ($place->category !== PlaceCategory::Stay) {
            return [];
        }

        $links = [];

        foreach (self::STAY_PROGRAMS as $program) {
            $pattern = $this->pattern($program);

            if ($pattern !== null) {
                $links[] = [
                    'program' => $program,
                    'label' => "Check rates on {$program->label()}",
                    'url' => LinkPattern::fill($pattern, "{$place->name}, {$place->town->name}, FL", (float) $place->latitude, (float) $place->longitude),
                ];
            }
        }

        return $links;
    }

    /**
     * @return array{program: AffiliateProgram, label: string, url: string}|null
     */
    public function forTown(Town $town): ?array
    {
        $pattern = $this->pattern(AffiliateProgram::GetYourGuide);

        return $pattern === null ? null : [
            'program' => AffiliateProgram::GetYourGuide,
            'label' => 'More tours on GetYourGuide',
            'url' => LinkPattern::fill($pattern, "{$town->name}, Florida", (float) $town->latitude, (float) $town->longitude),
        ];
    }

    public function anyOn(): bool
    {
        foreach (AffiliateProgram::cases() as $program) {
            if ($this->pattern($program) !== null) {
                return true;
            }
        }

        return false;
    }

    /** Whether the program is switched on with a link pattern. */
    public function isOn(AffiliateProgram $program): bool
    {
        return $this->pattern($program) !== null;
    }

    /** The program's pattern when it is switched on, else null. */
    private function pattern(AffiliateProgram $program): ?string
    {
        $pattern = $this->settings->get("{$program->settingKey()}.pattern");

        return $this->settings->get("{$program->settingKey()}.on") === true && is_string($pattern) && $pattern !== '' ? $pattern : null;
    }
}

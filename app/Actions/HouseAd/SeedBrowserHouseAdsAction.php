<?php

declare(strict_types=1);

namespace App\Actions\HouseAd;

use App\Enums\AdSlot;
use App\Models\HouseAd;
use App\Models\Media;
use App\Repositories\HouseAdRepository;

/**
 * The browser suite's own ads: one running ad per placed slot (the home
 * feature, the area sponsor, the conditions sponsor), all with the given
 * picture, reset to the same state on every run; any other running ad is
 * turned off so the daily pick always shows these. Only `lec:browser:seed`
 * runs it.
 */
final readonly class SeedBrowserHouseAdsAction
{
    /** @var array<string, string> slot value => headline */
    public const array ADS = [
        'home_feature' => 'E2E home feature',
        'area_sponsor' => 'E2E area sponsor',
        'conditions_sponsor' => 'E2E conditions sponsor',
    ];

    public function __construct(
        private HouseAdRepository $ads,
        private SaveHouseAdAction $save,
    ) {}

    public function execute(Media $picture): void
    {
        foreach (self::ADS as $slot => $headline) {
            $this->save->execute($this->ads->query()->where('headline', $headline)->first(), [
                'name' => $headline,
                'headline' => $headline,
                'body' => 'A sponsored card the browser suite reads.',
                'button_label' => 'Learn more',
                'url' => 'https://example.com/e2e-'.str_replace('_', '-', $slot),
                'media_id' => $picture->id,
                'slots' => [AdSlot::from($slot)->value],
                'area_ids' => [],
                'starts_on' => null,
                'ends_on' => null,
                'is_active' => true,
            ]);
        }

        $others = $this->ads->query()->where('is_active', true)->whereNotIn('headline', array_values(self::ADS))->get();

        foreach ($others as $ad) {
            /** @var HouseAd $ad */
            $this->save->execute($ad, ['is_active' => false]);
        }
    }
}

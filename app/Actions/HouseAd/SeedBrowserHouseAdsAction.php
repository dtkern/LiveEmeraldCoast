<?php

declare(strict_types=1);

namespace App\Actions\HouseAd;

use App\Enums\AdSlot;
use App\Models\Media;
use App\Repositories\HouseAdRepository;

/**
 * The browser suite's own ads: one running ad per placed slot (the home
 * feature, the area sponsor, the conditions sponsor, the category sponsor
 * of the fishing chip), all with the given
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
        'category_sponsor' => 'E2E fishing sponsor',
    ];

    /** @var array<string, list<string>> slot value => category pages */
    private const array CATEGORIES = [
        'category_sponsor' => ['fishing'],
    ];

    public function __construct(
        private HouseAdRepository $ads,
        private SaveHouseAdAction $save,
    ) {}

    public function execute(Media $picture): void
    {
        foreach (self::ADS as $slot => $headline) {
            $this->save->execute($this->ads->findByHeadline($headline), [
                'name' => $headline,
                'headline' => $headline,
                'body' => 'A sponsored card the browser suite reads.',
                'button_label' => 'Learn more',
                'url' => 'https://example.com/e2e-'.str_replace('_', '-', $slot),
                'media_id' => $picture->id,
                'slots' => [AdSlot::from($slot)->value],
                'area_ids' => [],
                'categories' => self::CATEGORIES[$slot] ?? [],
                'starts_on' => null,
                'ends_on' => null,
                'is_active' => true,
            ]);
        }

        foreach ($this->ads->activeExcept(array_values(self::ADS)) as $ad) {
            $this->save->execute($ad, ['is_active' => false]);
        }
    }
}

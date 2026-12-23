<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\PageContext;
use App\Enums\AdSlot;
use App\Services\Ads\SponsoredCards;
use Filament\Forms\Components\Select;
use Illuminate\Contracts\View\View;

/**
 * The sponsored card of a slot (the home page feature or the area sponsor):
 * today's own ad for the page's place, labeled "Sponsored"; nothing at all
 * when no ad runs in the slot.
 */
final readonly class SponsoredCardSection implements LiveSection
{
    /** @var list<AdSlot> */
    private const array SLOTS = [AdSlot::HomeFeature, AdSlot::AreaSponsor];

    public function __construct(private SponsoredCards $cards) {}

    public function type(): string
    {
        return 'sponsored_card';
    }

    public function label(): string
    {
        return 'Sponsored card';
    }

    public function variants(): array
    {
        return ['band'];
    }

    public function fields(): array
    {
        return ['slot'];
    }

    public function formSchema(): array
    {
        $options = [];

        foreach (self::SLOTS as $slot) {
            $options[$slot->value] = $slot->label();
        }

        return [
            Select::make('slot')
                ->label('Slot')
                ->options($options)
                ->default(AdSlot::HomeFeature->value)
                ->selectablePlaceholder(false)
                ->helperText('Shows one of your own ads for this slot, a different one each day. Nothing shows when none runs.'),
        ];
    }

    public function render(array $data, string $variant, PageContext $context): View
    {
        $slot = AdSlot::tryFrom(is_string($data['slot'] ?? null) ? $data['slot'] : '');

        return view('site.sections.sponsored_card.band', [
            'ad' => $this->cards->for(in_array($slot, self::SLOTS, true) ? $slot : AdSlot::HomeFeature, $context),
        ]);
    }
}

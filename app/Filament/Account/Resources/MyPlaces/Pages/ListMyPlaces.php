<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\MyPlaces\Pages;

use App\Filament\Account\Resources\MyPlaces\MyPlaceResource;
use App\Models\User;
use App\Repositories\PlaceClaimRepository;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;

/**
 * The places the member manages, then their claims still waiting or not
 * approved, with the editor's note.
 */
final class ListMyPlaces extends ListRecords
{
    protected static string $resource = MyPlaceResource::class;

    /** The resource's own label ("My places"), not Filament's title case. */
    public function getTitle(): string
    {
        return self::getResource()::getPluralModelLabel();
    }

    public function getFooter(): View
    {
        /** @var User $member */
        $member = auth()->user();

        return view('filament.account.my-place-claims', ['claims' => app(PlaceClaimRepository::class)->openOrDeclinedOf($member)]);
    }
}

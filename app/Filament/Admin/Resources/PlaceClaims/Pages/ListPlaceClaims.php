<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PlaceClaims\Pages;

use App\Filament\Admin\Resources\PlaceClaims\PlaceClaimResource;
use Filament\Resources\Pages\ListRecords;

final class ListPlaceClaims extends ListRecords
{
    protected static string $resource = PlaceClaimResource::class;
}

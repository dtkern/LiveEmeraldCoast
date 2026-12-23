<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PlaceReports\Pages;

use App\Filament\Admin\Resources\PlaceReports\PlaceReportResource;
use Filament\Resources\Pages\ListRecords;

final class ListPlaceReports extends ListRecords
{
    protected static string $resource = PlaceReportResource::class;
}

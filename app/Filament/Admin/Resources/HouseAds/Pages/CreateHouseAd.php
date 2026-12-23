<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\HouseAds\Pages;

use App\Actions\HouseAd\SaveHouseAdAction;
use App\Filament\Admin\Resources\HouseAds\HouseAdResource;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CreateHouseAd extends CreateRecord
{
    protected static string $resource = HouseAdResource::class;

    protected static ?string $title = 'New own ad';

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveHouseAdAction::class)->execute(null, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}

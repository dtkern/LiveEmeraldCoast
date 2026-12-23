<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\MyPlaces\Pages;

use App\Actions\Place\UpdateClaimedPlaceAction;
use App\Filament\Account\Resources\Events\Pages\CreateEvent;
use App\Filament\Account\Resources\MyPlaces\MyPlaceResource;
use App\Models\Place;
use App\Models\User;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * @property Place $record
 */
final class EditMyPlace extends EditRecord
{
    protected static string $resource = MyPlaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label('View on site')->color('gray')
                ->url(fn (): string => route('places.show', $this->record->slug), shouldOpenInNewTab: true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return Arr::only($data, UpdateClaimedPlaceAction::FIELDS);
    }

    /**
     * @param  Place  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $member */
        $member = auth()->user();

        try {
            return app(UpdateClaimedPlaceAction::class)->execute($member, $record, [
                ...Arr::only($data, UpdateClaimedPlaceAction::FIELDS),
                'photo' => CreateEvent::photoBytes($data['photo'] ?? null),
            ]);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Saved. The page shows your changes now.';
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\HouseAds\Pages;

use App\Actions\HouseAd\DeleteHouseAdAction;
use App\Actions\HouseAd\SaveHouseAdAction;
use App\Filament\Admin\Resources\HouseAds\HouseAdResource;
use App\Models\HouseAd;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property HouseAd $record
 */
final class EditHouseAd extends EditRecord
{
    protected static string $resource = HouseAdResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete')
                ->label('Delete')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->action(function (): void {
                    app(DeleteHouseAdAction::class)->execute($this->record);
                    $this->redirect(HouseAdResource::getUrl('index'));
                }),
        ];
    }

    /**
     * The form shows the ad's slots as their values and its dates as dates.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['slots'] = $this->record->slots->map(fn ($slot): string => $slot->value)->all();
        $data['starts_on'] = $this->record->starts_on?->toDateString();
        $data['ends_on'] = $this->record->ends_on?->toDateString();
        $data['media_id'] = (string) $this->record->media_id;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var HouseAd $record */
        try {
            return app(SaveHouseAdAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}

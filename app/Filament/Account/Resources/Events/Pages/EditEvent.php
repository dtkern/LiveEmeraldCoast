<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\Events\Pages;

use App\Actions\Event\UpdateSubmittedEventAction;
use App\Filament\Account\Resources\Events\EventResource;
use App\Models\Event;
use App\Models\User;
use App\Support\MemberEventInput;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property Event $record
 */
final class EditEvent extends EditRecord
{
    protected static string $resource = EventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EventResource::withdrawAction()->record($this->record)
                ->successRedirectUrl(EventResource::getUrl('index')),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Send for review')
            ->visible(fn (): bool => EventResource::isEditable($this->record));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return MemberEventInput::formValues($this->record);
    }

    /**
     * @param  Event  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $member */
        $member = auth()->user();

        try {
            return app(UpdateSubmittedEventAction::class)->execute($member, $record, $data, CreateEvent::photoBytes($data['photo'] ?? null));
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Saved. The editor will review your event again.';
    }
}

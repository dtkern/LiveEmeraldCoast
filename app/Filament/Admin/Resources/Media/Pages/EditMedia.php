<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Media\Pages;

use App\Actions\Media\UpdateMediaAction;
use App\Filament\Admin\Resources\Media\MediaResource;
use App\Models\Media;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Alt text, source and credit of a picture, through UpdateMediaAction.
 */
final class EditMedia extends EditRecord
{
    protected static string $resource = MediaResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Media $record */
        try {
            return app(UpdateMediaAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PostCategories\Pages;

use App\Actions\PostCategory\SavePostCategoryAction;
use App\Filament\Admin\Resources\PostCategories\PostCategoryResource;
use App\Models\PostCategory;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class EditPostCategory extends EditRecord
{
    protected static string $resource = PostCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var PostCategory $record */
        try {
            return app(SavePostCategoryAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}

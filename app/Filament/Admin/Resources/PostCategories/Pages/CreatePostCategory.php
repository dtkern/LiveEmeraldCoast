<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PostCategories\Pages;

use App\Actions\PostCategory\SavePostCategoryAction;
use App\Filament\Admin\Resources\PostCategories\PostCategoryResource;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CreatePostCategory extends CreateRecord
{
    protected static string $resource = PostCategoryResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SavePostCategoryAction::class)->execute(null, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}

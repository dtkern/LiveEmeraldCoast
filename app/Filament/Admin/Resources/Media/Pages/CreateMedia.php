<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Media\Pages;

use App\Enums\MediaSource;
use App\Filament\Admin\Resources\Media\MediaResource;
use App\Services\Media\MediaUploader;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Uploads a picture through MediaUploader (source OwnerUpload).
 */
final class CreateMedia extends CreateRecord
{
    protected static string $resource = MediaResource::class;

    protected static ?string $title = 'Upload picture';

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $upload = $data['upload'] ?? null;
        $content = $upload instanceof TemporaryUploadedFile ? (string) $upload->get() : '';

        try {
            return app(MediaUploader::class)->store(
                $content,
                MediaSource::OwnerUpload,
                alt: self::filledOrNull($data['alt'] ?? null),
                credit: self::filledOrNull($data['credit'] ?? null),
                license: self::filledOrNull($data['license'] ?? null),
                creditUrl: self::filledOrNull($data['credit_url'] ?? null),
                field: 'upload',
            );
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    private static function filledOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}

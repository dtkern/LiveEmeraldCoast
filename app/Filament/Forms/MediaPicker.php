<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use App\Enums\MediaSource;
use App\Repositories\MediaRepository;
use App\Services\Media\MediaUploader;
use Filament\Forms\Components\FileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * A picture field whose state is a `media.id`: a new upload goes into the
 * library through MediaUploader (source OwnerUpload) and the field keeps its
 * id; the current picture shows from the library. Removing it clears the
 * field, never the library.
 */
final class MediaPicker extends FileUpload
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->image();
        $this->maxSize(MediaUploader::MAX_MEGABYTES * 1024);
        $this->fetchFileInformation(false);

        $this->saveUploadedFileUsing(static function (MediaPicker $component, TemporaryUploadedFile $file): string {
            $media = app(MediaUploader::class)->store((string) $file->get(), MediaSource::OwnerUpload, field: $component->getStatePath());

            return (string) $media->id;
        });

        $this->getUploadedFileUsing(static function (string $file): ?array {
            $media = is_numeric($file) ? app(MediaRepository::class)->find((int) $file) : null;

            if ($media === null) {
                return null;
            }

            return [
                'name' => $media->alt ?? basename($media->path),
                'size' => 0,
                'type' => 'image/webp',
                'url' => $media->url(480),
            ];
        });

        $this->deleteUploadedFileUsing(static function (): void {});
    }

    /**
     * The media id in a picker's state while editing (a list of uploads) or once saved (the id).
     */
    public static function idOf(mixed $state): ?int
    {
        $id = null;

        foreach (is_array($state) ? $state : [$state] as $value) {
            if (is_numeric($value)) {
                $id = (int) $value;
            }
        }

        return $id;
    }
}

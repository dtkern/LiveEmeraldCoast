<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\Events\Pages;

use App\Actions\Event\SubmitEventAction;
use App\Enums\ReviewStatus;
use App\Filament\Account\Resources\Events\EventResource;
use App\Models\Event;
use App\Models\User;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class CreateEvent extends CreateRecord
{
    protected static string $resource = EventResource::class;

    protected static ?string $title = 'Share an event';

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $member */
        $member = auth()->user();

        try {
            return app(SubmitEventAction::class)->execute($member, $data, self::photoBytes($data['photo'] ?? null));
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }

    protected function getCreatedNotificationTitle(): string
    {
        /** @var Event $event */
        $event = $this->record;

        return $event->review_status === ReviewStatus::Approved ? 'Thanks! Your event is live.' : 'Thanks! The editor will review your event soon.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * The uploaded photo's bytes, taken off the local disk (the file is
     * deleted: the media library keeps its own copy).
     */
    public static function photoBytes(mixed $path): ?string
    {
        $path = is_array($path) ? (array_values($path)[0] ?? null) : $path;

        if (! is_string($path) || ! str_starts_with($path, EventResource::UPLOAD_DIRECTORY.'/') || str_contains($path, '..') || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($path);
        Storage::disk('local')->delete($path);

        return $bytes;
    }
}

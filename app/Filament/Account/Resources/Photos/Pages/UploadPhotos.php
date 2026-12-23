<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\Photos\Pages;

use App\Actions\GalleryPhoto\SubmitPhotosAction;
use App\Filament\Account\Resources\Photos\PhotoResource;
use App\Models\User;
use App\Repositories\BeachRepository;
use App\Repositories\TownRepository;
use App\Services\Media\MediaUploader;
use App\Support\PhotoPlace;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Share photos of a town or beach (`?place=town:{id}` picks it): up to 10
 * at a time, after confirming they are the member's. Saves through
 * SubmitPhotosAction.
 *
 * @property-read Schema $form
 */
final class UploadPhotos extends Page
{
    protected static string $resource = PhotoResource::class;

    protected static ?string $title = 'Share photos';

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(?string $place = null): void
    {
        $place ??= request()->query('place');

        $this->form->fill(['place' => PhotoPlace::parse($place) === null ? null : $place, 'rights' => false]);
    }

    public function form(Schema $schema): Schema
    {
        $perUpload = (int) config('lec.events.members.photos_per_upload');

        return $schema->statePath('data')->components([
            Select::make('place')->label('Place')->required()->searchable()->options(fn (): array => [
                'Towns' => app(TownRepository::class)->allVisible()->mapWithKeys(fn ($town): array => ["town:{$town->id}" => $town->name])->all(),
                'Beaches' => app(BeachRepository::class)->visible()->mapWithKeys(fn ($beach): array => ["beach:{$beach->id}" => $beach->name])->all(),
            ]),
            FileUpload::make('photos')->label('Photos')->required()->multiple()->maxFiles($perUpload)->image()
                ->disk('local')->directory(PhotoResource::UPLOAD_DIRECTORY)->visibility('private')->preventFilePathTampering()
                ->maxSize(MediaUploader::MAX_MEGABYTES * 1024)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->helperText("JPG, PNG or WebP, up to {$perUpload} at a time and 12 MB each. Phone photos are turned upright and their location data removed."),
            TextInput::make('caption')->label('Caption (optional)')->maxLength(SubmitPhotosAction::CAPTION_MAX),
            Checkbox::make('rights')->label('These photos are mine, and I allow LiveEmeraldCoast to show them with my display name.')->accepted()
                ->validationMessages(['accepted' => 'Please confirm the photos are yours.']),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('submit')
                ->footer([
                    Actions::make([Action::make('submit')->label('Send photos')->submit('submit')])->key('form-actions'),
                ]),
        ]);
    }

    public function submit(): void
    {
        $data = $this->form->getState();
        $place = PhotoPlace::parse($data['place'] ?? null);
        /** @var User $member */
        $member = auth()->user();
        $paths = array_values(array_filter((array) ($data['photos'] ?? []), 'is_string'));

        try {
            if ($place === null) {
                throw ValidationException::withMessages(['place' => 'Pick a town or beach that is shown on the site.']);
            }

            app(SubmitPhotosAction::class)->execute(
                $member,
                $place[0],
                $place[1],
                array_map(fn (string $path): string => (string) Storage::disk('local')->get($path), $paths),
                is_string($data['caption'] ?? null) ? $data['caption'] : null,
                (bool) ($data['rights'] ?? false),
            );
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        } finally {
            Storage::disk('local')->delete($paths);
        }

        Notification::make()->success()
            ->title($member->is_trusted ? 'Your photos are live.' : 'Thanks! Your photos will appear once they\'re reviewed.')
            ->send();

        $this->redirect(PhotoResource::getUrl('index'));
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Posts\Pages;

use App\Actions\Post\DeletePostAction;
use App\Actions\Post\PublishPostAction;
use App\Actions\Post\SavePostAction;
use App\Actions\Post\UnpublishPostAction;
use App\Enums\PublishStatus;
use App\Filament\Admin\Resources\Posts\PostResource;
use App\Models\Post;
use App\Services\Content\PostPreviewUrl;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The post editor with Preview, Publish (saves first; a future publish date
 * schedules), Unpublish and Delete. Writes go through the post Actions.
 *
 * @property Post $record
 */
final class EditPost extends EditRecord
{
    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Preview')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->url(fn (): string => PostPreviewUrl::for($this->record), shouldOpenInNewTab: true),
            Action::make('publish')
                ->label('Publish')
                ->icon(Heroicon::OutlinedGlobeAlt)
                ->visible(fn (): bool => $this->record->status !== PublishStatus::Published)
                ->action(function (): void {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $post = app(PublishPostAction::class)->execute($this->record);
                    Notification::make()->success()
                        ->title($post->isScheduled() ? 'Scheduled for '.$post->published_at?->format('F j, Y g:i A').'.' : 'Published.')
                        ->send();
                }),
            Action::make('unpublish')
                ->label(fn (): string => $this->record->isScheduled() ? 'Cancel schedule' : 'Unpublish')
                ->color('gray')
                ->visible(fn (): bool => $this->record->status === PublishStatus::Published)
                ->requiresConfirmation()
                ->action(function (): void {
                    app(UnpublishPostAction::class)->execute($this->record);
                    Notification::make()->success()->title('The post is a draft again.')->send();
                }),
            Action::make('delete')
                ->label('Delete')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->action(function (): void {
                    app(DeletePostAction::class)->execute($this->record);
                    Notification::make()->success()->title('Post deleted.')->send();
                    $this->redirect(PostResource::getUrl('index'));
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Post $record */
        try {
            return app(SavePostAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }

    protected function afterSave(): void
    {
        $this->fillForm();
    }
}

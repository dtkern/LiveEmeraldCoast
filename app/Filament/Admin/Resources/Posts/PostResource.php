<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Posts;

use App\Enums\PublishStatus;
use App\Filament\Admin\Resources\Posts\Pages\CreatePost;
use App\Filament\Admin\Resources\Posts\Pages\EditPost;
use App\Filament\Admin\Resources\Posts\Pages\ListPosts;
use App\Filament\Forms\MediaPicker;
use App\Filament\Forms\SeoFieldset;
use App\Filament\Forms\SharePreviewSeo;
use App\Models\Post;
use App\Repositories\PostRepository;
use App\Services\Content\SlugGenerator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Blog posts: the editor, scheduling by publish date, and the list.
 */
final class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|\UnitEnum|null $navigationGroup = 'Blog';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpan(2)->columns(2)->schema([
                TextInput::make('title')->required()->maxLength(160)->live(debounce: 500)->columnSpanFull(),
                TextInput::make('slug')
                    ->label('Address')
                    ->prefix(rtrim((string) config('app.url'), '/').'/blog/')
                    ->required()
                    ->maxLength(140)
                    ->columnSpanFull()
                    ->suffixAction(
                        Action::make('generateSlug')
                            ->label('Generate from title')
                            ->icon(Heroicon::OutlinedArrowPath)
                            ->action(function (Get $get, Set $set, ?Post $record): void {
                                $set('slug', SlugGenerator::unique(
                                    (string) $get('title'),
                                    fn (string $slug): bool => app(PostRepository::class)->slugIsTaken($slug, $record?->id),
                                ));
                            }),
                    ),
                Textarea::make('excerpt')->rows(2)->maxLength(300)->columnSpanFull()
                    ->helperText('Shown in lists and, by default, as the search description.'),
                RichEditor::make('body_html')->label('Text')->columnSpanFull()
                    ->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['blockquote', 'bulletList', 'orderedList'], ['undo', 'redo']]),
            ]),
            Section::make()->columnSpan(1)->schema([
                DateTimePicker::make('published_at')->label('Publish date')->seconds(false)
                    ->helperText('Empty: now, when you publish. A future date schedules the post.'),
                Select::make('post_category_id')->label('Category')->relationship('category', 'name')->preload(),
                MediaPicker::make('cover_media_id')->label('Cover picture'),
                TextInput::make('sponsored_by')->label('Sponsored by')->maxLength(120)
                    ->helperText('Shows "Sponsored by …" and marks the outside links as sponsored.'),
            ]),
            SeoFieldset::make(seoFor: SharePreviewSeo::forPost(...))->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('category'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->limit(60),
                TextColumn::make('category.name')->label('Category'),
                TextColumn::make('status_label')->label('Status')->badge()
                    ->state(fn (Post $record): string => $record->statusLabel())
                    ->color(fn (string $state): string => match ($state) {
                        'Published' => 'success',
                        'Scheduled' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')->label('Publish date')->dateTime()->sortable(),
                TextColumn::make('updated_at')->label('Last updated')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('post_category_id')->label('Category')->relationship('category', 'name'),
                SelectFilter::make('status')->options([
                    PublishStatus::Draft->value => PublishStatus::Draft->label(),
                    PublishStatus::Published->value => PublishStatus::Published->label(),
                ]),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }
}

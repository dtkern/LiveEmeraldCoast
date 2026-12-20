<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PostCategories;

use App\Filament\Admin\Resources\PostCategories\Pages\CreatePostCategory;
use App\Filament\Admin\Resources\PostCategories\Pages\EditPostCategory;
use App\Filament\Admin\Resources\PostCategories\Pages\ListPostCategories;
use App\Filament\Forms\SeoFieldset;
use App\Filament\Forms\SharePreviewSeo;
use App\Models\PostCategory;
use App\Repositories\PostCategoryRepository;
use App\Services\Content\SlugGenerator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class PostCategoryResource extends Resource
{
    protected static ?string $model = PostCategory::class;

    protected static ?string $modelLabel = 'category';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|\UnitEnum|null $navigationGroup = 'Blog';

    protected static ?int $navigationSort = 21;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(80)->live(debounce: 500),
                TextInput::make('slug')
                    ->label('Address')
                    ->prefix(rtrim((string) config('app.url'), '/').'/blog/category/')
                    ->required()
                    ->maxLength(140)
                    ->suffixAction(
                        Action::make('generateSlug')
                            ->label('Generate from name')
                            ->icon(Heroicon::OutlinedArrowPath)
                            ->action(function (Get $get, Set $set, ?PostCategory $record): void {
                                $set('slug', SlugGenerator::unique(
                                    (string) $get('name'),
                                    fn (string $slug): bool => app(PostCategoryRepository::class)->slugIsTaken($slug, $record?->id),
                                ));
                            }),
                    ),
                Textarea::make('description')->rows(2)->maxLength(300)->columnSpanFull(),
            ]),
            SeoFieldset::make('name', SharePreviewSeo::forCategory(...)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('posts'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('slug')->label('Address')->formatStateUsing(fn (string $state): string => '/blog/category/'.$state),
                TextColumn::make('posts_count')->label('Posts')->sortable(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPostCategories::route('/'),
            'create' => CreatePostCategory::route('/create'),
            'edit' => EditPostCategory::route('/{record}/edit'),
        ];
    }
}

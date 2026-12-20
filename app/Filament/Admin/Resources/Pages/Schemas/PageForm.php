<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Pages\Schemas;

use App\Enums\PageKind;
use App\Filament\Forms\SeoFieldset;
use App\Filament\Forms\SharePreviewSeo;
use App\Models\Page;
use App\Repositories\PageRepository;
use App\Services\Content\SlugGenerator;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * The page editor: Content, Sections, SEO and Menu. The home page and intro
 * pages have no address and no menu entry.
 */
final class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        $isCustom = fn (?Page $record): bool => $record === null || $record->kind === PageKind::Custom;

        return $schema->columns(1)->components([
            Tabs::make('page')->persistTabInQueryString()->tabs([
                Tab::make('Content')->columns(2)->schema([
                    TextInput::make('title')->required()->maxLength(160)->live(debounce: 500)->columnSpanFull(),
                    TextInput::make('slug')
                        ->label('Address')
                        ->prefix(rtrim((string) config('app.url'), '/').'/')
                        ->maxLength(140)
                        ->required($isCustom)
                        ->visible($isCustom)
                        ->suffixAction(
                            Action::make('generateSlug')
                                ->label('Generate from title')
                                ->icon(Heroicon::OutlinedArrowPath)
                                ->action(function (Get $get, Set $set, ?Page $record): void {
                                    $set('slug', SlugGenerator::unique(
                                        (string) $get('title'),
                                        fn (string $slug): bool => app(PageRepository::class)->slugIsTaken($slug, $record?->id)
                                            || in_array($slug, (array) config('lec.reserved_slugs'), true),
                                    ));
                                }),
                        ),
                    TextInput::make('sponsored_by')->label('Sponsored by')->maxLength(120)
                        ->helperText('Shows "Sponsored by …" on the page and marks its outside links as sponsored.'),
                ]),
                Tab::make('Sections')->schema([
                    Builder::make('sections')
                        ->hiddenLabel()
                        ->blocks(SectionBlocks::all())
                        ->collapsible()
                        ->reorderable()
                        ->blockNumbers(false)
                        ->addActionLabel('Add a section'),
                ]),
                Tab::make('SEO')->schema([SeoFieldset::make(seoFor: SharePreviewSeo::forPage(...))]),
                Tab::make('Menu')->visible($isCustom)->columns(3)->schema([
                    Toggle::make('show_in_nav')->label('Show in the site menu')->columnSpanFull(),
                    TextInput::make('nav_label')->label('Menu label')->maxLength(40)->placeholder('The page title'),
                    TextInput::make('nav_position')->label('Position')->numeric()->default(0)
                        ->helperText('After the built-in menu items, lowest first.'),
                ]),
            ]),
        ]);
    }
}

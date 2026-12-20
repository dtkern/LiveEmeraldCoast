<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Pages\Schemas;

use App\Data\SectionDefinition;
use App\Filament\Forms\MediaPicker;
use App\Services\Content\LiveSectionRegistry;
use App\Services\Content\SectionRegistry;
use App\Support\SafeLink;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

/**
 * The page builder blocks, one per type of the SectionRegistry: a layout
 * select and the fields of the type (live types: their formSchema()). A
 * block's state is `{variant, ...fields}`; toSections() and
 * toBuilderState() map it to and from the stored `{type, variant, data}`.
 */
final class SectionBlocks
{
    /**
     * @return list<Block>
     */
    public static function all(): array
    {
        $blocks = [];

        foreach (app(SectionRegistry::class)->all() as $definition) {
            $blocks[] = Block::make($definition->type)
                ->label(fn (?array $state): string => self::labelOf($definition, $state))
                ->columns(2)
                ->schema([
                    Select::make('variant')
                        ->label('Layout')
                        ->options(self::variantOptions($definition))
                        ->default($definition->variants[0])
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        ->columnSpanFull(),
                    ...self::fields($definition),
                ]);
        }

        return $blocks;
    }

    /**
     * Stored sections → builder items.
     *
     * @param  array<mixed>  $sections
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function toBuilderState(array $sections): array
    {
        $items = [];

        foreach ($sections as $section) {
            if (is_array($section) && is_string($section['type'] ?? null)) {
                $data = is_array($section['data'] ?? null) ? $section['data'] : [];
                $items[] = ['type' => $section['type'], 'data' => ['variant' => $section['variant'] ?? null, ...$data]];
            }
        }

        return $items;
    }

    /**
     * Builder items → `{type, variant, data}` for SavePageAction.
     *
     * @return list<array{type: mixed, variant: mixed, data: array<string, mixed>}>
     */
    public static function toSections(mixed $items): array
    {
        $sections = [];

        foreach (is_array($items) ? $items : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $data = is_array($item['data'] ?? null) ? $item['data'] : [];
            $variant = $data['variant'] ?? null;
            unset($data['variant']);

            $sections[] = ['type' => $item['type'] ?? null, 'variant' => $variant, 'data' => $data];
        }

        return $sections;
    }

    /**
     * @param  array<string, mixed>|null  $state
     */
    private static function labelOf(SectionDefinition $definition, ?array $state): string
    {
        $variant = $definition->resolveVariant(is_string($state['variant'] ?? null) ? $state['variant'] : null);

        return $definition->label.' · '.self::variantName($variant);
    }

    /**
     * @return array<string, string>
     */
    private static function variantOptions(SectionDefinition $definition): array
    {
        $options = [];

        foreach ($definition->variants as $variant) {
            $options[$variant] = self::variantName($variant);
        }

        return $options;
    }

    private static function variantName(string $variant): string
    {
        return ucfirst(str_replace('_', ' ', $variant));
    }

    /**
     * @return list<Component>
     */
    private static function fields(SectionDefinition $definition): array
    {
        if ($definition->isLive) {
            return app(LiveSectionRegistry::class)->find($definition->type)?->formSchema() ?? [];
        }

        return match ($definition->type) {
            'hero' => [
                TextInput::make('headline')->maxLength(160)->columnSpanFull(),
                Textarea::make('subheadline')->rows(2)->maxLength(300)->columnSpanFull(),
                MediaPicker::make('image_media_id')->label('Picture')->columnSpanFull(),
                TextInput::make('cta_label')->label('Button label')->maxLength(40),
                TextInput::make('cta_url')->label('Button link')->maxLength(255)->regex(SafeLink::PATTERN)->validationMessages(['regex' => SafeLink::MESSAGE])->placeholder('/towns/destin or https://…'),
            ],
            'rich_text' => [
                self::richEditor('html')->label('Text')->columnSpanFull(),
                TextInput::make('anchor')->label('Anchor')->maxLength(40)
                    ->helperText('Optional. Lets you link to this text with #anchor. Lowercase letters, numbers and hyphens.'),
            ],
            'image_gallery' => [
                MediaPicker::make('media_ids')->label('Pictures')->multiple()->reorderable()->maxFiles(12)->columnSpanFull(),
                TextInput::make('caption')->maxLength(200)->columnSpanFull(),
            ],
            'faq' => [
                TextInput::make('heading')->maxLength(120)->columnSpanFull(),
                Repeater::make('items')->label('Questions')
                    ->schema([
                        TextInput::make('question')->required()->maxLength(200),
                        self::richEditor('answer_html')->label('Answer'),
                    ])
                    ->maxItems(20)->collapsible()->columnSpanFull(),
            ],
            'cta_band' => [
                TextInput::make('headline')->maxLength(120)->columnSpanFull(),
                Textarea::make('text')->rows(2)->maxLength(300)->columnSpanFull(),
                TextInput::make('cta_label')->label('Button label')->maxLength(40),
                TextInput::make('cta_url')->label('Button link')->maxLength(255)->regex(SafeLink::PATTERN)->validationMessages(['regex' => SafeLink::MESSAGE]),
            ],
            'link_cards' => [
                TextInput::make('heading')->maxLength(120)->columnSpanFull(),
                Repeater::make('items')->label('Cards')
                    ->schema([
                        TextInput::make('title')->required()->maxLength(80),
                        TextInput::make('url')->label('Link')->maxLength(255)->regex(SafeLink::PATTERN)->validationMessages(['regex' => SafeLink::MESSAGE]),
                        Textarea::make('text')->rows(2)->maxLength(200)->columnSpanFull(),
                        MediaPicker::make('image_media_id')->label('Picture')->columnSpanFull(),
                    ])
                    ->columns(2)->maxItems(12)->collapsible()->columnSpanFull(),
            ],
            default => [],
        };
    }

    private static function richEditor(string $name): RichEditor
    {
        return RichEditor::make($name)
            ->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['blockquote', 'bulletList', 'orderedList'], ['undo', 'redo']]);
    }
}

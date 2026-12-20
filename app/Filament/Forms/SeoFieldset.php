<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use App\Data\SeoMeta;
use App\Repositories\MediaRepository;
use App\Services\Seo\SeoMetaBuilder;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

/**
 * The SEO fields of a page, post or category (App\Support\SeoColumns) with
 * character counters, the default each empty field falls back to, and a
 * preview of the share card as Facebook and X show it.
 */
final class SeoFieldset
{
    /**
     * @param  string  $titleField  the record's own title field, the default of the search and share titles
     * @param  (Closure(Get, ?Model): SeoMeta)|null  $seoFor  the record's SEO head from the form state (SharePreviewSeo); the preview shows its share card
     */
    public static function make(string $titleField = 'title', ?Closure $seoFor = null): Section
    {
        return Section::make('Search and sharing')
            ->description('Leave a field empty to use the default shown under it.')
            ->columns(2)
            ->schema([
                self::counted(TextInput::make('seo_title')->label('Search title'), 70)
                    ->helperText('Default: the title, followed by the site name.'),
                TextInput::make('canonical_url')->label('Canonical address')->url()->maxLength(255)
                    ->helperText('Default: this page\'s own address. Set it only when the same content lives elsewhere.'),
                self::counted(Textarea::make('seo_description')->label('Search description')->rows(2), 170)
                    ->helperText('Default: the first 160 characters of the text.')
                    ->columnSpanFull(),
                Toggle::make('noindex')->label('Hide from search engines')->columnSpanFull(),
                self::counted(TextInput::make('og_title')->label('Share title'), 95)
                    ->helperText('Default: the search title, without the site name.'),
                MediaPicker::make('og_image_media_id')->label('Share image')
                    ->helperText('Default: the hero picture, then the site\'s default share image. 1200 × 630 works best.'),
                self::counted(Textarea::make('og_description')->label('Share description')->rows(2), 200)
                    ->helperText('Default: the search description.')
                    ->columnSpanFull(),
                ViewField::make('share_preview')
                    ->view('filament.forms.share-preview')
                    ->dehydrated(false)
                    ->columnSpanFull()
                    ->viewData(fn (Get $get, ?Model $record): array => ['preview' => $seoFor !== null ? self::previewOf($seoFor($get, $record)) : self::previewData([
                        'title' => $get($titleField),
                        'slug' => $get('slug'),
                        'seo_title' => $get('seo_title'),
                        'seo_description' => $get('seo_description'),
                        'og_title' => $get('og_title'),
                        'og_description' => $get('og_description'),
                        'og_image_media_id' => $get('og_image_media_id'),
                    ])]),
            ]);
    }

    /**
     * The share card of a SEO head.
     *
     * @return array{title: string, description: string, host: string, image_url: string|null}
     */
    public static function previewOf(SeoMeta $seo): array
    {
        return [
            'title' => $seo->ogTitle,
            'description' => $seo->ogDescription,
            'host' => (string) parse_url((string) config('app.url'), PHP_URL_HOST),
            'image_url' => $seo->ogImage?->url,
        ];
    }

    /**
     * What the share card shows for the form state, defaults applied.
     *
     * @param  array<string, mixed>  $state
     * @return array{title: string, description: string, host: string, image_url: string|null}
     */
    public static function previewData(array $state): array
    {
        $title = self::text($state['og_title'] ?? null)
            ?? self::text($state['seo_title'] ?? null)
            ?? self::text($state['title'] ?? null)
            ?? 'Untitled';

        $description = self::text($state['og_description'] ?? null)
            ?? self::text($state['seo_description'] ?? null)
            ?? 'The first 160 characters of the text.';

        $media = app(MediaRepository::class)->find(MediaPicker::idOf($state['og_image_media_id'] ?? null));

        return [
            'title' => $title,
            'description' => mb_strlen($description) > SeoMetaBuilder::DESCRIPTION_LENGTH ? SeoMetaBuilder::excerpt($description) : $description,
            'host' => (string) parse_url((string) config('app.url'), PHP_URL_HOST),
            'image_url' => $media?->url(960),
        ];
    }

    /**
     * @template T of TextInput|Textarea
     *
     * @param  T  $field
     * @return T
     */
    private static function counted(TextInput|Textarea $field, int $max): TextInput|Textarea
    {
        return $field
            ->maxLength($max)
            ->live(debounce: 500)
            ->hint(fn (?string $state): string => mb_strlen((string) $state)." / {$max}");
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

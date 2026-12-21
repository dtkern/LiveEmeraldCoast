<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use App\Data\PageContext;
use App\Data\SeoMeta;
use App\Enums\PageKind;
use App\Filament\Admin\Resources\Pages\Schemas\SectionBlocks;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Town;
use App\Services\Seo\SeoMetaBuilder;
use App\Support\SeoColumns;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The share card of the editor, built by the same SeoMetaBuilder as the
 * public page from an unsaved copy of the record filled with the form state,
 * so the editor shows exactly what Facebook and X will get.
 */
final class SharePreviewSeo
{
    public static function forPage(Get $get, ?Page $record): SeoMeta
    {
        $page = $record?->replicate() ?? new Page(['kind' => PageKind::Custom, 'slug' => '']);
        $page->forceFill([
            'title' => (string) $get('title'),
            'slug' => $record?->kind === PageKind::Custom || $record === null ? (string) $get('slug') : $page->slug,
            'sections' => self::withMediaIds(SectionBlocks::toSections($get('sections'))),
            ...self::seoState($get),
        ]);

        $subject = $record?->kind === PageKind::Intro ? $record->subject : null;
        $builder = app(SeoMetaBuilder::class);

        return match (true) {
            $subject instanceof Town => $builder->forTown($subject, $page),
            $subject instanceof Area => $builder->forArea($subject, $page),
            $subject instanceof Beach => $builder->forBeach($subject, $page),
            default => $builder->forPage($page, new PageContext(null, null)),
        };
    }

    public static function forPost(Get $get, ?Post $record): SeoMeta
    {
        $post = $record?->replicate() ?? new Post;
        $post->forceFill([
            'title' => (string) $get('title'),
            'slug' => (string) $get('slug'),
            'excerpt' => $get('excerpt'),
            'body_html' => (string) $get('body_html'),
            'cover_media_id' => MediaPicker::idOf($get('cover_media_id')),
            'post_category_id' => is_numeric($get('post_category_id')) ? (int) $get('post_category_id') : null,
            ...self::seoState($get),
        ]);

        return app(SeoMetaBuilder::class)->forPost($post);
    }

    public static function forCategory(Get $get, ?PostCategory $record): SeoMeta
    {
        $category = $record?->replicate() ?? new PostCategory;
        $category->forceFill([
            'name' => (string) $get('name'),
            'slug' => (string) $get('slug'),
            'description' => $get('description'),
            ...self::seoState($get),
        ]);

        return app(SeoMetaBuilder::class)->forCategory($category);
    }

    /**
     * @return array<string, mixed>
     */
    private static function seoState(Get $get): array
    {
        $state = [];

        foreach (SeoColumns::FIELDS as $field) {
            $state[$field] = $get($field);
        }

        $state['og_image_media_id'] = MediaPicker::idOf($state['og_image_media_id']);
        $state['noindex'] = (bool) $state['noindex'];

        return $state;
    }

    /**
     * Picture fields hold the picker's upload state while editing: their media ids.
     *
     * @param  list<array{type: mixed, variant: mixed, data: array<string, mixed>}>  $sections
     * @return list<array{type: mixed, variant: mixed, data: array<string, mixed>}>
     */
    private static function withMediaIds(array $sections): array
    {
        foreach ($sections as $index => $section) {
            if (array_key_exists('image_media_id', $section['data'])) {
                $sections[$index]['data']['image_media_id'] = MediaPicker::idOf($section['data']['image_media_id']);
            }
        }

        return $sections;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Models\Beach;
use App\Models\Post;
use App\Services\Settings\Settings;

/**
 * Structured data (schema.org) blocks of public pages.
 */
final readonly class JsonLdBuilder
{
    private const array SOCIAL_KEYS = ['facebook', 'instagram', 'x', 'tiktok', 'youtube', 'pinterest', 'linkedin'];

    public function __construct(private Settings $settings) {}

    /**
     * The home page: the site and the organization behind it, with its social profiles.
     *
     * @return array<string, mixed>
     */
    public function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $this->siteName(),
            'url' => self::siteUrl().'/',
            'publisher' => $this->organization(),
        ];
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $items): array
    {
        $elements = [];

        foreach ($items as $index => $item) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    /**
     * A beach: where it is and the town it is in.
     *
     * @return array<string, mixed>
     */
    public function beach(Beach $beach, string $url): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Beach',
            'name' => $beach->name,
            'url' => $url,
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $beach->latitude,
                'longitude' => (float) $beach->longitude,
            ],
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => $beach->town->name,
                'addressRegion' => 'FL',
                'addressCountry' => 'US',
            ],
        ];
    }

    /**
     * A blog post, written and published by the site's organization.
     *
     * @return array<string, mixed>
     */
    public function blogPosting(Post $post, string $url, ?string $imageUrl): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $post->title,
            'mainEntityOfPage' => $url,
            ...($post->published_at === null ? [] : ['datePublished' => $post->published_at->toIso8601String()]),
            ...($post->updated_at === null ? [] : ['dateModified' => $post->updated_at->toIso8601String()]),
            ...($imageUrl === null ? [] : ['image' => $imageUrl]),
            'author' => $this->organization(),
            'publisher' => $this->organization(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function organization(): array
    {
        $sameAs = [];

        foreach (self::SOCIAL_KEYS as $key) {
            $url = $this->settings->get("social.{$key}");

            if (is_string($url) && $url !== '') {
                $sameAs[] = $url;
            }
        }

        return [
            '@type' => 'Organization',
            'name' => $this->siteName(),
            'url' => self::siteUrl().'/',
            ...($sameAs === [] ? [] : ['sameAs' => $sameAs]),
        ];
    }

    public static function siteUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    private function siteName(): string
    {
        return (string) $this->settings->get('site.name');
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Seo;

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

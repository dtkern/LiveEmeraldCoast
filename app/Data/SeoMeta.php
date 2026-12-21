<?php

declare(strict_types=1);

namespace App\Data;

/**
 * The `<head>` of one public page, rendered by `x-site.head`. `robots` is
 * null when the page is indexable; `jsonLd` holds the structured data
 * blocks, one object each; `ogType` is `article` on a blog post.
 */
final readonly class SeoMeta
{
    /**
     * @param  list<array<string, mixed>>  $jsonLd
     */
    public function __construct(
        public string $title,
        public string $description,
        public string $canonical,
        public ?string $robots,
        public string $siteName,
        public string $ogTitle,
        public string $ogDescription,
        public ?SeoImage $ogImage,
        public string $ogType = 'website',
        public ?string $twitterSite = null,
        public array $jsonLd = [],
    ) {}

    public function twitterCard(): string
    {
        return $this->ogImage === null ? 'summary' : 'summary_large_image';
    }

    /**
     * @param  list<array<string, mixed>>  $jsonLd
     */
    public function withJsonLd(array $jsonLd): self
    {
        return new self(
            $this->title, $this->description, $this->canonical, $this->robots, $this->siteName,
            $this->ogTitle, $this->ogDescription, $this->ogImage, $this->ogType, $this->twitterSite, $jsonLd,
        );
    }

    public function withRobots(?string $robots): self
    {
        return new self(
            $this->title, $this->description, $this->canonical, $robots, $this->siteName,
            $this->ogTitle, $this->ogDescription, $this->ogImage, $this->ogType, $this->twitterSite, $this->jsonLd,
        );
    }

    public function withOgImage(?SeoImage $ogImage): self
    {
        return new self(
            $this->title, $this->description, $this->canonical, $this->robots, $this->siteName,
            $this->ogTitle, $this->ogDescription, $ogImage, $this->ogType, $this->twitterSite, $this->jsonLd,
        );
    }

    public function withCanonical(string $canonical): self
    {
        return new self(
            $this->title, $this->description, $canonical, $this->robots, $this->siteName,
            $this->ogTitle, $this->ogDescription, $this->ogImage, $this->ogType, $this->twitterSite, $this->jsonLd,
        );
    }
}

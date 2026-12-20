<?php

declare(strict_types=1);

namespace App\Data;

/**
 * One section type of the page builder and its layout variants. Every
 * variant renders the same `data` fields; the first variant is the default.
 */
final readonly class SectionDefinition
{
    /**
     * @param  non-empty-list<string>  $variants  the default first
     * @param  list<string>  $fields  the keys of `data`, in builder order
     * @param  array<string, mixed>  $sampleData  example `data` with every field (render tests, browser seed)
     * @param  bool  $isLive  filled from data at render time (LiveSection)
     * @param  list<string>  $htmlFields  fields holding editor HTML, cleaned by the purifier
     * @param  array<string, list<string>>  $itemFields  list fields (`items`) and the keys of each item
     */
    public function __construct(
        public string $type,
        public string $label,
        public array $variants,
        public array $fields,
        public array $sampleData,
        public bool $isLive = false,
        public array $htmlFields = [],
        public array $itemFields = [],
    ) {}

    /**
     * The variant itself when the type declares it; the default otherwise.
     */
    public function resolveVariant(?string $variant): string
    {
        return in_array($variant, $this->variants, true) ? $variant : $this->variants[0];
    }
}

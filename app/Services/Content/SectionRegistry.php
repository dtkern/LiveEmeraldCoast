<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Data\SectionDefinition;
use InvalidArgumentException;

/**
 * The section types of the page builder: the static ones (the owner writes
 * their content) first, then the live ones of LiveSectionRegistry.
 */
final readonly class SectionRegistry
{
    /**
     * The optional `anchor` of a `rich_text` section, rendered as its id (`/page#parking`).
     */
    public const string ANCHOR_PATTERN = '/^[a-z][a-z0-9-]{0,39}$/';

    public function __construct(private LiveSectionRegistry $liveSections) {}

    public static function validAnchorOrNull(mixed $anchor): ?string
    {
        return is_string($anchor) && preg_match(self::ANCHOR_PATTERN, $anchor) === 1 ? $anchor : null;
    }

    /**
     * @return array<string, SectionDefinition> by type
     */
    public function all(): array
    {
        $definitions = self::staticDefinitions();

        foreach ($this->liveSections->all() as $type => $section) {
            $definitions[$type] = new SectionDefinition(
                type: $type,
                label: $section->label(),
                variants: $section->variants(),
                fields: $section->fields(),
                sampleData: array_fill_keys($section->fields(), null),
                isLive: true,
            );
        }

        return $definitions;
    }

    public function has(string $type): bool
    {
        return array_key_exists($type, $this->all());
    }

    public function get(string $type): SectionDefinition
    {
        return $this->all()[$type] ?? throw new InvalidArgumentException("Unknown section type [{$type}].");
    }

    public function find(string $type): ?SectionDefinition
    {
        return $this->all()[$type] ?? null;
    }

    /**
     * The variant when the type declares it; its first variant otherwise.
     */
    public function resolveVariant(string $type, ?string $variant): string
    {
        return $this->get($type)->resolveVariant($variant);
    }

    /**
     * @return array<string, SectionDefinition>
     */
    private static function staticDefinitions(): array
    {
        return [
            'hero' => new SectionDefinition(
                type: 'hero',
                label: 'Hero',
                variants: ['full_bleed', 'split'],
                fields: ['headline', 'subheadline', 'image_media_id', 'cta_label', 'cta_url'],
                sampleData: [
                    'headline' => "What's on near you this weekend",
                    'subheadline' => 'Panama City → Pensacola · updated every hour',
                    'image_media_id' => null,
                    'cta_label' => 'See this weekend',
                    'cta_url' => '/',
                ],
            ),
            'rich_text' => new SectionDefinition(
                type: 'rich_text',
                label: 'Text',
                variants: ['default', 'narrow'],
                fields: ['html', 'anchor'],
                sampleData: [
                    'html' => '<h2>Before you go</h2><p>Parking fills by 10 a.m. on summer weekends. Bring water, reef-safe sunscreen and a bag for your trash.</p>',
                    'anchor' => 'before-you-go',
                ],
                htmlFields: ['html'],
            ),
            'image_gallery' => new SectionDefinition(
                type: 'image_gallery',
                label: 'Pictures',
                variants: ['grid', 'strip'],
                fields: ['media_ids', 'caption'],
                sampleData: ['media_ids' => [], 'caption' => 'Sunrise on the Gulf'],
            ),
            'faq' => new SectionDefinition(
                type: 'faq',
                label: 'Questions and answers',
                variants: ['accordion'],
                fields: ['heading', 'items'],
                sampleData: [
                    'heading' => 'Good to know',
                    'items' => [
                        ['question' => 'Are dogs allowed on the beach?', 'answer_html' => '<p>Only on the marked dog beaches, on a leash.</p>'],
                        ['question' => 'What do the flag colors mean?', 'answer_html' => '<p>Green is calm, yellow is moderate surf, red is high surf, double red means the water is closed.</p>'],
                    ],
                ],
                itemFields: ['items' => ['question', 'answer_html']],
            ),
            'cta_band' => new SectionDefinition(
                type: 'cta_band',
                label: 'Call to action',
                variants: ['light', 'dark'],
                fields: ['headline', 'text', 'cta_label', 'cta_url'],
                sampleData: [
                    'headline' => 'Get the weekend in your inbox',
                    'text' => 'Events, beach conditions and new places, every Thursday.',
                    'cta_label' => 'Sign up',
                    'cta_url' => '/',
                ],
            ),
            'link_cards' => new SectionDefinition(
                type: 'link_cards',
                label: 'Link cards',
                variants: ['row', 'grid'],
                fields: ['heading', 'items'],
                sampleData: [
                    'heading' => 'Plan your day',
                    'items' => [
                        ['title' => 'Beaches', 'text' => 'Access points, parking and flags.', 'url' => '/', 'image_media_id' => null],
                        ['title' => 'Events', 'text' => 'Festivals, concerts and markets.', 'url' => '/', 'image_media_id' => null],
                        ['title' => 'Eat', 'text' => 'Seafood, breakfast and sunset spots.', 'url' => '/', 'image_media_id' => null],
                    ],
                ],
                itemFields: ['items' => ['title', 'text', 'url', 'image_media_id']],
            ),
        ];
    }
}

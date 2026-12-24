<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Support\SafeLink;

/**
 * Normalizes sections before they are stored: only known types survive,
 * each as `{type, variant, data}` with a variant of its type and exactly the
 * fields of the type (missing ones null, unknown ones dropped; list items
 * keep only their own keys). Fields named `html` or ending in `_html` go
 * through the purifier; an invalid `anchor` becomes null.
 */
final readonly class PageSanitizer
{
    public function __construct(
        private SectionRegistry $registry,
        private HtmlSanitizer $htmlSanitizer,
    ) {}

    /**
     * @param  iterable<mixed>  $sections
     * @param  bool  $sponsored  the page is sponsored: links to other sites get `nofollow sponsored`
     * @param  bool  $unsponsor  the page just stopped being sponsored: those links lose `sponsored`
     * @return list<array{type: string, variant: string, data: array<string, mixed>}>
     */
    public function sanitize(iterable $sections, bool $sponsored = false, bool $unsponsor = false): array
    {
        $cleaned = [];

        foreach ($sections as $section) {
            if (! is_array($section) || ! is_string($section['type'] ?? null)) {
                continue;
            }

            $definition = $this->registry->find($section['type']);

            if ($definition === null) {
                continue;
            }

            $data = is_array($section['data'] ?? null) ? $section['data'] : [];
            $fields = [];

            foreach ($definition->fields as $field) {
                $value = $data[$field] ?? null;

                $fields[$field] = match (true) {
                    isset($definition->itemFields[$field]) => $this->items($value, $definition->itemFields[$field], $sponsored, $unsponsor),
                    $field === 'anchor' => SectionRegistry::validAnchorOrNull($value),
                    default => $this->value($field, $value, $sponsored, $unsponsor),
                };
            }

            $variant = $section['variant'] ?? null;

            $cleaned[] = [
                'type' => $definition->type,
                'variant' => $definition->resolveVariant(is_string($variant) ? $variant : null),
                'data' => $fields,
            ];
        }

        return $cleaned;
    }

    /**
     * Editor HTML outside sections (blog posts), with the same rules.
     */
    public function sanitizeHtml(?string $html, bool $sponsored = false, bool $unsponsor = false): ?string
    {
        return $this->htmlSanitizer->clean($html, $sponsored, $unsponsor);
    }

    private function value(string $field, mixed $value, bool $sponsored, bool $unsponsor): mixed
    {
        if ($field === 'html' || str_ends_with($field, '_html')) {
            return $this->htmlSanitizer->clean(is_string($value) ? $value : null, $sponsored, $unsponsor);
        }

        if ($field === 'cta_url' || $field === 'url') {
            return SafeLink::href($value);
        }

        return $value;
    }

    /**
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    private function items(mixed $items, array $keys, bool $sponsored, bool $unsponsor): array
    {
        $cleaned = [];

        foreach (is_array($items) ? $items : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $row = [];

            foreach ($keys as $key) {
                $row[$key] = $this->value($key, $item[$key] ?? null, $sponsored, $unsponsor);
            }

            $cleaned[] = $row;
        }

        return $cleaned;
    }
}

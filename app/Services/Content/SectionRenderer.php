<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Data\PageContext;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;

/**
 * Renders stored sections: a static type through
 * `site.sections.{type}.{variant}` with every field of the type (missing ones
 * null), a live type through its LiveSection. An unknown type renders
 * nothing (and is logged); an unknown variant renders the first one.
 */
final readonly class SectionRenderer
{
    public function __construct(
        private SectionRegistry $registry,
        private LiveSectionRegistry $liveSections,
    ) {}

    /**
     * @param  iterable<mixed>  $sections
     */
    public function render(iterable $sections, PageContext $context): HtmlString
    {
        $html = '';

        foreach ($sections as $section) {
            if (is_array($section)) {
                $html .= $this->renderOne($section, $context);
            }
        }

        return new HtmlString($html);
    }

    /**
     * @param  array<mixed>  $section
     */
    private function renderOne(array $section, PageContext $context): string
    {
        $type = is_string($section['type'] ?? null) ? $section['type'] : '';
        $definition = $this->registry->find($type);

        if ($definition === null) {
            Log::warning('Skipped a section of an unknown type.', ['type' => $type]);

            return '';
        }

        $variant = $definition->resolveVariant(is_string($section['variant'] ?? null) ? $section['variant'] : null);
        $stored = is_array($section['data'] ?? null) ? $section['data'] : [];
        $data = [];

        foreach ($definition->fields as $field) {
            $data[$field] = $stored[$field] ?? null;
        }

        $live = $this->liveSections->find($type);

        if ($live !== null) {
            return $live->render($data, $variant, $context)->render();
        }

        return view("site.sections.{$type}.{$variant}", [
            'data' => $data,
            'variant' => $variant,
            'context' => $context,
        ])->render();
    }
}

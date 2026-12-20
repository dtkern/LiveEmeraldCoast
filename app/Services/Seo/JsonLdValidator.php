<?php

declare(strict_types=1);

namespace App\Services\Seo;

/**
 * Checks the `application/ld+json` blocks of a page: each must parse and
 * carry `@context` and `@type`; every BreadcrumbList item needs `position`,
 * `name` and `item`. Used by the tests and the browser suite.
 */
final class JsonLdValidator
{
    /**
     * @return list<string> the problems found; empty means valid
     */
    public function validateHtml(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);
        $problems = [];

        foreach ($matches[1] as $index => $json) {
            $block = json_decode($json, true);
            $label = 'Block '.($index + 1);

            if (! is_array($block)) {
                $problems[] = "{$label}: not valid JSON.";

                continue;
            }

            foreach (['@context', '@type'] as $key) {
                if (! isset($block[$key])) {
                    $problems[] = "{$label}: missing {$key}.";
                }
            }

            if (($block['@type'] ?? null) === 'BreadcrumbList') {
                foreach (is_array($block['itemListElement'] ?? null) ? $block['itemListElement'] : [] as $position => $item) {
                    foreach (['position', 'name', 'item'] as $key) {
                        if (! is_array($item) || ! isset($item[$key])) {
                            $problems[] = "{$label}: breadcrumb ".($position + 1)." is missing {$key}.";
                        }
                    }
                }
            }
        }

        return $problems;
    }
}

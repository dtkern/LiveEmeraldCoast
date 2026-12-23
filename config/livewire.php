<?php

declare(strict_types=1);

/**
 * Livewire settings that differ from the package defaults; every other key
 * comes from the package's own config file.
 *
 * The rich text editor sends an edit inside a list as a property path such as
 * `data.sections.{key}.data.html.content.2.content.0.content.0.content.1.text`
 * (15 segments, deeper for nested lists), so the default limit of 10 makes the
 * owner unable to save any text section that holds a list. 32 keeps the
 * guard against abusive payloads while leaving room for three list levels.
 */
return [
    'payload' => [
        'max_size' => 1024 * 1024,
        'max_nesting_depth' => 32,
        'max_calls' => 50,
        'max_components' => 200,
    ],
];

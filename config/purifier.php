<?php

declare(strict_types=1);

/**
 * mews/purifier (HTMLPurifier). Editor HTML (rich text sections, FAQ
 * answers, blog posts) goes through App\Services\Content\HtmlSanitizer with
 * the `default` allow-list below: no scripts, handlers, iframes, styles or
 * classes. The definition is not cached on disk, so HtmlSanitizer's link
 * transform never meets a stale definition.
 */
return [
    'encoding' => 'UTF-8',
    'finalize' => true,
    'ignoreNonStrings' => false,
    'cachePath' => storage_path('app/purifier'),
    'cacheFileMode' => 0755,
    'settings' => [
        'default' => [
            'HTML.Doctype' => 'XHTML 1.0 Transitional',
            'HTML.Allowed' => 'p,h2,h3,h4,ul,ol,li,strong,em,a[href|title|rel],img[src|alt],blockquote,br',
            'Attr.AllowedRel' => 'nofollow,noopener,noreferrer,sponsored',
            'URI.AllowedSchemes' => ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true],
            'AutoFormat.AutoParagraph' => false,
            'AutoFormat.RemoveEmpty' => true,
            'Cache.DefinitionImpl' => null,
        ],
    ],
];

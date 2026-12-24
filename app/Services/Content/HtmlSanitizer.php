<?php

declare(strict_types=1);

namespace App\Services\Content;

use HTMLPurifier_Config;
use Mews\Purifier\Purifier;

/**
 * Editor HTML keeps only `p, h2, h3, h4, ul, ol, li, strong, em,
 * a[href|title|rel], img[src|alt], blockquote, br` (config/purifier.php);
 * links to other sites get their rel (ExternalLinkRel).
 */
final readonly class HtmlSanitizer
{
    public function __construct(private Purifier $purifier) {}

    /**
     * The sanitized HTML; null when nothing is left.
     */
    public function clean(?string $html, bool $sponsored = false, bool $unsponsor = false): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $unsponsor = $unsponsor && ! $sponsored;
        $definitionId = match (true) {
            $sponsored => 'lec-sponsored',
            $unsponsor => 'lec-unsponsored',
            default => 'lec-default',
        };
        $siteHost = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        /** mews/purifier rebinds the hook to itself, so it only sees what it captures. */
        $clean = trim((string) $this->purifier->clean($html, 'default', function (HTMLPurifier_Config $config) use ($definitionId, $siteHost, $sponsored, $unsponsor): void {
            $config->set('HTML.DefinitionID', $definitionId);
            $config->set('HTML.DefinitionRev', 1);

            $definition = $config->maybeGetRawHTMLDefinition();

            if ($definition !== null) {
                $definition->info_attr_transform_post['external-link-rel'] = new ExternalLinkRel($siteHost, $sponsored, $unsponsor);
            }
        }));

        return $clean === '' ? null : $clean;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Contracts\NewsletterLinks;

/**
 * The links in an owner's note, sent through the click counter like every
 * other link of an issue. A link to a page of the site written as a path
 * ("/events/…") is made absolute first, since mail has no site to resolve
 * it against. Mail, phone and other non-web links stay as they are.
 */
final class NoteLinks
{
    /**
     * @param  string  $html  purified note HTML (double-quoted attributes)
     */
    public static function track(string $html, NewsletterLinks $links): string
    {
        return (string) preg_replace_callback('/(<a\b[^>]*?\bhref=")([^"]*)(")/i', function (array $match) use ($links): string {
            $url = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
                $url = rtrim((string) config('app.url'), '/').$url;
            }

            if (! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
                return $match[0];
            }

            return $match[1].e($links->to($url, 'note')).$match[3];
        }, $html);
    }
}

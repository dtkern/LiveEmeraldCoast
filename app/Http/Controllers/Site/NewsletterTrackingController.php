<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\NewsletterDelivery\RecordClickAction;
use App\Actions\NewsletterDelivery\RecordOpenAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Counts opens (a 1×1 picture) and clicks (a signed redirect) of the
 * newsletter. Neither says whether a token is known.
 */
final class NewsletterTrackingController
{
    /** A transparent 1×1 GIF. */
    private const string PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function open(string $token, RecordOpenAction $record): Response
    {
        $record->execute($token);

        return response((string) base64_decode(self::PIXEL, true), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * The route's `signed:relative` middleware has checked the signature
     * before this runs, so `to` is a link the site wrote.
     */
    public function click(Request $request, string $token, RecordClickAction $record): RedirectResponse
    {
        $to = $request->query('to');
        $key = $request->query('k');
        $ad = $request->query('ad');

        abort_unless(is_string($to) && preg_match('#^https?://#i', $to) === 1, 404);

        $record->execute(
            $token,
            is_string($key) ? $key : '',
            $to,
            is_string($ad) && ctype_digit($ad) ? (int) $ad : null,
        );

        return redirect()->away($to, 302);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\Subscriber\ConfirmSubscriptionAction;
use App\Actions\Subscriber\SubscribeAction;
use App\Actions\Subscriber\UnsubscribeAction;
use App\Models\Subscriber;
use App\Repositories\AreaRepository;
use App\Services\Seo\SeoMetaBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * The newsletter signup (the band on every page and the full form at
 * /newsletter), its signed confirm page (a button that posts) and the signed
 * unsubscribe page.
 * Every accepted signup answers the same, whatever the address's state; a
 * filled hidden `website` field (a bot) is answered the same with nothing stored.
 */
final readonly class NewsletterController
{
    public const string THANKS = 'Thanks! Check your inbox to confirm your subscription.';

    public function __construct(private SeoMetaBuilder $seo) {}

    public function show(AreaRepository $areas): View
    {
        return view('site.newsletter.show', [
            'areas' => $areas->ordered(),
            'seo' => $this->seo->forNewsletter(),
        ]);
    }

    public function store(Request $request, SubscribeAction $subscribe): RedirectResponse
    {
        [$back, $source] = $this->back($request);

        if (filled($request->input('website'))) {
            return redirect()->to($back.'#newsletter')->with('status', self::THANKS);
        }

        $extra = $request->input('extra_area_ids', []);

        $subscribe->execute(
            is_string($request->input('email')) ? $request->input('email') : '',
            is_numeric($request->input('home_area_id')) ? (int) $request->input('home_area_id') : 0,
            array_values(array_map(intval(...), array_filter(is_array($extra) ? $extra : [], is_numeric(...)))),
            $source,
        );

        return redirect()->to($back.'#newsletter')->with('status', self::THANKS);
    }

    /**
     * The mailed link only shows a button: mail filters that open every link
     * in a message must not confirm an address its owner never clicked.
     */
    public function confirm(Subscriber $subscriber): View
    {
        return view('site.newsletter.confirm', [
            'action' => URL::temporarySignedRoute('newsletter.confirm.store', now()->addDay(), ['subscriber' => $subscriber->id]),
            'seo' => $this->seo->forNewsletter(hidden: true),
        ]);
    }

    public function confirmStore(Subscriber $subscriber, ConfirmSubscriptionAction $confirm): View
    {
        $confirm->execute($subscriber);

        return view('site.newsletter.confirmed', ['seo' => $this->seo->forNewsletter(hidden: true)]);
    }

    public function unsubscribe(Subscriber $subscriber): View
    {
        return view('site.newsletter.unsubscribe', [
            'action' => URL::signedRoute('newsletter.unsubscribe.store', ['subscriber' => $subscriber->id]),
            'seo' => $this->seo->forNewsletter(hidden: true),
        ]);
    }

    public function unsubscribeStore(Subscriber $subscriber, UnsubscribeAction $unsubscribe): View
    {
        $unsubscribe->execute($subscriber);

        return view('site.newsletter.unsubscribed', ['seo' => $this->seo->forNewsletter(hidden: true)]);
    }

    /**
     * The page the form was on (same host only, else home) and its path.
     *
     * @return array{0: string, 1: string|null}
     */
    private function back(Request $request): array
    {
        $referer = $request->headers->get('referer');

        if (is_string($referer) && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
            $url = strtok($referer, '#');

            return [(string) $url, '/'.ltrim((string) parse_url($referer, PHP_URL_PATH), '/')];
        }

        return [url('/'), null];
    }
}

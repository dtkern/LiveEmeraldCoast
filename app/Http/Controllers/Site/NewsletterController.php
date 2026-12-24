<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\Subscriber\ChangeAreasAction;
use App\Actions\Subscriber\ConfirmSubscriptionAction;
use App\Actions\Subscriber\SubscribeAction;
use App\Actions\Subscriber\UnsubscribeAction;
use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Repositories\AreaRepository;
use App\Repositories\NewsletterDeliveryRepository;
use App\Services\Seo\SeoMetaBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * The newsletter signup (the band on every page and the full form at
 * /newsletter), its signed confirm page (a button that posts), the signed
 * unsubscribe page (whose form is also the one-click unsubscribe of every
 * issue) and the signed page where a subscriber changes their areas.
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

    public function unsubscribe(Request $request, Subscriber $subscriber): View
    {
        $parameters = ['subscriber' => $subscriber->id];

        if (is_string($request->query('d'))) {
            $parameters['d'] = $request->query('d');
        }

        return view('site.newsletter.unsubscribe', [
            'action' => URL::signedRoute('newsletter.unsubscribe.store', $parameters),
            'seo' => $this->seo->forNewsletter(hidden: true),
        ]);
    }

    /**
     * Also the target of the one-click `List-Unsubscribe-Post` (exempt from
     * the forgery check: the signature protects it). `d`, the delivery's
     * token, says which issue the unsubscribe came from.
     */
    public function unsubscribeStore(Request $request, Subscriber $subscriber, UnsubscribeAction $unsubscribe, NewsletterDeliveryRepository $deliveries): View
    {
        $token = $request->query('d');

        $unsubscribe->execute($subscriber, is_string($token) ? $deliveries->findByToken($token) : null);

        return view('site.newsletter.unsubscribed', ['seo' => $this->seo->forNewsletter(hidden: true)]);
    }

    public function areas(Subscriber $subscriber, AreaRepository $areas): View
    {
        return $this->areasPage($subscriber, $areas, saved: false);
    }

    public function areasStore(Request $request, Subscriber $subscriber, ChangeAreasAction $change, AreaRepository $areas): View
    {
        $extra = $request->input('extra_area_ids', []);

        $subscriber = $change->execute(
            $subscriber,
            is_numeric($request->input('home_area_id')) ? (int) $request->input('home_area_id') : 0,
            array_values(array_map(intval(...), array_filter(is_array($extra) ? $extra : [], is_numeric(...)))),
        );

        return $this->areasPage($subscriber, $areas, saved: $subscriber->status === SubscriberStatus::Confirmed);
    }

    private function areasPage(Subscriber $subscriber, AreaRepository $areas, bool $saved): View
    {
        return view('site.newsletter.areas', [
            'subscriber' => $subscriber,
            'areas' => $areas->ordered(),
            'subscribed' => $subscriber->status === SubscriberStatus::Confirmed,
            'saved' => $saved,
            'action' => URL::signedRoute('newsletter.areas.store', ['subscriber' => $subscriber->id], absolute: false),
            'seo' => $this->seo->forNewsletter(hidden: true),
        ]);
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

<?php

declare(strict_types=1);

use App\Actions\Subscriber\ConfirmSubscriptionAction;
use App\Actions\Subscriber\SubscribeAction;
use App\Actions\Subscriber\UnsubscribeAction;
use App\Enums\SubscriberStatus;
use App\Models\Area;
use App\Models\Subscriber;
use App\Notifications\ConfirmSubscription;
use Carbon\CarbonImmutable;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;
use Database\Seeders\HomePageSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

const THANKS = 'Thanks! Check your inbox to confirm your subscription.';

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
});

it('signs a visitor up as pending and mails a confirmation link', function (): void {
    Notification::fake();
    $area = Area::first();
    $this->post('/newsletter', ['email' => ' Sandy@Example.TEST ', 'home_area_id' => $area->id])
        ->assertRedirect()->assertSessionHas('status', THANKS);
    $subscriber = Subscriber::first();
    expect($subscriber)->email->toBe('sandy@example.test')->status->toBe(SubscriberStatus::Pending)
        ->and($subscriber->home_area_id)->toBe($area->id)
        ->and($subscriber->confirmation_sent_at)->not->toBeNull();
    Notification::assertSentOnDemand(ConfirmSubscription::class);
});

it('mails a signed confirm link valid for seven days, to the address', function (): void {
    Notification::fake();
    $this->post('/newsletter', ['email' => 'sandy@example.test', 'home_area_id' => Area::first()->id]);
    $subscriber = Subscriber::firstOrFail();

    Notification::assertSentOnDemand(ConfirmSubscription::class, function (ConfirmSubscription $notification, array $channels, AnonymousNotifiable $notifiable) use ($subscriber): bool {
        $mail = $notification->toMail($notifiable);
        $url = $mail->actionUrl;

        expect($notifiable->routes['mail'])->toBe('sandy@example.test')
            ->and($mail->subject)->toBe('Confirm your LiveEmeraldCoast newsletter')
            ->and($mail->actionText)->toBe('Yes, sign me up')
            ->and($mail->introLines)->toContain("Thanks for signing up for the weekly LiveEmeraldCoast newsletter: this weekend's events, beach conditions and new places, every Thursday.")
            ->and($mail->outroLines)->toContain("If you didn't sign up, ignore this email and you won't hear from us.")
            ->and($url)->toContain('/newsletter/confirm/'.$subscriber->id);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        expect((int) $query['expires'])->toBe(now()->addDays(7)->getTimestamp());

        return true;
    });
});

it('answers the same for a known address and sends no extra mail inside ten minutes', function (SubscriberStatus $status): void {
    Notification::fake();
    $area = Area::first();
    $subscriber = Subscriber::factory()->{$status->value}()->create([
        'email' => 'sandy@example.test', 'home_area_id' => $area->id, 'confirmation_sent_at' => now()->subMinutes(9),
    ]);

    $this->post('/newsletter', ['email' => 'Sandy@example.test', 'home_area_id' => $area->id])
        ->assertRedirect()->assertSessionHas('status', THANKS);

    expect(Subscriber::count())->toBe(1)->and($subscriber->fresh()->status)->toBe($status);
    Notification::assertNothingSent();
})->with([SubscriberStatus::Pending, SubscriberStatus::Confirmed]);

it('mails a pending address again once ten minutes have passed', function (): void {
    Notification::fake();
    $area = Area::first();
    Subscriber::factory()->pending()->create(['email' => 'sandy@example.test', 'home_area_id' => $area->id, 'confirmation_sent_at' => now()->subMinutes(11)]);

    $this->post('/newsletter', ['email' => 'sandy@example.test', 'home_area_id' => $area->id])->assertSessionHas('status', THANKS);

    Notification::assertSentOnDemandTimes(ConfirmSubscription::class, 1);
});

it("updates a pending address's areas but leaves a confirmed one alone", function (): void {
    Notification::fake();
    [$first, $second, $third] = Area::orderBy('position')->take(3)->get()->all();
    $pending = Subscriber::factory()->pending()->create(['email' => 'p@example.test', 'home_area_id' => $first->id]);
    $confirmed = Subscriber::factory()->confirmed()->create(['email' => 'c@example.test', 'home_area_id' => $first->id]);

    app(SubscribeAction::class)->execute('p@example.test', $second->id, [$third->id], '/');
    app(SubscribeAction::class)->execute('c@example.test', $second->id, [$third->id], '/');

    expect($pending->fresh()->home_area_id)->toBe($second->id)
        ->and($pending->fresh()->extraAreas->modelKeys())->toBe([$third->id])
        ->and($confirmed->fresh()->home_area_id)->toBe($first->id)
        ->and($confirmed->fresh()->extraAreas)->toBeEmpty();
});

it('shows a confirm button on the signed link and leaves the address waiting', function (): void {
    $s = Subscriber::factory()->pending()->create();
    $url = URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), ['subscriber' => $s->id]);

    $this->get($url)->assertOk()
        ->assertSee('Confirm my subscription')
        ->assertSee('action="'.e(url('/newsletter/confirm/'.$s->id)), false)
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    expect($s->fresh()->status)->toBe(SubscriberStatus::Pending);
});

it('confirms with the signed button and refuses a tampered or expired link', function (): void {
    $s = Subscriber::factory()->pending()->create();
    $page = URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), ['subscriber' => $s->id]);
    $post = URL::temporarySignedRoute('newsletter.confirm.store', now()->addDay(), ['subscriber' => $s->id]);

    $this->get($page.'x')->assertForbidden();
    $this->post($post.'x')->assertForbidden();
    expect($s->fresh()->status)->toBe(SubscriberStatus::Pending);

    $this->post($post)->assertOk()->assertSee("You're on the list.")->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    expect($s->fresh()->status)->toBe(SubscriberStatus::Confirmed);

    $this->travel(8)->days();
    $this->get(URL::temporarySignedRoute('newsletter.confirm', now()->subDay(), ['subscriber' => $s->id]))->assertForbidden();
    $this->post(URL::temporarySignedRoute('newsletter.confirm.store', now()->subDay(), ['subscriber' => $s->id]))->assertForbidden();
});

it('keeps the first confirmation time when confirmed twice', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 15:00', 'UTC'));
    $s = app(ConfirmSubscriptionAction::class)->execute(Subscriber::factory()->pending()->create());
    $this->travel(1)->days();

    expect(app(ConfirmSubscriptionAction::class)->execute($s)->confirmed_at?->toDateTimeString())->toBe('2027-03-10 15:00:00');
});

it('unsubscribes from a signed page with one button', function (): void {
    $s = Subscriber::factory()->confirmed()->create();
    $page = URL::signedRoute('newsletter.unsubscribe', ['subscriber' => $s->id]);
    $post = URL::signedRoute('newsletter.unsubscribe.store', ['subscriber' => $s->id]);

    $this->get($page.'x')->assertForbidden();
    $this->get($page)->assertOk()->assertSee('Unsubscribe')->assertSee('action="'.e($post).'"', false)
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    expect($s->fresh()->status)->toBe(SubscriberStatus::Confirmed);

    $this->post($post.'x')->assertForbidden();
    $this->post($post)->assertOk()->assertSee("You're unsubscribed.")->assertSee('Changed your mind? Sign up again.')
        ->assertSee('href="'.route('newsletter.show').'"', false);
    expect($s->fresh())->status->toBe(SubscriberStatus::Unsubscribed)->unsubscribed_at->not->toBeNull();
});

it('makes an unsubscribed address confirm again when it signs up again', function (): void {
    Notification::fake();
    $area = Area::first();
    $s = app(UnsubscribeAction::class)->execute(Subscriber::factory()->confirmed()->create(['email' => 'sandy@example.test', 'confirmation_sent_at' => now()->subMonth()]));

    $this->post('/newsletter', ['email' => 'sandy@example.test', 'home_area_id' => $area->id])->assertSessionHas('status', THANKS);

    expect($s->fresh())->status->toBe(SubscriberStatus::Pending)->unsubscribed_at->not->toBeNull();
    Notification::assertSentOnDemandTimes(ConfirmSubscription::class, 1);
});

it('keeps the opt-out time of a re-signed address until it confirms', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-03-10 15:00', 'UTC'));
    $s = app(UnsubscribeAction::class)->execute(Subscriber::factory()->confirmed()->create(['email' => 'sandy@example.test']));
    $this->travel(1)->days();

    app(SubscribeAction::class)->execute('sandy@example.test', Area::first()->id, [], null);
    expect($s->fresh()->unsubscribed_at?->toDateTimeString())->toBe('2027-03-10 15:00:00');

    app(ConfirmSubscriptionAction::class)->execute($s->fresh());
    expect($s->fresh())->status->toBe(SubscriberStatus::Confirmed)->unsubscribed_at->toBeNull();
});

it('answers a double-click on a new address with one subscriber, not an error', function (): void {
    Notification::fake();
    $area = Area::first();
    $raced = false;
    DB::listen(function (QueryExecuted $query) use (&$raced, $area): void {
        if (! $raced && str_starts_with($query->sql, 'select * from `subscribers` where `email`')) {
            $raced = true;
            DB::table('subscribers')->insert([
                'email' => 'sandy@example.test', 'home_area_id' => $area->id, 'status' => 'pending',
                'confirmation_sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    $this->post('/newsletter', ['email' => 'sandy@example.test', 'home_area_id' => $area->id])
        ->assertRedirect()->assertSessionHas('status', THANKS);

    expect($raced)->toBeTrue()
        ->and(Subscriber::where('email', 'sandy@example.test')->count())->toBe(1);
});

it('stores nothing when the hidden field is filled', function (): void {
    Notification::fake();
    $this->post('/newsletter', ['email' => 'bot@example.test', 'home_area_id' => Area::first()->id, 'website' => 'https://spam.test'])
        ->assertRedirect()->assertSessionHas('status', THANKS);

    expect(Subscriber::count())->toBe(0);
    Notification::assertNothingSent();
});

it('refuses an address that is not an email, and an unknown area', function (): void {
    $this->post('/newsletter', ['email' => 'not-an-email', 'home_area_id' => 999999])
        ->assertSessionHasErrors(['email', 'home_area_id']);

    expect(Subscriber::count())->toBe(0);
});

it('limits the form to five posts a minute', function (): void {
    Notification::fake();
    $area = Area::first();

    foreach (range(1, 5) as $i) {
        $this->post('/newsletter', ['email' => "s{$i}@example.test", 'home_area_id' => $area->id])->assertRedirect();
    }

    $this->post('/newsletter', ['email' => 's6@example.test', 'home_area_id' => $area->id])->assertStatus(429);
});

it('drops the home area and unknown ids from the extra areas', function (): void {
    Notification::fake();
    [$home, $extra] = Area::orderBy('position')->take(2)->get()->all();

    $this->post('/newsletter', ['email' => 'sandy@example.test', 'home_area_id' => $home->id, 'extra_area_ids' => [$home->id, $extra->id, 999999]])
        ->assertSessionHas('status', THANKS);

    expect(Subscriber::firstOrFail()->extraAreas->modelKeys())->toBe([$extra->id]);
});

it('goes back to the page the form was on and remembers it', function (): void {
    Notification::fake();

    $this->from(url('/events'))->post('/newsletter', ['email' => 'sandy@example.test', 'home_area_id' => Area::first()->id])
        ->assertRedirect(url('/events').'#newsletter');

    expect(Subscriber::firstOrFail()->source)->toBe('/events');
});

it('shows the signup band on every public page', function (string $path): void {
    $this->seed([BeachSeeder::class, HomePageSeeder::class]);

    $this->get($path)->assertOk()
        ->assertSee('The weekend, in your inbox')
        ->assertSee('Events, beach conditions and new places every Thursday.')
        ->assertSee('Sign me up')
        ->assertSee('name="website"', false)
        ->assertDontSee('name="extra_area_ids[]"', false);
})->with(['/', '/events', '/beaches']);

it('links to the newsletter page instead of a form on a page without a session', function (): void {
    $this->get('/a/b')->assertNotFound()
        ->assertSee('The weekend, in your inbox')
        ->assertSee('<a href="'.route('newsletter.show').'" class="inline-block rounded-full', false)
        ->assertDontSee('action="'.route('newsletter.store').'"', false);
});

it("preselects the visitor's area in the band", function (): void {
    $destin = Area::where('slug', 'destin')->firstOrFail();

    $html = (string) $this->withCookie('lec_town', 'destin')->get('/beaches')->assertOk()->getContent();
    preg_match('#<select id="newsletter-area".*?</select>#s', $html, $band);
    preg_match_all('#<option value="(\d+)"#', $band[0] ?? '', $values);
    preg_match_all('#<option value="(\d+)" selected#', $band[0] ?? '', $selected);

    expect(array_map('intval', $values[1]))->toBe(Area::orderBy('position')->pluck('id')->all())
        ->and(array_map('intval', $selected[1]))->toBe([$destin->id]);
});

it('shows the thank-you in the band after a signup', function (): void {
    $this->withSession(['status' => THANKS])->get('/beaches')->assertOk()->assertSee(THANKS);
});

it('shows the full form with the extra areas on the newsletter page', function (): void {
    $this->get('/newsletter')->assertOk()
        ->assertSee('<title>Newsletter', false)
        ->assertSee('Get the Emerald Coast&#039;s weekend events, beach conditions and new places in your inbox every Thursday.', false)
        ->assertSee('Also send me')
        ->assertSee('name="extra_area_ids[]"', false)
        ->assertSee('Your area');
});

it('keeps the first unsubscribe time when unsubscribed twice', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 15:00', 'UTC'));
    $s = app(UnsubscribeAction::class)->execute(Subscriber::factory()->confirmed()->create());
    $this->travel(1)->days();

    expect(app(UnsubscribeAction::class)->execute($s)->unsubscribed_at?->toDateTimeString())->toBe('2027-03-10 15:00:00');
});

it('answers a bad signature the same whether or not the subscriber exists', function (string $route): void {
    $known = Subscriber::factory()->create();

    $this->get(route($route, ['subscriber' => $known->id, 'signature' => 'forged']))->assertForbidden();
    $this->get(route($route, ['subscriber' => 987654, 'signature' => 'forged']))->assertForbidden();
    $this->post(route($route.'.store', ['subscriber' => 987654, 'signature' => 'forged']))->assertForbidden();
})->with(['newsletter.confirm', 'newsletter.unsubscribe']);

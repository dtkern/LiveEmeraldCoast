<?php

declare(strict_types=1);

use App\Actions\Subscriber\ConfirmSubscriptionAction;
use App\Actions\Subscriber\SubscribeAction;
use App\Enums\DeliveryStatus;
use App\Enums\SubscriberStatus;
use App\Enums\SuppressionReason;
use App\Filament\Admin\Resources\Subscribers\Pages\ListSubscribers;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use App\Models\Subscriber;
use App\Models\User;
use App\Notifications\ConfirmSubscription;
use App\Repositories\SubscriberRepository;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo(now()->setDate(2027, 1, 7)->setTime(12, 0));
    config(['lec.newsletter.sns_topic_arn' => 'arn:aws:sns:us-east-1:123456789012:lec-newsletter']);
    Http::fake([
        'https://sns.us-east-1.amazonaws.com/SimpleNotificationService-*' => Http::response(snsSigningKey()['pem']),
        'https://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription*' => Http::response('<ConfirmSubscriptionResponse/>'),
    ]);
    $this->subscriber = Subscriber::factory()->confirmed()->create(['email' => 'reader@example.com']);
    $this->delivery = NewsletterDelivery::factory()->create(['subscriber_id' => $this->subscriber->id]);
});

/**
 * Posts an SNS message the way SNS does: a JSON body sent as text/plain.
 *
 * @param  array<string, mixed>  $message
 */
function postSns(array $message): TestResponse
{
    return test()->call('POST', '/newsletter/ses', [], [], [], ['CONTENT_TYPE' => 'text/plain; charset=UTF-8'], (string) json_encode($message));
}

/**
 * Another issue's delivery to the same reader.
 */
function nextDelivery(Subscriber $subscriber, string $sendsOn): NewsletterDelivery
{
    return NewsletterDelivery::factory()
        ->for(NewsletterIssue::factory()->state(['sends_on' => $sendsOn]), 'issue')
        ->create(['subscriber_id' => $subscriber->id]);
}

it('accepts a correctly signed notification, version 1 and 2', function (string $version): void {
    $event = str_replace('TOKEN', $this->delivery->token, (string) file_get_contents(base_path('tests/Fixtures/sns/ses-delivery.json')));

    postSns(snsMessage('notification', ['Message' => $event, 'MessageId' => 'm-'.$version], $version))->assertOk();

    expect($this->delivery->fresh())
        ->status->toBe(DeliveryStatus::Delivered)
        ->delivered_at->not->toBeNull();
})->with(['1', '2']);

it('refuses a wrong signature, another topic, or a certificate outside amazonaws.com', function (): void {
    $good = sesNotification('ses-complaint', $this->delivery->token);

    postSns([...$good, 'Signature' => base64_encode('forged')])->assertForbidden();
    postSns(snsMessage('notification', ['Message' => $good['Message'], 'TopicArn' => 'arn:aws:sns:us-east-1:999999999999:other']))->assertForbidden();
    postSns(snsMessage('notification', ['Message' => $good['Message'], 'SigningCertURL' => 'https://evil.test/SimpleNotificationService-1.pem']))->assertForbidden();
    test()->call('POST', '/newsletter/ses', [], [], [], ['CONTENT_TYPE' => 'text/plain'], 'not json')->assertForbidden();

    expect($this->subscriber->fresh()->status)->toBe(SubscriberStatus::Confirmed)
        ->and($this->delivery->fresh()->status)->toBe(DeliveryStatus::Sent);
});

it('takes SNS posts without a session or a CSRF token', function (): void {
    app()->instance('env', 'local');

    $response = postSns(sesNotification('ses-delivery', $this->delivery->token))->assertOk();

    expect($response->headers->getCookies())->toBe([]);
});

it('confirms the SNS subscription', function (): void {
    postSns(snsMessage('subscription-confirmation'))->assertOk();

    Http::assertSent(fn ($request): bool => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription'));
});

it('does not follow a confirmation link outside amazonaws.com', function (): void {
    postSns(snsMessage('subscription-confirmation', ['SubscribeURL' => 'https://evil.test/?Action=ConfirmSubscription']))->assertOk();

    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'evil.test'));
});

it('suppresses on a hard bounce and on a complaint', function (): void {
    postSns(sesNotification('ses-bounce-permanent', $this->delivery->token))->assertOk();

    expect($this->delivery->fresh())->status->toBe(DeliveryStatus::Bounced)->bounced_at->not->toBeNull()
        ->and($this->subscriber->fresh())
        ->status->toBe(SubscriberStatus::Suppressed)
        ->suppressed_reason->toBe(SuppressionReason::HardBounce)
        ->suppressed_at->not->toBeNull();

    $other = Subscriber::factory()->confirmed()->create();
    $delivery = NewsletterDelivery::factory()->create(['subscriber_id' => $other->id]);
    postSns(sesNotification('ses-delivery', $delivery->token))->assertOk();
    postSns(sesNotification('ses-complaint', $delivery->token))->assertOk();

    expect($delivery->fresh())->status->toBe(DeliveryStatus::Complained)->complained_at->not->toBeNull()
        ->and($other->fresh())->status->toBe(SubscriberStatus::Suppressed)->suppressed_reason->toBe(SuppressionReason::Complaint);
});

it('suppresses after three soft bounces in a row, and a delivery resets the count', function (): void {
    $second = nextDelivery($this->subscriber, '2027-01-14');
    $third = nextDelivery($this->subscriber, '2027-01-21');
    $fourth = nextDelivery($this->subscriber, '2027-01-28');
    $fifth = nextDelivery($this->subscriber, '2027-02-04');

    postSns(sesNotification('ses-bounce-transient', $this->delivery->token))->assertOk();
    postSns(sesNotification('ses-bounce-transient', $second->token))->assertOk();
    expect($this->subscriber->fresh())->soft_bounce_count->toBe(2)->status->toBe(SubscriberStatus::Confirmed)
        ->and($second->fresh()->status)->toBe(DeliveryStatus::SoftBounced);

    postSns(sesNotification('ses-delivery', $third->token))->assertOk();
    expect($this->subscriber->fresh()->soft_bounce_count)->toBe(0);

    foreach ([$fourth, $fifth] as $delivery) {
        postSns(sesNotification('ses-bounce-transient', $delivery->token))->assertOk();
    }
    expect($this->subscriber->fresh()->status)->toBe(SubscriberStatus::Confirmed);

    $sixth = nextDelivery($this->subscriber, '2027-02-11');
    postSns(sesNotification('ses-bounce-transient', $sixth->token))->assertOk();

    expect($this->subscriber->fresh())
        ->soft_bounce_count->toBe(3)
        ->status->toBe(SubscriberStatus::Suppressed)
        ->suppressed_reason->toBe(SuppressionReason::SoftBounces);
});

it('ignores a repeated message and a Delivery after a Bounce', function (): void {
    $repeat = sesNotification('ses-bounce-transient', $this->delivery->token, 'same-message');
    postSns($repeat)->assertOk();
    postSns($repeat)->assertOk();
    expect($this->subscriber->fresh()->soft_bounce_count)->toBe(1);

    $second = nextDelivery($this->subscriber, '2027-01-14');
    postSns(sesNotification('ses-bounce-transient', $second->token))->assertOk();
    postSns(sesNotification('ses-bounce-transient', $second->token))->assertOk();
    expect($this->subscriber->fresh()->soft_bounce_count)->toBe(2);

    postSns(sesNotification('ses-bounce-permanent', $second->token))->assertOk();
    postSns(sesNotification('ses-delivery', $second->token))->assertOk();

    expect($second->fresh())->status->toBe(DeliveryStatus::Bounced)->delivered_at->toBeNull()
        ->and($this->subscriber->fresh())->status->toBe(SubscriberStatus::Suppressed)->suppressed_reason->toBe(SuppressionReason::HardBounce);
});

it('changes nothing for an unknown token or an event without one', function (): void {
    postSns(sesNotification('ses-complaint', str_repeat('z', 32)))->assertOk();
    postSns(snsMessage('notification', ['Message' => '{"eventType":"Complaint","mail":{"tags":{}}}']))->assertOk();
    postSns(snsMessage('notification', ['Message' => 'not json']))->assertOk();

    expect($this->subscriber->fresh()->status)->toBe(SubscriberStatus::Confirmed);
});

it('lets a suppressed address sign up again through the confirmation email', function (): void {
    Notification::fake();
    postSns(sesNotification('ses-bounce-permanent', $this->delivery->token))->assertOk();
    $subscriber = $this->subscriber->fresh();

    app(SubscribeAction::class)->execute('reader@example.com', $subscriber->home_area_id, [], '/');

    expect($subscriber->fresh())->status->toBe(SubscriberStatus::Pending)->suppressed_reason->toBe(SuppressionReason::HardBounce);
    Notification::assertSentOnDemand(ConfirmSubscription::class);

    app(ConfirmSubscriptionAction::class)->execute($subscriber->fresh());

    expect($subscriber->fresh())
        ->status->toBe(SubscriberStatus::Confirmed)
        ->suppressed_at->toBeNull()
        ->suppressed_reason->toBeNull()
        ->soft_bounce_count->toBe(0);
});

it('shows the suppression reason in the subscribers list', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    postSns(sesNotification('ses-complaint', $this->delivery->token))->assertOk();

    $this->get('/admin/subscribers')->assertOk()
        ->assertSee('Suppressed')
        ->assertSee('Reason')
        ->assertSee('Marked as spam');

    Livewire::test(ListSubscribers::class)
        ->filterTable('status', 'suppressed')
        ->assertCanSeeTableRecords([$this->subscriber]);
});

it('keeps up with the reports of a send at the SES rate limit from one address', function (): void {
    $statuses = [];

    foreach (range(1, 900) as $ignored) {
        $statuses[] = test()->call('POST', '/newsletter/ses', [], [], [], ['CONTENT_TYPE' => 'text/plain'], 'not json')->status();
    }

    expect(array_unique($statuses))->toBe([403]);
});

it('adds a soft bounce to the count as it is now, not as it was read', function (): void {
    $subscriber = Subscriber::factory()->confirmed()->create(['soft_bounce_count' => 1]);
    $stale = Subscriber::query()->findOrFail($subscriber->id);
    Subscriber::query()->whereKey($subscriber->id)->update(['soft_bounce_count' => 2]);

    expect(app(SubscriberRepository::class)->addSoftBounce($stale))->toBe(3)
        ->and($subscriber->fresh()->soft_bounce_count)->toBe(3)
        ->and($stale->soft_bounce_count)->toBe(3);
});

it('forgets a report it could not apply, so SNS retrying it is applied', function (): void {
    $message = sesNotification('ses-complaint', $this->delivery->token, 'retry-me');
    NewsletterDelivery::updating(fn (): never => throw new RuntimeException('database went away'));

    $this->withoutExceptionHandling();
    expect(fn () => postSns($message))->toThrow(RuntimeException::class, 'database went away');

    NewsletterDelivery::flushEventListeners();
    postSns($message)->assertOk();

    expect($this->delivery->fresh()->status)->toBe(DeliveryStatus::Complained);
});

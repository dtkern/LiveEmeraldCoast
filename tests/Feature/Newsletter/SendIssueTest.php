<?php

declare(strict_types=1);

use App\Actions\NewsletterIssue\FinishIssueAction;
use App\Actions\NewsletterIssue\PauseIssueAction;
use App\Actions\NewsletterIssue\ResumeIssueAction;
use App\Actions\NewsletterIssue\SendTestAction;
use App\Actions\NewsletterIssue\StopIssueAction;
use App\Enums\DeliveryStatus;
use App\Enums\IssueStatus;
use App\Jobs\SendNewsletterBatchJob;
use App\Mail\NewsletterIssueMail;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use App\Models\Subscriber;
use App\Models\User;
use App\Notifications\NewsletterSendFailed;
use App\Orchestrators\SendIssueOrchestrator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

/**
 * A transport that refuses some addresses, as an SMTP server does for a
 * malformed one: a permanent (5xx) answer to that recipient.
 */
final class RefusingTransport extends AbstractTransport
{
    /**
     * @param  list<string>  $refused
     */
    public function __construct(private readonly array $refused)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'refusing';
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();

        foreach ($original instanceof Email ? $original->getTo() : [] as $address) {
            if (in_array($address->getAddress(), $this->refused, true)) {
                throw new UnexpectedResponseException('Expected response code "250/251/252" but got code "553", with message "553 Refused '.$address->getAddress().'".', 553);
            }
        }
    }
}

/**
 * A mail server that is down for everyone (or only once it reaches one
 * address): no connection, refused credentials or the SES sending quota.
 */
final class DownTransport extends AbstractTransport
{
    public function __construct(private readonly int $code, private readonly ?string $from = null)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'down';
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        $to = $original instanceof Email ? ($original->getTo()[0] ?? null)?->getAddress() : null;

        if ($this->from === null || $to === $this->from || DownTransport::$down) {
            DownTransport::$down = true;

            throw $this->code === 0
                ? new TransportException('Connection could not be established with host "email-smtp.us-east-1.amazonaws.com:587"')
                : new UnexpectedResponseException("Expected response code \"250\" but got code \"{$this->code}\".", $this->code);
        }
    }

    /** Once down, it stays down for the rest of the run. */
    public static bool $down = false;
}

beforeEach(function (): void {
    DownTransport::$down = false;
    Sleep::fake();
    $this->scene = newsletterScene();
    $this->issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07']);
    config(['lec.newsletter.mailer' => 'ses_smtp', 'lec.newsletter.configuration_set' => 'lec-newsletter']);
});

/**
 * Confirmed readers of the Destin edition.
 *
 * @return list<Subscriber>
 */
function readers(int $count): array
{
    return array_values(Subscriber::factory()->confirmed()->count($count)->create(['home_area_id' => test()->scene['destin']->id])->all());
}

/**
 * Runs the batch jobs Queue::fake() holds, from the given one on, and
 * returns how many it ran.
 */
function runBatches(int $from = 0, ?int $limit = null): int
{
    $ran = 0;

    while (($job = Queue::pushed(SendNewsletterBatchJob::class)->values()->get($from + $ran)) !== null && ($limit === null || $ran < $limit)) {
        app()->call([$job, 'handle']);
        $ran++;
    }

    return $ran;
}

it('sends one email to each confirmed subscriber and none to the rest', function (): void {
    Mail::fake();
    $confirmed = readers(3);
    Subscriber::factory()->pending()->create();
    Subscriber::factory()->unsubscribed()->create();

    app(SendIssueOrchestrator::class)->start($this->issue);

    Mail::assertSentCount(3);
    foreach ($confirmed as $reader) {
        Mail::assertSent(NewsletterIssueMail::class, fn (NewsletterIssueMail $mail): bool => $mail->hasTo($reader->email) && $mail->mailer === 'ses_smtp');
    }

    expect(NewsletterDelivery::query()->where('status', DeliveryStatus::Sent)->whereNotNull('sent_at')->count())->toBe(3)
        ->and($this->issue->fresh())
        ->status->toBe(IssueStatus::Sent)
        ->send_started_at->not->toBeNull()
        ->sent_at->not->toBeNull();
    Sleep::assertSleptTimes(2);
});

it('uses the areas a subscriber has when the batch runs', function (): void {
    Mail::fake();
    Queue::fake();
    [$reader] = readers(1);

    app(SendIssueOrchestrator::class)->start($this->issue);
    $reader->extraAreas()->sync([$this->scene['pensacola']->id]);
    runBatches();

    Mail::assertSent(NewsletterIssueMail::class, fn (NewsletterIssueMail $mail): bool => str_contains($mail->render(), 'plus Pensacola'));
    expect(NewsletterDelivery::query()->sole())
        ->home_area_id->toBe($this->scene['destin']->id)
        ->extra_area_ids->toBe([$this->scene['pensacola']->id]);
});

it('skips a reader who unsubscribed after the batch was taken', function (): void {
    Mail::fake();
    Queue::fake();
    [$stays, $leaves] = readers(2);

    app(SendIssueOrchestrator::class)->start($this->issue);
    $leaves->update(['status' => 'unsubscribed', 'unsubscribed_at' => now()]);
    runBatches();

    Mail::assertSentCount(1);
    Mail::assertSent(NewsletterIssueMail::class, fn (NewsletterIssueMail $mail): bool => $mail->hasTo($stays->email));
    expect(NewsletterDelivery::query()->count())->toBe(1);
});

it('never sends a second copy when a batch runs again', function (): void {
    Mail::fake();
    readers(2);

    app(SendIssueOrchestrator::class)->start($this->issue);
    $this->issue->refresh()->update(['status' => IssueStatus::Sending]);
    app()->call([new SendNewsletterBatchJob($this->issue->id, afterSubscriberId: 0), 'handle']);

    Mail::assertSentCount(2);
    expect(NewsletterDelivery::query()->count())->toBe(2)
        ->and($this->issue->fresh()->status)->toBe(IssueStatus::Sent);
});

it('stops the remaining batches once the owner stops the issue', function (): void {
    Mail::fake();
    Queue::fake();
    config(['lec.newsletter.batch_size' => 2]);
    readers(5);

    app(SendIssueOrchestrator::class)->start($this->issue);
    expect(runBatches(0, 1))->toBe(1);
    Mail::assertSentCount(2);

    app(StopIssueAction::class)->execute($this->issue->fresh());
    runBatches(1);

    Mail::assertSentCount(2);
    expect(NewsletterDelivery::query()->count())->toBe(2)
        ->and($this->issue->fresh()->status)->toBe(IssueStatus::Stopped)
        ->and(Queue::pushed(SendNewsletterBatchJob::class))->toHaveCount(2);
});

it('sends a test to the owner without a delivery row, marked [Test]', function (): void {
    Mail::fake();

    app(SendTestAction::class)->execute($this->issue, $this->scene['destin'], [$this->scene['pensacola']], 'owner@example.com');

    Mail::assertSent(NewsletterIssueMail::class, fn (NewsletterIssueMail $mail): bool => $mail->hasTo('owner@example.com')
        && $mail->mailer === 'ses_smtp'
        && str_starts_with($mail->envelope()->subject, '[Test] This weekend in Destin')
        && ! array_key_exists('X-SES-MESSAGE-TAGS', $mail->headers()->text));
    expect(NewsletterDelivery::query()->count())->toBe(0);
});

it('carries the unsubscribe and SES headers', function (): void {
    Mail::fake();
    readers(1);

    app(SendIssueOrchestrator::class)->start($this->issue);
    $delivery = NewsletterDelivery::query()->sole();

    Mail::assertSent(NewsletterIssueMail::class, function (NewsletterIssueMail $mail) use ($delivery): bool {
        $headers = $mail->headers()->text;

        return $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click'
            && str_contains($headers['List-Unsubscribe'], 'd='.$delivery->token)
            && $headers['X-SES-MESSAGE-TAGS'] === 'delivery='.$delivery->token
            && $headers['X-SES-CONFIGURATION-SET'] === 'lec-newsletter';
    });

    config(['lec.newsletter.configuration_set' => null]);
    $this->issue->refresh()->update(['status' => IssueStatus::Sending]);
    readers(1);
    app()->call([new SendNewsletterBatchJob($this->issue->id, afterSubscriberId: $delivery->subscriber_id), 'handle']);

    Mail::assertSent(NewsletterIssueMail::class, fn (NewsletterIssueMail $mail): bool => ! array_key_exists('X-SES-CONFIGURATION-SET', $mail->headers()->text));
});

it('pauses the issue and tells the owner when the mail server is down, and marks no one failed', function (int $code): void {
    Notification::fake();
    $owner = User::factory()->owner()->create();
    Mail::extend('down', fn (): DownTransport => new DownTransport($code));
    config(['mail.mailers.down' => ['transport' => 'down'], 'lec.newsletter.mailer' => 'down']);
    readers(2);

    expect(fn () => app(SendIssueOrchestrator::class)->start($this->issue))->toThrow(TransportException::class);

    expect($this->issue->fresh()->status)->toBe(IssueStatus::Paused)
        ->and(NewsletterDelivery::query()->count())->toBe(0);
    Notification::assertSentTo($owner, NewsletterSendFailed::class, function (NewsletterSendFailed $notification) use ($owner): bool {
        $mail = $notification->toMail($owner);

        return $mail->subject === "Thursday's newsletter stopped sending"
            && str_contains(implode("\n", $mail->introLines), '0 readers got it')
            && str_ends_with((string) $mail->actionUrl, '/admin/newsletter-issues/'.$this->issue->id.'/edit');
    });
})->with([
    'no connection' => [0],
    'refused credentials' => [535],
    'SES sending quota' => [454],
]);

it('goes on with the readers who did not get it once the mail server is back', function (): void {
    Mail::extend('down', fn (): DownTransport => new DownTransport(0, 'second@example.com'));
    config(['mail.mailers.down' => ['transport' => 'down'], 'lec.newsletter.mailer' => 'down']);
    [$first, $second, $third] = readers(3);
    $second->update(['email' => 'second@example.com']);
    $this->issue->refresh()->update(['status' => IssueStatus::Sending]);
    $job = new SendNewsletterBatchJob($this->issue->id, 0);

    expect(fn () => app()->call([$job, 'handle']))->toThrow(TransportException::class);
    expect(NewsletterDelivery::query()->pluck('subscriber_id')->all())->toBe([$first->id]);

    Mail::fake();
    app()->call([$job, 'handle']);

    Mail::assertSent(NewsletterIssueMail::class, 2);
    Mail::assertSent(NewsletterIssueMail::class, fn (NewsletterIssueMail $mail): bool => $mail->hasTo('second@example.com'));
    expect(NewsletterDelivery::query()->where('status', DeliveryStatus::Sent)->whereNotNull('sent_at')->count())->toBe(3);
});

it('marks a failed send and goes on', function (): void {
    Mail::extend('refusing', fn (): RefusingTransport => new RefusingTransport(['bad@example.com']));
    config(['mail.mailers.refusing' => ['transport' => 'refusing'], 'lec.newsletter.mailer' => 'refusing']);
    [$first, $bad, $last] = readers(3);
    $bad->update(['email' => 'bad@example.com']);

    app(SendIssueOrchestrator::class)->start($this->issue);

    expect(NewsletterDelivery::query()->where('subscriber_id', $bad->id)->sole())
        ->status->toBe(DeliveryStatus::Failed)
        ->sent_at->toBeNull()
        ->and(NewsletterDelivery::query()->whereIn('subscriber_id', [$first->id, $last->id])->where('status', DeliveryStatus::Sent)->count())->toBe(2)
        ->and($this->issue->fresh()->status)->toBe(IssueStatus::Sent);
});

it('starts only a ready issue', function (IssueStatus $status): void {
    Queue::fake();
    $this->issue->update(['status' => $status]);

    expect(fn () => app(SendIssueOrchestrator::class)->start($this->issue))->toThrow(DomainException::class);
    Queue::assertNothingPushed();
})->with([IssueStatus::Draft, IssueStatus::Paused, IssueStatus::Sending, IssueStatus::Sent, IssueStatus::Stopped, IssueStatus::Skipped]);

it('pauses, resumes and stops only from the right states', function (): void {
    $pause = app(PauseIssueAction::class);
    $resume = app(ResumeIssueAction::class);
    $stop = app(StopIssueAction::class);

    expect($pause->execute($this->issue)->status)->toBe(IssueStatus::Paused)
        ->and(fn () => $pause->execute($this->issue))->toThrow(DomainException::class)
        ->and(fn () => $stop->execute($this->issue))->toThrow(DomainException::class)
        ->and($resume->execute($this->issue)->status)->toBe(IssueStatus::Built)
        ->and(fn () => $resume->execute($this->issue))->toThrow(DomainException::class);

    $this->issue->refresh()->update(['status' => IssueStatus::Sending]);
    expect(fn () => $pause->execute($this->issue))->toThrow(DomainException::class)
        ->and($stop->execute($this->issue)->status)->toBe(IssueStatus::Stopped)
        ->and(app(FinishIssueAction::class)->execute($this->issue)->status)->toBe(IssueStatus::Stopped)
        ->and($this->issue->fresh()->sent_at)->toBeNull();
});

it('starts the send from the command', function (): void {
    Mail::fake();
    readers(2);

    $this->artisan('lec:newsletter:send', ['--week' => '2027-01-07'])
        ->expectsOutput('Started sending the issue for Thursday, January 7.')
        ->assertSuccessful();

    Mail::assertSentCount(2);
    $this->artisan('lec:newsletter:send', ['--week' => '2027-01-07'])
        ->expectsOutput('The issue for 2027-01-07 is Sent, not Ready: it cannot be sent.')
        ->assertFailed();
    $this->artisan('lec:newsletter:send', ['--week' => '2027-01-14'])
        ->expectsOutput('There is no issue for Thursday, January 14. Build it first.')
        ->assertFailed();
});

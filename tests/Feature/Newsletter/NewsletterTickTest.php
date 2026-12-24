<?php

declare(strict_types=1);

use App\Actions\NewsletterIssue\BuildIssueAction;
use App\Actions\NewsletterIssue\PauseIssueAction;
use App\Actions\Setting\SaveSettingsAction;
use App\Enums\IssueStatus;
use App\Mail\NewsletterIssueMail;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use App\Models\Subscriber;
use App\Models\User;
use App\Notifications\NewsletterPreviewReady;
use App\Notifications\NewsletterSendFailed;
use App\Notifications\NewsletterSkipped;
use App\Orchestrators\NewsletterTick;
use App\Services\Newsletter\NewsletterWeek;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Sleep::fake();
    Mail::fake();
    Notification::fake();
    $this->scene = newsletterScene();
    $this->owner = User::factory()->owner()->create();
    Subscriber::factory()->confirmed()->count(2)->create(['home_area_id' => $this->scene['destin']->id]);
    app(SaveSettingsAction::class)->execute(['newsletter.on' => true]);
});

/**
 * Runs the tick at a Central wall time.
 */
function tickAt(string $central): void
{
    $now = CarbonImmutable::parse($central, 'America/Chicago');
    test()->travelTo($now);
    app(NewsletterTick::class)->run($now->utc());
}

function weeksIssue(): ?NewsletterIssue
{
    return NewsletterIssue::query()->whereDate('sends_on', '2027-01-07')->first();
}

it('builds on Wednesday at noon and mails the owner a preview', function (): void {
    tickAt('2027-01-06 11:59');
    expect(weeksIssue())->toBeNull();

    tickAt('2027-01-06 12:00');

    expect(weeksIssue())->status->toBe(IssueStatus::Built)->sent_without_preview->toBeFalse();
    Notification::assertSentTo($this->owner, NewsletterPreviewReady::class, function (NewsletterPreviewReady $notification): bool {
        $mail = $notification->toMail($this->owner);
        $lines = implode("\n", $mail->introLines);

        return $mail->subject === "Thursday's newsletter is ready: preview it"
            && str_contains($lines, 'Destin: 0 events')
            && str_contains($lines, 'Pensacola: 0 events')
            && str_contains($lines, '/preview/newsletter/')
            && str_contains(implode("\n", $mail->outroLines), 'It sends Thursday at 6:00 am unless you pause it.')
            && str_ends_with((string) $mail->actionUrl, '/admin/newsletter-issues/'.weeksIssue()->id.'/edit');
    });
    Mail::assertNothingSent();
});

it('rebuilds an issue built early on Wednesday and mails the owner its preview', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 10:00', 'America/Chicago'));
    app(BuildIssueAction::class)->execute(NewsletterWeek::forDate(CarbonImmutable::parse('2027-01-07')));
    $earlyBuild = weeksIssue()->built_at;
    issueEvent($this->scene['destinTown'], '2027-01-09 10:00', '2027-01-09 12:00', ['title' => 'Approved after the early build']);

    tickAt('2027-01-06 11:59');
    Notification::assertNothingSent();

    tickAt('2027-01-06 12:00');

    expect(weeksIssue())->status->toBe(IssueStatus::Built)
        ->built_at->greaterThan($earlyBuild)->toBeTrue()
        ->and(weeksIssue()->areas()->where('area_id', $this->scene['destin']->id)->sole()->event_ids)->not->toBeEmpty();
    Notification::assertSentToTimes($this->owner, NewsletterPreviewReady::class, 1);

    tickAt('2027-01-06 12:01');
    Notification::assertSentToTimes($this->owner, NewsletterPreviewReady::class, 1);
});

it('keeps a Wednesday rebuild by the owner and sends no second preview', function (): void {
    tickAt('2027-01-06 12:00');
    $this->travelTo(CarbonImmutable::parse('2027-01-06 14:00', 'America/Chicago'));
    app(BuildIssueAction::class)->execute(NewsletterWeek::forDate(CarbonImmutable::parse('2027-01-07')));

    tickAt('2027-01-06 14:01');

    Notification::assertSentToTimes($this->owner, NewsletterPreviewReady::class, 1);
});

it('rebuilds an issue built early when the Wednesday build was missed, and says it went without a preview', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 10:00', 'America/Chicago'));
    app(BuildIssueAction::class)->execute(NewsletterWeek::forDate(CarbonImmutable::parse('2027-01-07')));
    $earlyBuild = weeksIssue()->built_at;

    tickAt('2027-01-07 06:00');

    expect(weeksIssue())->status->toBe(IssueStatus::Sent)->sent_without_preview->toBeTrue()
        ->and(weeksIssue()->built_at->greaterThan($earlyBuild))->toBeTrue();
    Notification::assertSentTo($this->owner, NewsletterPreviewReady::class, fn (NewsletterPreviewReady $notification): bool => $notification->toMail($this->owner)->subject === "Thursday's newsletter went out without a preview");
});

it('starts sending a ready issue on Thursday at the send time', function (): void {
    tickAt('2027-01-06 12:00');
    tickAt('2027-01-07 05:59');
    Mail::assertNothingSent();

    tickAt('2027-01-07 06:00');

    expect(weeksIssue())->status->toBe(IssueStatus::Sent)->sent_without_preview->toBeFalse();
    Mail::assertSent(NewsletterIssueMail::class, 2);
});

it('builds and sends at once when switched on late, and says it went without a preview', function (): void {
    app(SaveSettingsAction::class)->execute(['newsletter.on' => false]);
    tickAt('2027-01-06 12:00');
    expect(weeksIssue())->toBeNull();

    app(SaveSettingsAction::class)->execute(['newsletter.on' => true]);
    tickAt('2027-01-07 08:00');

    expect(weeksIssue())->status->toBe(IssueStatus::Sent)->sent_without_preview->toBeTrue();
    Mail::assertSent(NewsletterIssueMail::class, 2);
    Notification::assertSentTo($this->owner, NewsletterPreviewReady::class, function (NewsletterPreviewReady $notification): bool {
        $mail = $notification->toMail($this->owner);

        return $mail->subject === "Thursday's newsletter went out without a preview"
            && str_contains(implode("\n", $mail->outroLines), "It wasn't built before Thursday at 6:00 am, so it was built and sent right away.");
    });
});

it('catches up after the scheduler was down until 9:30 on Thursday', function (): void {
    tickAt('2027-01-06 12:00');

    tickAt('2027-01-07 09:30');

    expect(weeksIssue())->status->toBe(IssueStatus::Sent);
    Mail::assertSent(NewsletterIssueMail::class, 2);
});

it('skips a ready issue that did not start by Thursday noon and tells the owner', function (): void {
    tickAt('2027-01-06 12:00');

    tickAt('2027-01-07 12:00');

    expect(weeksIssue())->status->toBe(IssueStatus::Skipped)->skip_reason->toBe('Not sent by Thursday noon');
    Mail::assertNothingSent();
    Notification::assertSentTo($this->owner, NewsletterSkipped::class, function (NewsletterSkipped $notification): bool {
        $mail = $notification->toMail($this->owner);

        return $mail->subject === 'This week\'s newsletter was not sent'
            && str_contains(implode("\n", $mail->introLines), 'Not sent by Thursday noon');
    });
});

it('skips a paused issue at noon without a mail', function (): void {
    tickAt('2027-01-06 12:00');
    app(PauseIssueAction::class)->execute(weeksIssue());

    tickAt('2027-01-07 06:00');
    expect(weeksIssue()->status)->toBe(IssueStatus::Paused);

    tickAt('2027-01-07 12:00');

    expect(weeksIssue())->status->toBe(IssueStatus::Skipped)->skip_reason->toBe('Paused by you');
    Notification::assertNotSentTo($this->owner, NewsletterSkipped::class);
    Mail::assertNothingSent();
});

it('changes nothing on a second tick at the same minute', function (): void {
    tickAt('2027-01-06 12:00');
    tickAt('2027-01-06 12:00');
    Notification::assertSentToTimes($this->owner, NewsletterPreviewReady::class, 1);

    tickAt('2027-01-07 06:00');
    tickAt('2027-01-07 06:00');
    Mail::assertSent(NewsletterIssueMail::class, 2);

    tickAt('2027-01-07 12:00');
    tickAt('2027-01-07 12:00');
    expect(weeksIssue()->status)->toBe(IssueStatus::Sent);
    Notification::assertNotSentTo($this->owner, NewsletterSkipped::class);
});

it('does nothing while the newsletter is off', function (): void {
    app(SaveSettingsAction::class)->execute(['newsletter.on' => false]);

    tickAt('2027-01-06 12:00');
    tickAt('2027-01-07 06:00');
    tickAt('2027-01-07 12:00');

    expect(NewsletterIssue::query()->count())->toBe(0);
    Notification::assertNothingSent();
    Mail::assertNothingSent();
});

it('follows the owner\'s build and send times', function (): void {
    app(SaveSettingsAction::class)->execute(['newsletter.build_time' => '15:30', 'newsletter.send_time' => '07:15']);

    tickAt('2027-01-06 15:29');
    expect(weeksIssue())->toBeNull();
    tickAt('2027-01-06 15:30');
    expect(weeksIssue()->status)->toBe(IssueStatus::Built);

    tickAt('2027-01-07 07:14');
    Mail::assertNothingSent();
    tickAt('2027-01-07 07:15');
    Mail::assertSent(NewsletterIssueMail::class, 2);
});

it('runs every minute from the scheduler, one tick at a time', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'lec:newsletter:run'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();

    $this->travelTo(CarbonImmutable::parse('2027-01-06 12:00', 'America/Chicago'));
    $this->artisan('lec:newsletter:run')->assertSuccessful();
    expect(weeksIssue()->status)->toBe(IssueStatus::Built);
});

it('pauses a send that stopped moving and tells the owner', function (bool $on): void {
    app(SaveSettingsAction::class)->execute(['newsletter.on' => $on]);
    $issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Sending, 'send_started_at' => CarbonImmutable::parse('2027-01-07 06:00', 'America/Chicago')->utc()]);
    NewsletterDelivery::factory()->create(['newsletter_issue_id' => $issue->id, 'sent_at' => CarbonImmutable::parse('2027-01-07 06:01', 'America/Chicago')->utc()]);

    tickAt('2027-01-07 06:31');
    expect($issue->fresh()->status)->toBe(IssueStatus::Sending);

    tickAt('2027-01-07 06:32');

    expect($issue->fresh()->status)->toBe(IssueStatus::Paused);
    Notification::assertSentTo($this->owner, NewsletterSendFailed::class, fn (NewsletterSendFailed $notification): bool => str_contains(implode("\n", $notification->toMail($this->owner)->introLines), 'No copy went out for 30 minutes')
        && str_contains(implode("\n", $notification->toMail($this->owner)->introLines), '1 reader got it'));
})->with(['newsletter on' => [true], 'newsletter switched off mid-send' => [false]]);

it('leaves a send alone while copies keep going out', function (): void {
    $issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Sending, 'send_started_at' => CarbonImmutable::parse('2027-01-07 06:00', 'America/Chicago')->utc()]);
    NewsletterDelivery::factory()->create(['newsletter_issue_id' => $issue->id, 'sent_at' => CarbonImmutable::parse('2027-01-07 08:50', 'America/Chicago')->utc()]);

    tickAt('2027-01-07 09:00');

    expect($issue->fresh()->status)->toBe(IssueStatus::Sending);
    Notification::assertNothingSent();
});

it('builds and logs it when there is no owner to tell', function (): void {
    User::query()->delete();
    Log::spy();

    tickAt('2027-01-06 12:00');

    expect(weeksIssue())->status->toBe(IssueStatus::Built);
    Log::shouldHaveReceived('warning')->with('Newsletter: no owner to tell', ['notification' => NewsletterPreviewReady::class]);
});

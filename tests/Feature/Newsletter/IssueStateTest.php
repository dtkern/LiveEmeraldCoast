<?php

declare(strict_types=1);

use App\Actions\NewsletterIssue\FinishIssueAction;
use App\Actions\NewsletterIssue\HaltSendingAction;
use App\Actions\NewsletterIssue\PauseIssueAction;
use App\Actions\NewsletterIssue\ResumeIssueAction;
use App\Actions\NewsletterIssue\StopIssueAction;
use App\Enums\IssueStatus;
use App\Models\NewsletterIssue;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->scene = newsletterScene();
});

it('refuses to resume a paused issue after its send time, so the week stays skipped', function (): void {
    $issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Paused]);
    $this->travelTo(CarbonImmutable::parse('2027-01-07 06:00', 'America/Chicago'));

    expect(fn () => app(ResumeIssueAction::class)->execute($issue))
        ->toThrow(DomainException::class, "It's past the send time, so this week's issue stays paused and is skipped at noon.");
    expect($issue->fresh()->status)->toBe(IssueStatus::Paused);
});

it('resumes a paused issue up to its send time', function (): void {
    $issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Paused]);
    $this->travelTo(CarbonImmutable::parse('2027-01-07 05:59', 'America/Chicago'));

    expect(app(ResumeIssueAction::class)->execute($issue)->status)->toBe(IssueStatus::Built);
});

it('resumes an issue the mail server stopped part way, even after the send time', function (): void {
    $issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Paused, 'send_started_at' => CarbonImmutable::parse('2027-01-07 06:00', 'America/Chicago')->utc()]);
    $this->travelTo(CarbonImmutable::parse('2027-01-07 09:00', 'America/Chicago'));

    expect(app(ResumeIssueAction::class)->execute($issue)->status)->toBe(IssueStatus::Built);
});

it('refuses to resume an issue the mail server stopped once it is past Thursday noon', function (): void {
    $issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Paused, 'send_started_at' => CarbonImmutable::parse('2027-01-07 06:00', 'America/Chicago')->utc()]);
    $this->travelTo(CarbonImmutable::parse('2027-01-07 12:00', 'America/Chicago'));

    expect(fn () => app(ResumeIssueAction::class)->execute($issue))
        ->toThrow(DomainException::class, "It's past Thursday noon, so the rest of this week's readers don't get it.");
    expect($issue->fresh()->status)->toBe(IssueStatus::Paused);
});

it('does not finish an issue that was stopped in the meantime', function (): void {
    $issue = NewsletterIssue::factory()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Sending]);
    NewsletterIssue::query()->whereKey($issue->id)->update(['status' => IssueStatus::Stopped]);

    app(FinishIssueAction::class)->execute($issue);

    expect($issue->fresh()->status)->toBe(IssueStatus::Stopped)->and($issue->fresh()->sent_at)->toBeNull();
});

it('pauses, resumes or stops only from the status the issue has now, not the one it was read with', function (string $action, IssueStatus $read, IssueStatus $now): void {
    $issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07', 'status' => $read]);
    NewsletterIssue::query()->whereKey($issue->id)->update(['status' => $now]);

    $run = match ($action) {
        'pause' => fn () => app(PauseIssueAction::class)->execute($issue),
        'resume' => fn () => app(ResumeIssueAction::class)->execute($issue),
        'stop' => fn () => app(StopIssueAction::class)->execute($issue),
    };

    expect($run)->toThrow(DomainException::class);
    expect($issue->fresh()->status)->toBe($now);
})->with([
    'pause a send that started' => ['pause', IssueStatus::Built, IssueStatus::Sending],
    'resume an issue that was skipped' => ['resume', IssueStatus::Paused, IssueStatus::Skipped],
    'stop an issue that finished' => ['stop', IssueStatus::Sending, IssueStatus::Sent],
]);

it('leaves an issue that is no longer sending as it is when a send stops', function (): void {
    Notification::fake();
    User::factory()->owner()->create();
    $issue = NewsletterIssue::factory()->create(['sends_on' => '2027-01-07', 'status' => IssueStatus::Stopped]);

    app(HaltSendingAction::class)->execute($issue->id, 'No copy went out for 30 minutes.');
    app(HaltSendingAction::class)->execute(999_999, 'No copy went out for 30 minutes.');

    expect($issue->fresh()->status)->toBe(IssueStatus::Stopped);
    Notification::assertNothingSent();
});

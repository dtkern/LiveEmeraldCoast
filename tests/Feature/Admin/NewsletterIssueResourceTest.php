<?php

declare(strict_types=1);

use App\Actions\NewsletterIssue\BuildIssueAction;
use App\Enums\IssueStatus;
use App\Filament\Admin\Resources\NewsletterIssues\NewsletterIssueResource;
use App\Filament\Admin\Resources\NewsletterIssues\Pages\EditNewsletterIssue;
use App\Filament\Admin\Resources\NewsletterIssues\Pages\ListNewsletterIssues;
use App\Mail\NewsletterIssueMail;
use App\Models\NewsletterDelivery;
use App\Models\NewsletterIssue;
use App\Models\Place;
use App\Models\User;
use App\Services\Newsletter\IssuePreviewUrl;
use App\Services\Newsletter\NewsletterWeek;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->scene = newsletterScene();
    $this->owner = User::factory()->owner()->create(['email' => 'owner@example.com']);
    $this->actingAs($this->owner);
});

/**
 * The coming week's issue, built.
 */
function builtIssue(): NewsletterIssue
{
    return app(BuildIssueAction::class)->execute(NewsletterWeek::forDate(CarbonImmutable::parse('2027-01-07')));
}

/**
 * The path and query of an absolute link, for the test client.
 */
function adminPath(string $url): string
{
    $parts = parse_url($url);

    return ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
}

it('lists issues with their status and numbers', function (): void {
    $past = NewsletterIssue::factory()->create(['sends_on' => '2026-12-31', 'status' => IssueStatus::Sent, 'sent_at' => now()->subWeek()]);
    $later = NewsletterIssue::factory()->create(['sends_on' => '2027-01-14']);
    $next = builtIssue();
    NewsletterDelivery::factory()->for($past, 'issue')->count(3)->create();
    NewsletterDelivery::factory()->for($past, 'issue')->create(['opened_at' => now()]);
    NewsletterDelivery::factory()->for($past, 'issue')->bounced()->create();

    $this->get(NewsletterIssueResource::getUrl('index'))->assertOk()
        ->assertSee('Issues')
        ->assertSee('Thu, Jan 7, 2027')
        ->assertSee('Ready')
        ->assertSee('Sent')
        ->assertSee('~1');

    Livewire::test(ListNewsletterIssues::class)
        ->assertCanSeeTableRecords([$next, $later, $past], inOrder: true)
        ->assertTableColumnStateSet('sent', 5, $past)
        ->assertTableColumnStateSet('opened', '~1', $past)
        ->assertTableColumnStateSet('bounced', 1, $past);
});

it('plans a coming week from the list', function (): void {
    Livewire::test(ListNewsletterIssues::class)
        ->callAction('plan', ['sends_on' => '2027-01-14'])
        ->assertHasNoActionErrors()
        ->assertRedirect(NewsletterIssueResource::getUrl('edit', ['record' => NewsletterIssue::query()->whereDate('sends_on', '2027-01-14')->sole()]));

    expect(NewsletterIssue::query()->whereDate('sends_on', '2027-01-14')->sole()->areas()->count())->toBe(2);

    Livewire::test(ListNewsletterIssues::class)
        ->callAction('plan', ['sends_on' => '2027-01-15'])
        ->assertHasActionErrors(['sends_on']);
    Livewire::test(ListNewsletterIssues::class)
        ->callAction('plan', ['sends_on' => '2026-12-31'])
        ->assertHasActionErrors(['sends_on']);
});

it('saves notes for everyone and per area, cleaned', function (): void {
    $issue = builtIssue();
    $destin = $this->scene['destin'];

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->fillForm([
            'note_html' => '<p>Fireworks at the <strong>harbor</strong>!</p><script>alert(1)</script>',
            "areas.{$destin->id}.note_html" => '<p>Destin only.</p><script>x()</script>',
            'subject_override' => 'Fireworks weekend in {area}',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $issue->refresh();
    expect($issue->note_html)->toBe('<p>Fireworks at the <strong>harbor</strong>!</p>')
        ->and($issue->subject_override)->toBe('Fireworks weekend in {area}')
        ->and($issue->areas()->where('area_id', $destin->id)->sole()->note_html)->toBe('<p>Destin only.</p>');
});

it('pins a place and shows it in the preview without a rebuild', function (): void {
    $issue = builtIssue();
    $destin = $this->scene['destin'];
    $place = Place::factory()->create(['name' => 'Harbor Docks', 'town_id' => $this->scene['destinTown']->id]);
    $outside = Place::factory()->create(['town_id' => $this->scene['pensacolaTown']->id]);
    $builtAt = $issue->built_at;

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->fillForm(["areas.{$destin->id}.pinned_place_id" => $outside->id])
        ->call('save')
        ->assertHasFormErrors(["areas.{$destin->id}.pinned_place_id"]);

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->fillForm(["areas.{$destin->id}.pinned_place_id" => $place->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = $issue->areas()->where('area_id', $destin->id)->sole();
    expect($row->pinned_place_id)->toBe($place->id)
        ->and($row->placeIds()[0])->toBe($place->id)
        ->and($issue->fresh()->built_at?->toDateTimeString())->toBe($builtAt?->toDateTimeString());

    $this->get(adminPath(IssuePreviewUrl::for($issue, $destin, [])))->assertOk()->assertSee('Harbor Docks');
});

it('shows the preview frame for the chosen areas', function (): void {
    $issue = builtIssue();

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->assertSee('Built Wed 12:00 pm')
        ->fillForm(['preview_home' => $this->scene['pensacola']->id, 'preview_extras' => [$this->scene['destin']->id]])
        ->assertSee('/preview/newsletter/'.$issue->id.'?')
        ->assertSee('home='.$this->scene['pensacola']->id)
        ->assertSee(urlencode('extras[0]').'='.$this->scene['destin']->id, false);

    $draft = NewsletterIssue::factory()->create(['sends_on' => '2027-01-14']);
    Livewire::test(EditNewsletterIssue::class, ['record' => $draft->id])
        ->assertSee('Not built yet. It builds Wednesday at 12:00 pm.')
        ->assertActionHasLabel('rebuild', 'Build now');
    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->assertActionHasLabel('rebuild', 'Rebuild');
});

it('pauses, resumes and stops through the header actions in the right states only', function (): void {
    $issue = builtIssue();

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->assertActionVisible('pause')
        ->assertActionHidden('resume')
        ->assertActionHidden('stop')
        ->assertActionVisible('rebuild')
        ->callAction('pause');
    expect($issue->fresh()->status)->toBe(IssueStatus::Paused);

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->assertActionHidden('pause')
        ->assertActionVisible('resume')
        ->callAction('resume');
    expect($issue->fresh()->status)->toBe(IssueStatus::Built);

    $issue->refresh()->update(['status' => IssueStatus::Sending]);
    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->assertActionHidden('pause')
        ->assertActionHidden('rebuild')
        ->assertActionVisible('stop')
        ->callAction('stop');
    expect($issue->fresh()->status)->toBe(IssueStatus::Stopped);

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->assertActionHidden('stop')
        ->assertActionHidden('resume');
});

it('says where an issue stands once it is sending or over', function (array $attributes, string $state): void {
    $issue = builtIssue();
    $issue->update($attributes);

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])->assertSee($state);
})->with([
    'sending' => [['status' => IssueStatus::Sending, 'send_started_at' => '2027-01-07 12:00:00'], 'Sending since Thu 6:00 am'],
    'sent' => [['status' => IssueStatus::Sent, 'send_started_at' => '2027-01-07 12:00:00', 'sent_at' => '2027-01-07 12:14:00'], 'Sent Thu 6:14 am'],
    'stopped' => [['status' => IssueStatus::Stopped, 'send_started_at' => '2027-01-07 12:00:00'], 'Stopped part way. Nobody else gets it this week.'],
    'skipped' => [['status' => IssueStatus::Skipped, 'skip_reason' => 'Not sent by Thursday noon'], 'Skipped: Not sent by Thursday noon'],
    'halted' => [['status' => IssueStatus::Paused, 'send_started_at' => '2027-01-07 12:00:00'], 'Paused part way. Resume to send it to the readers who have not had it.'],
]);

it('says a resumed issue that stopped part way goes on with the rest', function (): void {
    $issue = builtIssue();
    $issue->update(['status' => IssueStatus::Paused, 'send_started_at' => '2027-01-07 12:00:00']);

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->callAction('resume')
        ->assertNotified("Resumed. It goes on within a minute with the readers who haven't had it.");

    expect($issue->fresh()->status)->toBe(IssueStatus::Built);
});

it('tells the owner a paused week can no longer be resumed after its send time', function (): void {
    $issue = builtIssue();
    $issue->update(['status' => IssueStatus::Paused]);
    $this->travelTo(CarbonImmutable::parse('2027-01-07 07:00', 'America/Chicago'));

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->callAction('resume')
        ->assertNotified("It's past the send time, so this week's issue stays paused and is skipped at noon.");

    expect($issue->fresh()->status)->toBe(IssueStatus::Paused);
});

it('rebuilds the picks on demand', function (): void {
    $issue = builtIssue();
    $this->travel(1)->hours();

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])->callAction('rebuild');

    expect($issue->fresh()->built_at?->greaterThan($issue->built_at))->toBeTrue();
});

it('sends the owner a test of the previewed areas', function (): void {
    Mail::fake();
    $issue = builtIssue();

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->fillForm(['preview_home' => $this->scene['pensacola']->id, 'preview_extras' => [$this->scene['destin']->id]])
        ->callAction('test')
        ->assertNotified('Test sent to owner@example.com');

    Mail::assertSent(NewsletterIssueMail::class, fn (NewsletterIssueMail $mail): bool => $mail->hasTo('owner@example.com')
        && $mail->home->is($this->scene['pensacola'])
        && str_starts_with($mail->envelope()->subject, '[Test] ')
        && str_contains($mail->render(), 'plus Destin'));
});

it('locks the form once the issue is sending', function (): void {
    $issue = builtIssue();
    $issue->update(['status' => IssueStatus::Sending, 'note_html' => '<p>Before.</p>']);

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->assertFormFieldIsDisabled('note_html')
        ->assertFormFieldIsDisabled('subject_override')
        ->assertDontSee('Save changes')
        ->call('save')
        ->assertNotified('The issue for 2027-01-07 is Sending and can no longer be changed.');

    expect($issue->fresh()->note_html)->toBe('<p>Before.</p>');
});

it('shows the numbers after sending', function (): void {
    $issue = builtIssue();
    $issue->update(['status' => IssueStatus::Sent, 'sent_at' => now()]);
    NewsletterDelivery::factory()->for($issue, 'issue')->count(2)->create(['opened_at' => now()]);

    Livewire::test(EditNewsletterIssue::class, ['record' => $issue->id])
        ->assertSee('Numbers')
        ->assertSee('Opened (approximate)')
        ->assertSee('Top links');
});

it('refuses a member', function (): void {
    $issue = builtIssue();
    $this->actingAs(User::factory()->create());

    $this->get(NewsletterIssueResource::getUrl('index'))->assertForbidden();
    $this->get(NewsletterIssueResource::getUrl('edit', ['record' => $issue]))->assertForbidden();
});

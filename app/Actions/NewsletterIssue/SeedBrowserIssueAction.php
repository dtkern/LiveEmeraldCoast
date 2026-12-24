<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Console\Commands\BrowserSeedCommand;
use App\Models\NewsletterIssue;
use App\Repositories\NewsletterIssueRepository;
use App\Services\Newsletter\NewsletterWeek;
use Carbon\CarbonImmutable;

/**
 * The browser suite's issue: the coming Thursday's, built, with a note for
 * everyone. One that is already sending or over is left as it is. Only
 * `lec:browser:seed` runs it.
 *
 * @see BrowserSeedCommand
 */
final readonly class SeedBrowserIssueAction
{
    public const string NOTE = '<p>E2E note: the bridge is open again, and the Saturday market is back.</p>';

    public function __construct(
        private NewsletterIssueRepository $issues,
        private BuildIssueAction $build,
        private SaveIssueAction $save,
    ) {}

    public function execute(): NewsletterIssue
    {
        $week = NewsletterWeek::upcoming(CarbonImmutable::now());
        $issue = $this->issues->findBySendsOn($week->sendsOn());

        if ($issue !== null && $issue->status->isClosed()) {
            return $issue;
        }

        return $this->save->execute($this->build->execute($week), ['note_html' => self::NOTE]);
    }
}

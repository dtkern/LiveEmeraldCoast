<?php

declare(strict_types=1);

namespace App\Actions\NewsletterIssue;

use App\Mail\NewsletterIssueMail;
use App\Models\Area;
use App\Models\NewsletterIssue;
use App\Services\Newsletter\DirectLinks;
use App\Services\Newsletter\IssueComposer;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the owner one copy of an issue, as a reader of the given areas would
 * get it, through the newsletter mailer. Its links go straight to the site,
 * nothing is counted, and the subject starts with "[Test] ".
 */
final readonly class SendTestAction
{
    public function __construct(private IssueComposer $composer) {}

    /**
     * @param  list<Area>  $extras
     */
    public function execute(NewsletterIssue $issue, Area $home, array $extras, string $to): void
    {
        $content = $this->composer->compose($issue, $home, $extras);

        Mail::mailer((string) config('lec.newsletter.mailer'))
            ->to($to)
            ->send(new NewsletterIssueMail($issue, $home, $content, new DirectLinks, subjectPrefix: '[Test] '));
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Data\Newsletter\IssueContent;
use App\Data\Newsletter\OutlookDay;
use App\Models\Area;
use App\Models\NewsletterIssue;

/**
 * An email's subject: the owner's for the issue (`{area}` becomes the
 * reader's home area), else "This weekend in {area}: {n} events", with
 * Saturday's weather when it stands out.
 */
final readonly class IssueSubject
{
    public function for(NewsletterIssue $issue, Area $home, IssueContent $content): string
    {
        if (filled($issue->subject_override)) {
            return str_replace('{area}', $home->name, trim((string) $issue->subject_override));
        }

        if ($content->totalEvents === 0) {
            return "This weekend in {$home->name}: places to try and the beach outlook";
        }

        $events = $content->totalEvents === 1 ? '1 event' : "{$content->totalEvents} events";

        return "This weekend in {$home->name}: {$events}".self::saturday($content->outlook);
    }

    /**
     * @param  list<OutlookDay>  $outlook
     */
    private static function saturday(array $outlook): string
    {
        foreach ($outlook as $day) {
            if ($day->label !== 'Saturday' || $day->shortForecast === null) {
                continue;
            }

            if (str_contains($day->shortForecast, 'Thunderstorm')) {
                return ', storms Saturday';
            }

            if (in_array($day->shortForecast, ['Sunny', 'Mostly Sunny'], true)) {
                return ', sunny Saturday';
            }
        }

        return '';
    }
}

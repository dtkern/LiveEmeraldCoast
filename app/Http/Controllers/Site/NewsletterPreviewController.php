<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Mail\NewsletterIssueMail;
use App\Models\NewsletterIssue;
use App\Repositories\AreaRepository;
use App\Services\Newsletter\DirectLinks;
use App\Services\Newsletter\IssueComposer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The signed preview of an issue (the owner's mail and the dashboard's
 * frame): the email as a page, with plain links and nothing counted.
 */
final readonly class NewsletterPreviewController
{
    public function __invoke(Request $request, NewsletterIssue $issue, AreaRepository $areas, IssueComposer $composer): Response
    {
        $home = $areas->find(is_numeric($request->query('home')) ? (int) $request->query('home') : 0);

        abort_if($home === null, 404);

        $extraIds = $request->query('extras', []);
        $extras = $areas->findMany(array_values(array_map(intval(...), array_filter(is_array($extraIds) ? $extraIds : [], is_numeric(...)))));
        $content = $composer->compose($issue, $home, $extras);

        return response((new NewsletterIssueMail($issue, $home, $content, new DirectLinks))->render())
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}

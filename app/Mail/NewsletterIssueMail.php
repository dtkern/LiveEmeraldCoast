<?php

declare(strict_types=1);

namespace App\Mail;

use App\Contracts\NewsletterLinks;
use App\Data\Newsletter\IssueContent;
use App\Models\Area;
use App\Models\NewsletterIssue;
use App\Services\Newsletter\IssueSubject;
use App\Services\Settings\Settings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * One subscriber's issue (or the owner's preview or test): layout B, an
 * HTML and a plain-text part, and the one-click unsubscribe headers.
 */
final class NewsletterIssueMail extends Mailable
{
    /**
     * @param  array<string, string>  $extraHeaders  added by the sender (SES configuration set and tags)
     */
    public function __construct(
        public readonly NewsletterIssue $issue,
        public readonly Area $home,
        public readonly IssueContent $content,
        public readonly NewsletterLinks $links,
        public readonly string $subjectPrefix = '',
        public readonly array $extraHeaders = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('lec.newsletter.from_address'), (string) app(Settings::class)->get('site.name')),
            subject: $this->subjectPrefix.app(IssueSubject::class)->for($this->issue, $this->home, $this->content),
        );
    }

    public function content(): Content
    {
        $settings = app(Settings::class);

        return new Content(
            html: 'mail.newsletter.issue',
            text: 'mail.newsletter.issue-text',
            with: [
                'c' => $this->content,
                'links' => $this->links,
                'siteName' => (string) $settings->get('site.name'),
                'postalAddress' => (string) ($settings->get('newsletter.postal_address') ?? ''),
            ],
        );
    }

    public function headers(): Headers
    {
        $unsubscribe = $this->links->unsubscribe();
        $text = $unsubscribe === '#' ? [] : [
            'List-Unsubscribe' => "<{$unsubscribe}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ];

        return new Headers(text: [...$text, ...$this->extraHeaders]);
    }
}

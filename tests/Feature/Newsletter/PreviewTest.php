<?php

declare(strict_types=1);

use App\Models\Area;
use App\Models\Event;
use App\Models\NewsletterIssue;
use App\Services\Newsletter\IssuePreviewUrl;

beforeEach(function (): void {
    $this->scene = newsletterScene();
    $this->issue = NewsletterIssue::factory()->built()->create(['sends_on' => '2027-01-07']);
});

/**
 * The path and query of an absolute link, for the test client.
 */
function previewPath(string $url): string
{
    $parts = parse_url($url);

    return ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
}

it('renders the home area plus a chosen extra from a signed link', function (): void {
    issueEvent($this->scene['pensacolaTown'], '2027-01-09 10:00', '2027-01-09 12:00', ['title' => 'Seville Quarter jazz']);
    $this->issue->areas()->create(['area_id' => $this->scene['pensacola']->id, 'event_ids' => [Event::query()->sole()->id], 'place_ids' => []]);

    $url = IssuePreviewUrl::for($this->issue, $this->scene['destin'], [$this->scene['pensacola']->id]);

    expect($url)->toContain('/preview/newsletter/'.$this->issue->id);
    $this->get(previewPath($url))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Destin edition')
        ->assertSee('plus Pensacola')
        ->assertSee('Seville Quarter jazz');
});

it('refuses a tampered or expired preview link', function (): void {
    $url = previewPath(IssuePreviewUrl::for($this->issue, $this->scene['destin'], []));

    $this->get($url.'x')->assertForbidden();
    $this->get(str_replace('home='.$this->scene['destin']->id, 'home='.$this->scene['pensacola']->id, $url))->assertForbidden();

    $this->travel(IssuePreviewUrl::DAYS * 24 * 60 + 1)->minutes();
    $this->get($url)->assertForbidden();
});

it('shows no tracking pixel and no counted links', function (): void {
    $this->get(previewPath(IssuePreviewUrl::for($this->issue, $this->scene['destin'], [])))
        ->assertOk()
        ->assertDontSee('/newsletter/o/', false)
        ->assertDontSee('/newsletter/c/', false);
});

it('answers 404 for an area that is gone', function (): void {
    $url = IssuePreviewUrl::for($this->issue, $this->scene['destin'], []);
    $this->scene['destin']->towns()->detach();
    Area::query()->whereKey($this->scene['destin']->id)->delete();

    $this->get(previewPath($url))->assertNotFound();
});

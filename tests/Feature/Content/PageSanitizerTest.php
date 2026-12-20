<?php

declare(strict_types=1);

use App\Services\Content\PageSanitizer;

it('strips scripts, handlers, iframes and styles from rich text', function (): void {
    $clean = app(PageSanitizer::class)->sanitize([['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p style="color:red" onclick="x()">Hi<script>alert(1)</script><iframe src="https://x.test"></iframe> <a href="https://other.example">x</a></p>']]]);

    expect($clean[0]['data']['html'])->not->toContain('<script')->not->toContain('onclick')->not->toContain('<iframe')
        ->not->toContain('style=')->toContain('rel="noopener"');
});

it('cleans Word markup and image handlers', function (): void {
    $html = app(PageSanitizer::class)->sanitizeHtml('<p class="MsoNormal"><span style="mso-bidi-font-size:11pt">Sand</span></p><img src="https://x.example/a.jpg" onerror="steal()"><a href="javascript:alert(1)">bad</a>');

    expect($html)->toContain('Sand')->not->toContain('mso-')->not->toContain('class=')
        ->not->toContain('onerror')->not->toContain('javascript:');
});

it('leaves links on the site alone and marks sponsored links', function (): void {
    $sanitizer = app(PageSanitizer::class);

    expect($sanitizer->sanitizeHtml('<p><a href="/towns/destin">Destin</a> <a href="'.config('app.url').'/blog">Blog</a></p>'))->not->toContain('rel=')
        ->and($sanitizer->sanitizeHtml('<p><a href="https://charter.example">Book</a></p>', sponsored: true))->toContain('rel="noopener nofollow sponsored"');
});

it('keeps only known types and fields, valid anchors and variants', function (): void {
    $clean = app(PageSanitizer::class)->sanitize([
        ['type' => 'nope', 'data' => []],
        ['type' => 'rich_text', 'variant' => 'wide', 'data' => ['html' => '<p>Hi</p>', 'anchor' => 'Bad Anchor!', 'extra' => 'x']],
        ['type' => 'rich_text', 'variant' => 'narrow', 'data' => ['html' => '<p>Hi</p>', 'anchor' => 'parking']],
        ['type' => 'faq', 'variant' => 'accordion', 'data' => ['heading' => 'FAQ', 'items' => [['question' => 'Dogs?', 'answer_html' => '<p>Yes<script>x</script></p>', 'x' => 1], 'junk']]],
        ['type' => 'towns_in_area', 'variant' => 'chips', 'data' => ['area_id' => '3', 'other' => 1]],
        'junk',
    ]);

    expect($clean)->toHaveCount(4)
        ->and($clean[0])->toBe(['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p>Hi</p>', 'anchor' => null]])
        ->and($clean[1]['data']['anchor'])->toBe('parking')
        ->and($clean[2]['data']['items'])->toBe([['question' => 'Dogs?', 'answer_html' => '<p>Yes</p>']])
        ->and($clean[3]['data'])->toBe(['area_id' => '3']);
});

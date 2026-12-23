<?php

declare(strict_types=1);

use App\Support\PlainText;

it('turns feed HTML into plain text', fn () => expect(PlainText::fromHtml('<p>Farmers &#038; Craft Market</p><p>Bring <b>cash</b><br>and a bag</p><script>x</script>'))
    ->toBe("Farmers & Craft Market\nBring cash\nand a bag"));

it('keeps at most one blank line and collapses spaces within a line', fn () => expect(PlainText::fromHtml("<h2>Title</h2>\n\n\n\n<div>  lots   of\tspace </div><ul><li>One</li><li>Two</li></ul>"))
    ->toBe("Title\n\nlots of space\nOne\nTwo"));

it('gives null for nothing', function (): void {
    expect(PlainText::fromHtml(null))->toBeNull()
        ->and(PlainText::fromHtml('   <p> </p> '))->toBeNull()
        ->and(PlainText::line(null, 10))->toBeNull();
});

it('cuts long text at a word and marks the cut', function (): void {
    expect(PlainText::fromHtml('The quick brown fox jumps over the lazy dog', 20))->toBe('The quick brown fox…')
        ->and(PlainText::line("Sunset <em>Concert</em>\n on the &amp; Beach", 200))->toBe('Sunset Concert on the & Beach')
        ->and(mb_strlen((string) PlainText::fromHtml(str_repeat('word ', 100), 50)))->toBeLessThanOrEqual(50);
});

it('drops style blocks and HTML comments with their content', fn () => expect(PlainText::fromHtml('<style>p{color:red}</style><!-- note --><p>Shown</p>'))
    ->toBe('Shown'));

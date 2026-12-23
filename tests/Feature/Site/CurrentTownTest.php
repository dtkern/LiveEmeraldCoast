<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;
use App\Models\Town;
use App\Services\Location\CurrentTown;
use Database\Seeders\AreaSeeder;
use Illuminate\Http\Request;

it('falls back to the default town for an unknown, hidden or missing cookie', function (?string $cookie): void {
    $this->seed(AreaSeeder::class);
    Town::where('slug', 'navarre')->update(['is_visible' => false]);
    $request = Request::create('/', cookies: $cookie === null ? [] : ['lec_town' => $cookie]);
    app()->instance('request', $request);

    expect(app(CurrentTown::class)->town()->slug)->toBe('destin');
})->with(['made-up', 'navarre', null]);

it('uses the town named by the cookie', function (): void {
    $this->seed(AreaSeeder::class);
    app()->instance('request', Request::create('/', cookies: ['lec_town' => 'seaside']));

    expect(app(CurrentTown::class)->town()->name)->toBe('Seaside');
});

it('follows the default town setting, then the first visible town', function (): void {
    $this->seed(AreaSeeder::class);
    app(SaveSettingsAction::class)->execute(['site.default_town_slug' => 'pensacola']);
    app()->instance('request', Request::create('/'));

    expect(app(CurrentTown::class)->town()->slug)->toBe('pensacola');

    app()->forgetScopedInstances();
    Town::where('slug', 'pensacola')->update(['is_visible' => false]);

    expect(app(CurrentTown::class)->town()->slug)->toBe('alys-beach');
});

it('has no town when no town is visible', function (): void {
    expect(app(CurrentTown::class)->town())->toBeNull();
});

it('remembers a chosen town and returns to the same-host page', function (): void {
    $this->seed(AreaSeeder::class);

    $this->from('http://localhost/blog')->post('/town', ['town' => 'pensacola'])
        ->assertRedirect('http://localhost/blog')->assertCookie('lec_town', 'pensacola');
});

it('ignores an off-site referer', function (): void {
    $this->seed(AreaSeeder::class);

    $this->from('https://evil.example/')->post('/town', ['town' => 'pensacola'])
        ->assertRedirect('/')->assertCookie('lec_town', 'pensacola');
});

it('does not remember an unknown or hidden town', function (string $town): void {
    $this->seed(AreaSeeder::class);
    Town::where('slug', 'navarre')->update(['is_visible' => false]);

    $this->from('http://localhost/blog')->post('/town', ['town' => $town])
        ->assertRedirect('http://localhost/blog')->assertCookieMissing('lec_town');
})->with(['made-up', 'navarre', '']);

it('changes town only when the visitor asks, not on every keystroke', function (): void {
    $this->seed(AreaSeeder::class);

    $html = (string) $this->get('/towns/destin')->getContent();
    preg_match('#<select id="town-picker".*?</select>#s', $html, $picker);

    expect($html)->toContain('Show this town')->not->toContain('x-on:change="$el.form.submit()"')
        ->and($picker)->not->toBeEmpty()
        ->and(substr_count($picker[0] ?? '', ' selected'))->toBeLessThanOrEqual(1);
});

<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;
use App\Filament\Admin\Pages\SiteSettings;
use App\Models\User;
use App\Services\Settings\Settings;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('starts with every program empty and off', function (): void {
    $settings = app(Settings::class);

    foreach (['booking', 'expedia', 'getyourguide'] as $program) {
        expect($settings->get("affiliates.{$program}.pattern"))->toBeNull()
            ->and($settings->get("affiliates.{$program}.on"))->toBeFalse();
    }
});

it('shows the affiliate programs with how to fill each pattern', function (): void {
    $this->get('/admin/site-settings')->assertOk()
        ->assertSee('Affiliate programs')
        ->assertSee("Paste a link from Booking.com's link tool and put {query} where the search text goes. {lat} and {lng} are also filled in.")
        ->assertSee('GetYourGuide');
});

it('saves a pattern and switches the program on', function (): void {
    Livewire::test(SiteSettings::class)
        ->fillForm([
            'affiliates.booking.pattern' => 'https://www.dpbolvw.net/click-123-456?url=https%3A%2F%2Fwww.booking.com%2Fsearchresults.html%3Fss%3D{query}',
            'affiliates.booking.on' => true,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->get('affiliates.booking.on'))->toBeTrue()
        ->and(app(Settings::class)->get('affiliates.booking.pattern'))->toStartWith('https://www.dpbolvw.net/');
});

it('refuses a pattern outside the allow-list or without https', function (string $key, string $pattern, string $message): void {
    Livewire::test(SiteSettings::class)
        ->fillForm([$key => $pattern])
        ->call('save')
        ->assertHasFormErrors([$key]);

    expect(app(Settings::class)->get($key))->toBeNull();

    try {
        app(SaveSettingsAction::class)->execute([$key => $pattern]);
        $this->fail('The pattern was saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors()[$key])->toBe([$message]);
    }
})->with([
    'plain http' => ['affiliates.booking.pattern', 'http://www.booking.com/searchresults.html?ss={query}', 'The link must start with https://.'],
    'not a link' => ['affiliates.expedia.pattern', 'expedia.com/Hotel-Search?destination={query}', 'The link must start with https://.'],
    'another site' => ['affiliates.booking.pattern', 'https://www.example.com/?ss={query}', "Use a link from Booking.com's own link tool (allowed: booking.com, www.booking.com, www.anrdoezrs.net, www.dpbolvw.net, www.jdoqocy.com, www.kqzyfj.com, www.tkqlhce.com)."],
    'a look-alike host' => ['affiliates.getyourguide.pattern', 'https://www.getyourguide.com.evil.example/?q={query}', "Use a link from GetYourGuide's own link tool (allowed: getyourguide.com, www.getyourguide.com)."],
    'credentials in front of the host' => ['affiliates.expedia.pattern', 'https://www.expedia.com@evil.example/?q={query}', "Use a link from Expedia's own link tool (allowed: expedia.com, www.expedia.com, prf.hn)."],
]);

it('refuses to switch a program on without a pattern', function (): void {
    Livewire::test(SiteSettings::class)
        ->fillForm(['affiliates.expedia.on' => true])
        ->call('save')
        ->assertHasFormErrors(['affiliates.expedia.on']);

    expect(app(Settings::class)->get('affiliates.expedia.on'))->toBeFalse();
});

it('lets a program be switched on when its pattern was saved before', function (): void {
    app(SaveSettingsAction::class)->execute(['affiliates.expedia.pattern' => 'https://prf.hn/click/camref:abc/destination:https%3A%2F%2Fwww.expedia.com%2FHotel-Search%3Fdestination%3D{query}']);
    app(SaveSettingsAction::class)->execute(['affiliates.expedia.on' => true]);

    expect(app(Settings::class)->get('affiliates.expedia.on'))->toBeTrue();
});

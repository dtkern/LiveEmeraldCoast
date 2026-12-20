<?php

declare(strict_types=1);

use App\Actions\Setting\SaveSettingsAction;
use App\Services\Settings\Settings;
use Illuminate\Validation\ValidationException;

it('returns the config default for a key nobody saved', function (): void {
    expect(app(Settings::class)->get('site.name'))->toBe('LiveEmeraldCoast')
        ->and(app(Settings::class)->get('site.default_town_slug'))->toBe('destin')
        ->and(app(Settings::class)->get('seo.noindex_all'))->toBeFalse()
        ->and(app(Settings::class)->get('social.instagram'))->toBeNull();
});

it('lets a saved value win over the default', function (): void {
    app(SaveSettingsAction::class)->execute(['site.name' => 'Live Emerald Coast', 'seo.noindex_all' => true]);

    expect(app(Settings::class)->get('site.name'))->toBe('Live Emerald Coast')
        ->and(app(Settings::class)->get('seo.noindex_all'))->toBeTrue()
        ->and(app(Settings::class)->all())->toHaveKey('social.facebook');
});

it('throws on an unknown key', function (): void {
    app(SaveSettingsAction::class)->execute(['site.nope' => 'x']);
})->throws(InvalidArgumentException::class);

it('throws on an unknown key when reading', function (): void {
    app(Settings::class)->get('site.nope');
})->throws(InvalidArgumentException::class);

it('refuses a social profile that is not a URL', function (): void {
    app(SaveSettingsAction::class)->execute(['social.instagram' => 'not a url']);
})->throws(ValidationException::class);

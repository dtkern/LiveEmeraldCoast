<?php

declare(strict_types=1);

use App\Filament\Admin\Pages\SiteSettings;
use App\Models\User;
use App\Services\Settings\Settings;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('shows the settings page to the owner', function (): void {
    $this->get('/admin/site-settings')->assertOk()->assertSee('Social profiles');
});

it('saves the social profile URLs', function (): void {
    Livewire::test(SiteSettings::class)
        ->fillForm([
            'social.instagram' => 'https://www.instagram.com/liveemeraldcoast',
            'social.x' => 'https://x.com/LiveEmeraldCoast',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->get('social.instagram'))->toBe('https://www.instagram.com/liveemeraldcoast')
        ->and(app(Settings::class)->get('social.x'))->toBe('https://x.com/LiveEmeraldCoast');
});

it('rejects a social profile that is not a URL', function (): void {
    Livewire::test(SiteSettings::class)
        ->fillForm(['social.instagram' => 'not a url'])
        ->call('save')
        ->assertHasFormErrors(['social.instagram']);

    expect(app(Settings::class)->get('social.instagram'))->toBeNull();
});

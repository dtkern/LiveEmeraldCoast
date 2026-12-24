<?php

declare(strict_types=1);

use App\Enums\AdSlot;
use App\Filament\Admin\Pages\SiteSettings;
use App\Filament\Admin\Resources\Areas\Pages\EditArea;
use App\Models\Area;
use App\Models\Beach;
use App\Models\Town;
use App\Models\User;
use App\Services\Settings\Settings;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('offers both newsletter slots to own ads', function (): void {
    expect(AdSlot::options())
        ->toHaveKey('newsletter_home', 'Newsletter home-area sponsor')
        ->toHaveKey('newsletter_extra', 'Newsletter extra-area sponsor');
});

it('saves the newsletter settings', function (): void {
    Livewire::test(SiteSettings::class)
        ->fillForm([
            'newsletter.on' => true,
            'newsletter.build_time' => '13:00',
            'newsletter.send_time' => '07:30',
            'newsletter.postal_address' => 'PO Box 123, Destin, FL 32541',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(Settings::class);
    $settings->refresh();

    expect($settings->get('newsletter.on'))->toBeTrue()
        ->and($settings->get('newsletter.build_time'))->toBe('13:00')
        ->and($settings->get('newsletter.send_time'))->toBe('07:30')
        ->and($settings->get('newsletter.postal_address'))->toBe('PO Box 123, Destin, FL 32541');
});

it('starts with the newsletter off and the default times', function (): void {
    $settings = app(Settings::class);

    expect($settings->get('newsletter.on'))->toBeFalse()
        ->and($settings->get('newsletter.build_time'))->toBe('12:00')
        ->and($settings->get('newsletter.send_time'))->toBe('06:00')
        ->and($settings->get('newsletter.postal_address'))->toBeNull();
});

it('refuses a time that is not HH:MM', function (): void {
    Livewire::test(SiteSettings::class)
        ->fillForm(['newsletter.send_time' => '7:5'])
        ->call('save')
        ->assertHasFormErrors(['newsletter.send_time']);

    expect(app(Settings::class)->get('newsletter.send_time'))->toBe('06:00');
});

it('stores an outlook beach on an area', function (): void {
    $town = Town::factory()->create();
    $area = Area::factory()->create();
    $area->towns()->attach($town);
    $beach = Beach::factory()->create(['town_id' => $town->id]);

    Livewire::test(EditArea::class, ['record' => $area->getRouteKey()])
        ->fillForm(['newsletter_beach_id' => $beach->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($area->refresh()->newsletter_beach_id)->toBe($beach->id)
        ->and($area->newsletterBeach->is($beach))->toBeTrue();
});

it('refuses an outlook beach outside the area\'s towns', function (): void {
    $area = Area::factory()->create();
    $area->towns()->attach(Town::factory()->create());
    $elsewhere = Beach::factory()->create();

    Livewire::test(EditArea::class, ['record' => $area->getRouteKey()])
        ->fillForm(['newsletter_beach_id' => $elsewhere->id])
        ->call('save')
        ->assertHasFormErrors(['newsletter_beach_id']);
});

it('sends the newsletter through its own mailer, the log until SES is set up', function (): void {
    expect(config('lec.newsletter.mailer'))->toBe('log')
        ->and(config('mail.mailers.ses_smtp.transport'))->toBe('smtp')
        ->and(config('lec.newsletter.batch_size'))->toBe(50);
});

<?php

declare(strict_types=1);

use App\Filament\Account\Pages\Auth\EditProfile;
use App\Filament\Account\Pages\Auth\Register;
use App\Models\User;
use Database\Seeders\AreaSeeder;
use Database\Seeders\HomePageSeeder;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('account'));
});

it('signs a member up and asks them to verify the address', function (): void {
    Notification::fake();
    Livewire::test(Register::class)
        ->fillForm(['name' => 'Sandy Toes', 'email' => 'sandy@example.test', 'password' => 'a-long-password-1', 'passwordConfirmation' => 'a-long-password-1'])
        ->call('register')->assertHasNoFormErrors();
    $member = User::where('email', 'sandy@example.test')->first();
    expect($member)->name->toBe('Sandy Toes')->is_owner->toBeFalse()->is_trusted->toBeFalse();
    Notification::assertSentTo($member, VerifyEmail::class);
});

it('refuses a display name longer than 60 characters', function (): void {
    Livewire::test(Register::class)
        ->fillForm(['name' => str_repeat('a', 61), 'email' => 'long@example.test', 'password' => 'a-long-password-1', 'passwordConfirmation' => 'a-long-password-1'])
        ->call('register')->assertHasFormErrors(['name' => 'max']);
    expect(User::where('email', 'long@example.test')->exists())->toBeFalse();
});

it('shows the display name label and helper on the sign-up form', function (): void {
    $this->get('/account/register')->assertOk()
        ->assertSee('Display name')
        ->assertSee('Shown with the events and photos you share.');
});

it('keeps an unverified member at the verification prompt', function (): void {
    $this->actingAs(User::factory()->unverified()->create())
        ->get('/account')->assertRedirect('/account/email-verification/prompt');
});

it('lets a member into the account area and never into the dashboard', function (): void {
    $member = User::factory()->create();
    $this->actingAs($member)->get('/account')->assertOk()
        ->assertSee('Your account')
        ->assertSee("Thanks for helping keep the coast's guide current.", false)
        ->assertSee('Back to the site');
    $this->actingAs($member)->get('/admin')->assertForbidden();
});

it('lets the owner into the account area too', function (): void {
    $this->actingAs(User::factory()->owner()->create())->get('/account')->assertOk();
});

it('lets a member change their display name', function (): void {
    $member = User::factory()->create(['name' => 'Old Name']);
    $this->actingAs($member);
    Livewire::test(EditProfile::class)
        ->fillForm(['name' => 'Beach Comber'])
        ->call('save')->assertHasNoFormErrors();
    expect($member->fresh()->name)->toBe('Beach Comber');
});

it('links to member sign in from the site footer', function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);
    $this->get('/')->assertOk()
        ->assertSee('Member sign in')
        ->assertSee(route('filament.account.auth.login'), false);
});

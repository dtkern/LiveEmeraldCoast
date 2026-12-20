<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates the owner from the command', function (): void {
    $this->artisan('lec:owner', ['email' => 'owner@example.com', '--name' => 'Owner'])
        ->expectsQuestion('Password', 'a-long-password-1')
        ->assertSuccessful();

    $owner = User::where('email', 'owner@example.com')->first();
    expect($owner->is_owner)->toBeTrue()
        ->and($owner->name)->toBe('Owner')
        ->and(Hash::check('a-long-password-1', $owner->password))->toBeTrue();
});

it('promotes an existing user instead of duplicating', function (): void {
    User::factory()->create(['email' => 'owner@example.com', 'name' => 'Existing']);

    $this->artisan('lec:owner', ['email' => 'owner@example.com'])
        ->expectsQuestion('Password', 'a-long-password-1')
        ->assertSuccessful();
    $this->artisan('lec:owner', ['email' => 'owner@example.com'])
        ->expectsQuestion('Password', 'a-long-password-2')
        ->assertSuccessful();

    expect(User::where('email', 'owner@example.com')->count())->toBe(1)
        ->and(User::where('email', 'owner@example.com')->first()->is_owner)->toBeTrue()
        ->and(User::where('email', 'owner@example.com')->first()->name)->toBe('Existing');
});

it('refuses a short password and a bad email', function (): void {
    $this->artisan('lec:owner', ['email' => 'owner@example.com'])
        ->expectsQuestion('Password', 'short')
        ->assertFailed();
    $this->artisan('lec:owner', ['email' => 'not-an-email'])
        ->assertFailed();

    expect(User::count())->toBe(0);
});

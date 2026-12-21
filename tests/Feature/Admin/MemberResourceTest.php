<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\Members\Pages\ListMembers;
use App\Models\User;
use Livewire\Livewire;

it('lists members for the owner and marks one trusted', function (): void {
    $member = User::factory()->create(['name' => 'Sandy Toes']);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListMembers::class)->assertCanSeeTableRecords([$member])
        ->callTableAction('trust', $member)->assertNotified('Sandy Toes is now trusted: their submissions go live without review.');
    expect($member->fresh()->is_trusted)->toBeTrue();
});

it('does not list the owner among the members', function (): void {
    $owner = User::factory()->owner()->create();
    $this->actingAs($owner);
    Livewire::test(ListMembers::class)->assertCanNotSeeTableRecords([$owner]);
});

it('removes trust from a trusted member', function (): void {
    $member = User::factory()->trusted()->create(['name' => 'Sandy Toes']);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListMembers::class)
        ->assertTableActionHidden('trust', $member)
        ->callTableAction('untrust', $member)->assertNotified('Sandy Toes\'s submissions go to review again.');
    expect($member->fresh()->is_trusted)->toBeFalse();
});

it('opens the members list at its dashboard address', function (): void {
    $this->actingAs(User::factory()->owner()->create())->get('/admin/members')->assertOk()->assertSee('Members');
});

<?php

declare(strict_types=1);

use App\Enums\ActivityCategory;
use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\Activities\Pages\EditActivity;
use App\Filament\Admin\Resources\Activities\Pages\ListActivities;
use App\Models\Activity;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('lets the owner retitle, recategorize and hide an activity, locked against the import', function (): void {
    $activity = Activity::factory()->create();
    Livewire::test(EditActivity::class, ['record' => $activity->id])
        ->fillForm(['title' => 'Dolphins at Sunset', 'category' => ActivityCategory::Cruises->value, 'is_visible' => false])
        ->call('save')->assertHasNoFormErrors();
    expect($activity->fresh())->title->toBe('Dolphins at Sunset')->category->toBe(ActivityCategory::Cruises)
        ->is_visible->toBeFalse()->locked_fields->toBe(['title', 'category', 'is_visible']);
    Livewire::test(EditActivity::class, ['record' => $activity->id])->callAction('unlock');
    expect($activity->fresh()->locked_fields)->toBeNull();
});

it('lists activities with what needs attention', function (): void {
    $missing = Activity::factory()->create(['missing_since' => now()]);
    $ok = Activity::factory()->create(['price_from' => 39]);
    Livewire::test(ListActivities::class)->assertCanSeeTableRecords([$missing, $ok])
        ->assertSee('Missing from Viator')->assertSee('$39');
    expect(ActivityResource::getNavigationGroup())->toBe('Guide')
        ->and(ActivityResource::canCreate())->toBeFalse();
});

it('is the owner\'s only', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get(ActivityResource::getUrl())->assertForbidden();
});

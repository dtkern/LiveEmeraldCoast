<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\Events\EventResource;
use App\Models\User;

it('keeps the dashboard without global search', function (): void {
    expect(EventResource::canGloballySearch())->toBeFalse();
    $this->actingAs(User::factory()->owner()->create());
    $this->get('/admin/events')->assertOk()->assertDontSee('Global search');
});

it('darkens table placeholders in both panels to pass contrast', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $this->get('/admin/data-feeds')->assertOk()->assertSee('.fi-ta-placeholder', false);
    $this->get('/account/events')->assertOk()->assertSee('.fi-ta-placeholder', false);
});

it('shows the table filter trigger as a labelled button so its count badge is part of its name', function (): void {
    $this->actingAs(User::factory()->owner()->create());
    $html = $this->get('/admin/events')->assertOk()->getContent();

    expect($html)->not->toContain('aria-label="Filter"')
        ->and($html)->toMatch('/<button[^>]*class="[^"]*fi-force-enabled[^"]*fi-btn[^"]*"/');
});

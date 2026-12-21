<?php

declare(strict_types=1);

use App\Enums\ImportSource;
use App\Services\Sources\SourceHealth;

it('shows a source without a key as not connected', function (): void {
    config(['lec.sources.ticketmaster.enabled' => false]);
    expect(app(SourceHealth::class)->of(ImportSource::Ticketmaster))->isStale->toBeFalse()->problem->toBe('Not connected.');
});

it('leaves a disconnected source out of the stale count', function (): void {
    $connected = app(SourceHealth::class)->staleCount();
    config(['lec.sources.ticketmaster.enabled' => false]);
    expect(app(SourceHealth::class)->staleCount())->toBe($connected - 1);
});

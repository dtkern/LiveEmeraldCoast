<?php

declare(strict_types=1);

use App\Providers\Filament\AdminPanelProvider;
use Filament\Facades\Filament;

it('draws active and link text in the site\'s deep and deeper teal', function (): void {
    $palette = Filament::getPanel(AdminPanelProvider::ID)->getColors()['primary'];

    expect($palette)->toBe(AdminPanelProvider::primaryPalette())
        ->and($palette[600])->toBe('oklch(0.4931 0.0816 199.335)')
        ->and($palette[700])->toBe('oklch(0.3951 0.0652 214.688)')
        ->and($palette[500])->toStartWith('oklch(');
});

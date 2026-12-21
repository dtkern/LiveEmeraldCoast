<?php

declare(strict_types=1);

namespace App\Filament\Account\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;

/**
 * The member area's front page: a thank-you and the ways to share events
 * and photos (the buttons arrive with Tasks 8 and 9).
 */
final class Home extends Page
{
    protected static ?string $title = 'Your account';

    protected static ?string $navigationLabel = 'Your account';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = -10;

    protected string $view = 'filament.account.pages.home';

    /**
     * The page answers at the panel's own address, /account.
     */
    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }
}

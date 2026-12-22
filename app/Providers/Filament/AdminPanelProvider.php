<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Http\Middleware\CanonicalHost;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The owner dashboard at /admin. Only users with `is_owner` get in
 * (User::canAccessPanel()).
 */
final class AdminPanelProvider extends PanelProvider
{
    public const string ID = 'admin';

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id(self::ID)
            ->path('admin')
            ->login()
            ->brandName('LiveEmeraldCoast')
            ->colors([
                'primary' => self::primaryPalette(),
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => self::contrastStyles())
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                CanonicalHost::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * Filament's teal palette with the site's `deep` and `deeper` as shades
     * 600 and 700: Filament draws active and link text in those shades, and
     * its generated ones fail WCAG AA on its light grey backgrounds.
     *
     * @return array<int, string>
     */
    public static function primaryPalette(): array
    {
        return array_replace(Color::hex('#13a89e'), [
            600 => 'oklch(0.4931 0.0816 199.335)',
            700 => 'oklch(0.3951 0.0652 214.688)',
        ]);
    }

    /**
     * Table placeholders ("Never", "—") in a grey that passes WCAG AA:
     * Filament's lighter default fails it on white.
     */
    public static function contrastStyles(): string
    {
        return '<style>.fi-ta-placeholder{color:var(--gray-600)}.dark .fi-ta-placeholder{color:var(--gray-300)}</style>';
    }
}

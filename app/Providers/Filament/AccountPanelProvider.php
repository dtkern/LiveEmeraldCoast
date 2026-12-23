<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Account\Pages\Auth\EditProfile;
use App\Filament\Account\Pages\Auth\Register;
use App\Filament\Account\Pages\Home;
use App\Http\Middleware\CanonicalHost;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The member area at /account: sign-up with email verification, password
 * reset, the profile (display name) and, from Tasks 8 and 9, the member's
 * own events and photos. Every signed-in user with a verified address gets
 * in (User::canAccessPanel()).
 */
final class AccountPanelProvider extends PanelProvider
{
    public const string ID = 'account';

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id(self::ID)
            ->path('account')
            ->login()
            ->registration(Register::class)
            ->passwordReset()
            ->emailVerification()
            ->profile(EditProfile::class)
            ->brandName('LiveEmeraldCoast')
            ->colors([
                'primary' => AdminPanelProvider::primaryPalette(),
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => AdminPanelProvider::contrastStyles())
            ->discoverResources(in: app_path('Filament/Account/Resources'), for: 'App\\Filament\\Account\\Resources')
            ->pages([
                Home::class,
            ])
            ->navigationItems([
                NavigationItem::make('Back to the site')
                    ->url('/')
                    ->icon(Heroicon::OutlinedArrowLeft)
                    ->sort(99),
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
}

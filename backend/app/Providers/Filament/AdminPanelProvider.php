<?php

namespace App\Providers\Filament;

use App\Http\Middleware\SetLocale;
use App\Models\Company;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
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

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // Live updates through Laravel Echo + Reverb when configured (config/filament.php, ADR-032).
            ->broadcasting()
            // The bell in the top bar: the same stored notifications the app shows.
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->brandName('ShopFlow Admin')
            // Tenant = company (URL /admin/{company}/...). Ownership relationship: <model>->company().
            ->tenant(Company::class, ownershipRelationship: 'company')
            ->colors([
                'primary' => Color::Indigo,
            ])
            // Language switch in the top bar and on the sign-in page (ADR-034).
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.language-switch'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.language-switch'))
            ->navigationGroups(collect(['Sales', 'Catalog', 'Inventory', 'Purchasing', 'Reports', 'Organization', 'System'])
                ->mapWithKeys(fn (string $group) => [$group => NavigationGroup::make()->label(fn () => __($group))])
                ->all())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                SetLocale::class, // the signed-in user's language (ADR-034)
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

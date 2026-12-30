<?php

namespace App\Providers\Filament;

use App\Filament\Parceiro\Pages\EditStoreProfile;
use App\Models\Store;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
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

class ParceiroPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('parceiro')
            ->path('parceiro')
            ->login()
            ->profile()
            ->brandName('Yafika Parceiros')
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.partials.yafika-styles')->render())
            ->tenant(Store::class, slugAttribute: 'slug')
            ->tenantProfile(EditStoreProfile::class)
            ->colors([
                'primary' => Color::hex('#780E22'),
            ])

            ->discoverResources(in: app_path('Filament/Parceiro/Resources'), for: 'App\Filament\Parceiro\Resources')
            ->discoverPages(in: app_path('Filament/Parceiro/Pages'), for: 'App\Filament\Parceiro\Pages')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

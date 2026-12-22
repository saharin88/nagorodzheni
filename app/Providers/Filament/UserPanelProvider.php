<?php

namespace App\Providers\Filament;

use App\Filament\User\Pages\Dashboard;
use App\Filament\User\Resources\Awardees\RelationManagers\NamesakesRelationManager;
use App\Filament\User\Resources\Awards\RelationManagers\AwardeesRelationManager as AwardAwardeesRelationManager;
use App\Filament\User\Resources\Decrees\RelationManagers\AwardeesRelationManager as DecreeAwardeesRelationManager;
use App\Http\Middleware\AddTdmReservationHeaders;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

/**
 * Public, read-only copy of the admin panel, served from the project root.
 *
 * It is deliberately unauthenticated: it reuses the admin panel's middleware
 * except the authentication middleware, and registers no login, registration,
 * password reset, email verification or profile pages.
 */
class UserPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->globalSearchDebounce('750ms')
            ->spa()
            ->id('user')
            ->default()
            ->path('')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandLogo(fn () => view('filament.logo'))
            ->brandLogoHeight('auto')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->userMenu(false)
            ->topNavigation()
            ->breadcrumbs(false)
            ->maxContentWidth(Width::SevenExtraLarge)
            ->discoverResources(in: app_path('Filament/User/Resources'), for: 'App\Filament\User\Resources')
            ->discoverPages(in: app_path('Filament/User/Pages'), for: 'App\Filament\User\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/User/Widgets'), for: 'App\Filament\User\Widgets')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): View => view('components.google-analytics'),
            )
            // The title of the awardees table is drawn at the start of the toolbar, so it
            // shares the row with the search field instead of taking a header row of its
            // own. The hooks are scoped to the relation managers: the rest of the panel
            // keeps its default table headers.
            ->renderHook(
                TablesRenderHook::TOOLBAR_START,
                function (): View {
                    $relationManager = Livewire::current();

                    return view('filament.tables.relation-managers.awardees-heading', [
                        'title' => $relationManager instanceof RelationManager
                            ? $relationManager::getTitle($relationManager->getOwnerRecord(), $relationManager->getPageClass())
                            : __('Awardees'),
                    ]);
                },
                scopes: [
                    AwardAwardeesRelationManager::class,
                    DecreeAwardeesRelationManager::class,
                ],
            )
            ->renderHook(
                TablesRenderHook::TOOLBAR_START,
                fn (): View => view('filament.tables.relation-managers.namesakes-heading'),
                scopes: [
                    NamesakesRelationManager::class,
                ],
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                AddTdmReservationHeaders::class,
            ]);
    }
}

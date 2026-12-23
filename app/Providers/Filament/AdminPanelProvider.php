<?php

namespace App\Providers\Filament;

use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Widgets\LatestPendingAppointments;
use App\Filament\Widgets\StatsOverview;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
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
            ->brandName('مركز البركة الطبي')
            ->font('Cairo')
            ->colors([
                'primary' => '#0E7C7B',
            ])
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->multiFactorAuthentication(
                AppAuthentication::make()->recoverable(),
                isRequired: fn (): bool => auth()->user()?->hasRole('owner') ?? false,
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->navigationItems([
                NavigationItem::make('الاستقبال (حجز جديد)')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->sort(1)
                    ->url(fn (): string => AppointmentResource::getUrl('create'))
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.appointments.create'))
                    ->visible(fn (): bool => auth()->user()?->can('appointments.create') ?? false),
                NavigationItem::make('شاشة الدور')
                    ->icon(Heroicon::OutlinedTv)
                    ->sort(10)
                    ->url(fn (): string => route('queue.display'), shouldOpenInNewTab: true)
                    ->visible(fn (): bool => auth()->user()?->can('appointments.view') ?? false),
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                StatsOverview::class,
                LatestPendingAppointments::class,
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
            ])
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => <<<'HTML'
                <script>
                    window.addEventListener('brk-print-receipt', (e) => {
                        const url = e.detail?.url;
                        if (!url) return;
                        let frame = document.getElementById('brk-receipt-print-frame');
                        if (!frame) {
                            frame = document.createElement('iframe');
                            frame.id = 'brk-receipt-print-frame';
                            frame.style.position = 'fixed';
                            frame.style.width = '0';
                            frame.style.height = '0';
                            frame.style.border = '0';
                            frame.style.opacity = '0';
                            frame.style.pointerEvents = 'none';
                            document.body.appendChild(frame);
                        }
                        frame.onload = () => {
                            setTimeout(() => {
                                frame.contentWindow?.focus();
                                frame.contentWindow?.print();
                            }, 150);
                        };
                        frame.src = url;
                    });
                </script>
                HTML,
            );
    }
}

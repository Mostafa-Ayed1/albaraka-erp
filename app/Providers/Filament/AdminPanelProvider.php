<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Widgets\LatestPendingAppointments;
use App\Filament\Widgets\StatsOverview;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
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
            ->resourceCreatePageRedirect('create')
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
                PanelsRenderHook::HEAD_END,
                fn (): string => <<<'HTML'
                <style>
                    :root {
                        --sidebar-width: 18.75rem;
                    }
                    .fi-sidebar {
                        border-inline-end: 2px solid #cbd5e1;
                    }
                    .dark .fi-sidebar {
                        border-inline-end-color: rgba(255, 255, 255, 0.14);
                    }
                    .fi-sidebar-header .fi-logo {
                        font-size: 1.25rem !important;
                        font-weight: 900 !important;
                        color: #0f172a !important;
                    }
                    .dark .fi-sidebar-header .fi-logo {
                        color: #ffffff !important;
                    }
                    .fi-sidebar-group-btn {
                        padding: 0.55rem 0.65rem !important;
                    }
                    .fi-sidebar-group-label {
                        font-size: 0.98rem !important;
                        font-weight: 900 !important;
                        color: #0f766e !important;
                        letter-spacing: 0.01em;
                    }
                    .dark .fi-sidebar-group-label {
                        color: #5eead4 !important;
                    }
                    .fi-sidebar-nav-groups {
                        gap: 1.1rem !important;
                    }
                    .fi-sidebar-group-items {
                        gap: 0.4rem !important;
                    }
                    .fi-sidebar-item-btn {
                        padding: 0.72rem 0.9rem !important;
                        border-radius: 0.75rem !important;
                        border: 1.5px solid #e2e8f0 !important;
                        background-color: #f8fafc !important;
                        transition: all 0.15s ease !important;
                    }
                    .fi-sidebar-item-btn:hover {
                        background-color: #e6fffa !important;
                        border-color: #0d9488 !important;
                    }
                    .dark .fi-sidebar-item-btn {
                        background-color: rgba(255, 255, 255, 0.04) !important;
                        border-color: rgba(255, 255, 255, 0.12) !important;
                    }
                    .dark .fi-sidebar-item-btn:hover {
                        background-color: rgba(20, 184, 166, 0.16) !important;
                        border-color: #14b8a6 !important;
                    }
                    .fi-sidebar-item-label {
                        font-size: 1.06rem !important;
                        font-weight: 800 !important;
                        color: #0f172a !important;
                        line-height: 1.35 !important;
                    }
                    .dark .fi-sidebar-item-label {
                        color: #f8fafc !important;
                    }
                    .fi-sidebar-item-icon {
                        width: 1.45rem !important;
                        height: 1.45rem !important;
                        color: #0f766e !important;
                    }
                    .dark .fi-sidebar-item-icon {
                        color: #5eead4 !important;
                    }
                    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
                        background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%) !important;
                        border-color: #0f766e !important;
                        box-shadow: 0 8px 16px -6px rgba(13, 148, 136, 0.55) !important;
                    }
                    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label,
                    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon {
                        color: #ffffff !important;
                    }
                    .fi-header-heading {
                        font-size: 1.85rem !important;
                        font-weight: 900 !important;
                    }
                </style>
                HTML,
            )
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

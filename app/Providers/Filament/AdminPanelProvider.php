<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\EmployeeRequestResource\Pages\ListEmployeeRequests;
use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Filament\Resources\LeaveTypeResource\Pages\ManageLeaveTypes;
use App\Filament\Resources\PublicHolidayResource\Pages\ManagePublicHolidays;
use App\Filament\Support\OliveAvatarProvider;
use App\Http\Middleware\SetDashboardLocale;
use App\Support\Settings;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\BasePage;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Css;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\Support\Facades\FilamentAsset;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;
use Throwable;

/**
 * The admin dashboard at /admin, themed like the mobile app (spec 3):
 * olive green #435629 on white floating cards, IBM Plex Sans Arabic font, large rounded corners.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        FilamentAsset::register([
            Css::make('whiba-theme', resource_path('css/filament/admin/theme.css')),
        ]);

        // The theme's link carries the file's last change time, so browsers load a changed theme at once instead of a cached copy.
        FilamentAsset::appVersion((string) filemtime(resource_path('css/filament/admin/theme.css')));

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->spa()
            ->spaUrlExceptions(fn (): array => [
                url('admin/documents/*'),
                url('admin/payroll/*/payslips.zip'),
                url('admin/payslips/*'),
                url('admin/requests/*/files/*'),
                url('admin/requests/*/result'),
                url('admin/sites/*/qr*'),
            ])
            ->brandName(fn (): string => $this->brandName())
            ->brandLogo(fn (): View => view('filament.brand', ['name' => $this->brandName(), 'logoUrl' => $this->logoUrl()]))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('favicon.ico'))
            ->font('IBM Plex Sans Arabic')
            ->sidebarWidth('17rem')
            ->darkMode(false)
            ->defaultAvatarProvider(OliveAvatarProvider::class)
            ->colors([
                'primary' => Color::hex('#435629'),
                'success' => Color::hex('#435629'),
                'info' => Color::hex('#435629'),
                'warning' => Color::hex('#6B7F4D'),
                'danger' => Color::hex('#B42318'),
                'gray' => Color::hex('#5B6152'),
            ])
            ->maxContentWidth(MaxWidth::Full)
            ->navigationGroups([
                NavigationGroup::make()->label(fn (): string => __('Organization')),
                NavigationGroup::make()->label(fn (): string => __('Attendance')),
                NavigationGroup::make()->label(fn (): string => __('Requests')),
                NavigationGroup::make()->label(fn (): string => __('Leaves')),
                NavigationGroup::make()->label(fn (): string => __('Payroll')),
                NavigationGroup::make()->label(fn (): string => __('Documents & policy')),
                NavigationGroup::make()->label(fn (): string => __('Administration')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            // The page renders before the layout around it, so its title is kept here for the top bar to show.
            ->renderHook(PanelsRenderHook::PAGE_START, function (): string {
                $page = Livewire::current();

                if ($page instanceof BasePage) {
                    request()->attributes->set('whiba.page_title', $page->getHeading());
                }

                return '';
            })
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn (): View => view('filament.topbar-title'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View => view('filament.language-switch'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.form-helpers'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_END, fn (): View => view('filament.sidebar-scroll'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.content-scrollbar'))
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn (): View => view('filament.table-total'))
            // On wide screens the list tabs (All / Active / …) sit in the title row; theme.css hides the copy under it.
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, fn (): View => view('filament.header-tabs'), scopes: [ListEmployees::class, ListEmployeeRequests::class])
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (array $scopes): View => view('filament.leave-settings-tabs', ['onHolidays' => in_array(ManagePublicHolidays::class, $scopes, true)]),
                scopes: [ManageLeaveTypes::class, ManagePublicHolidays::class],
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetDashboardLocale::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    private function brandName(): string
    {
        try {
            return (string) Settings::get('company_name_'.(app()->getLocale() === 'en' ? 'en' : 'ar')).' · '.__('HR');
        } catch (Throwable) {
            return config('app.name');
        }
    }

    /**
     * The logo uploaded in the settings, or the company's own logo.
     */
    private function logoUrl(): string
    {
        try {
            $logo = Settings::get('company_logo');
            /** @var FilesystemAdapter $publicDisk */
            $publicDisk = Storage::disk('public');

            return $logo ? $publicDisk->url($logo) : asset('images/logo.png');
        } catch (Throwable) {
            return asset('images/logo.png');
        }
    }
}

<?php

namespace App\Services\Navigation\Registrars;

use App\Enums\BookingType;
use App\Enums\TenantModule;
use App\Models\Bookings\Service;
use App\Models\Bookings\TimeOff;
use App\Models\Tenant;
use App\Services\Authorisation\Enums\BookingsPermission;
use App\Services\Authorisation\Enums\CataloguePermission;
use App\Services\Authorisation\Enums\CmsPermission;
use App\Services\Authorisation\Enums\CorePermission;
use App\Services\Authorisation\Enums\CrmPermission;
use App\Services\Authorisation\Enums\DjPermission;
use App\Services\Authorisation\Enums\FileManagerPermission;
use App\Services\Authorisation\Enums\SettingsPermission;
use App\Services\Authorisation\Enums\TrackerPermission;
use App\Services\Navigation\Collections\Menu;
use App\Services\Navigation\Collections\MenuSection;
use App\Services\Navigation\Constants\TenantMenu;
use App\Services\Navigation\Data\MenuChildItem;
use App\Services\Navigation\Data\MenuItem;
use App\Services\Navigation\Enums\MenuItemType;
use App\Services\Navigation\Exceptions\DuplicateMenuKeyException;
use App\Services\Navigation\Exceptions\DuplicateMenuSectionKeyException;
use App\Services\Navigation\Exceptions\MenuKeyDoesNotExistException;
use App\Services\Navigation\Helpers\NavigationConfig;
use App\Services\Navigation\NavigationRegistry;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;

class TenantMainMenuRegistrar implements MenuRegistrar
{
    protected string $menuKey = TenantMenu::MENU_MAIN;

    /**
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     * @throws DuplicateMenuKeyException
     */
    public function register(NavigationRegistry $registry): void
    {
        $registry->addMenu(new Menu, $this->menuKey);

        $this->registerDashboardSection($registry);
        $this->registerBookingsSection($registry);
        $this->registerCatalogueSection($registry);
        $this->registerCmsSection($registry);
        $this->registerCrmSection($registry);
        $this->registerDjSection($registry);
        $this->registerTrackerSection($registry);
        $this->registerToolsSection($registry);
        $this->registerAdminSection($registry);
        $this->registerAccountSection($registry);
    }

    /**
     * Register the Dashboard section of the tenant Main Menu
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerDashboardSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_DASHBOARD;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: 'dashboard',
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, 'dashboard']),
                        label: 'navigation.dashboard',
                        type: MenuItemType::LINK,
                        to: 'admin.dashboard',
                        icon: 'i-lucide-house',
                        exact: true,
                    ),
                ]),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Register the Bookings section of the tenant Main Menu
     * Every item requires the Bookings module, so the whole section is hidden when it is switched off
     * The day-to-day links sit at the top, and the rest are grouped so the section stays short
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerBookingsSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_BOOKINGS;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_LABEL]),
                        label: 'navigation.bookings',
                        type: MenuItemType::LABEL,
                    ),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_CALENDAR,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_CALENDAR]),
                        label: 'navigation.calendar',
                        type: MenuItemType::LINK,
                        to: 'admin.bookings.calendar.index',
                        icon: 'i-lucide-calendar-range',
                        activePatterns: ['admin.bookings.calendar.*'],
                    ))->gate(BookingsPermission::ViewBookings),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_BOOKINGS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_BOOKINGS]),
                        label: 'navigation.booking_list',
                        type: MenuItemType::LINK,
                        to: 'admin.bookings.bookings.index',
                        icon: 'i-lucide-calendar-check',
                        activePatterns: ['admin.bookings.bookings.*'],
                    ))->gate(BookingsPermission::ViewBookings),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SESSIONS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SESSIONS]),
                        label: 'navigation.timetable',
                        type: MenuItemType::LINK,
                        to: 'admin.bookings.sessions.index',
                        icon: 'i-lucide-calendar-clock',
                        activePatterns: ['admin.bookings.sessions.*'],
                    ))->gate(fn (?Authenticatable $user) => ($user?->can(BookingsPermission::ViewBookings->value) ?? false) && $this->tenantRunsSessions()),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_WAITLIST,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_WAITLIST]),
                        label: 'navigation.waitlist',
                        type: MenuItemType::LINK,
                        to: 'admin.bookings.waitlist.index',
                        icon: 'i-lucide-list-ordered',
                        activePatterns: ['admin.bookings.waitlist.*'],
                    ))->gate(BookingsPermission::ViewBookings),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MONEY,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MONEY]),
                        label: 'navigation.bookings_money',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-banknote',
                        activePatterns: [
                            'admin.bookings.payments.*',
                            'admin.bookings.quotes.*',
                            'admin.bookings.invoices.*',
                            'admin.bookings.gift-cards.*',
                            'admin.bookings.reports.*',
                        ],
                        children: Collection::wrap([
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_PAYMENTS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MONEY, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_PAYMENTS]),
                                label: 'navigation.payments',
                                to: 'admin.bookings.payments.index',
                            ))->gate(BookingsPermission::ViewPayments),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_QUOTES,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MONEY, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_QUOTES]),
                                label: 'navigation.quotes',
                                to: 'admin.bookings.quotes.index',
                            ))->gate(BookingsPermission::ViewPayments),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_INVOICES,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MONEY, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_INVOICES]),
                                label: 'navigation.invoices',
                                to: 'admin.bookings.invoices.index',
                            ))->gate(BookingsPermission::ViewPayments),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_GIFT_CARDS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MONEY, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_GIFT_CARDS]),
                                label: 'navigation.gift_cards',
                                to: 'admin.bookings.gift-cards.index',
                            ))->gate(BookingsPermission::ViewPayments),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_PAYMENT_REPORT,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MONEY, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_PAYMENT_REPORT]),
                                label: 'navigation.payment_report',
                                to: 'admin.bookings.reports.payments',
                            ))->gate(BookingsPermission::ViewPayments),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_SERVICES,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_SERVICES]),
                        label: 'navigation.services',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-concierge-bell',
                        activePatterns: [
                            'admin.bookings.services.*',
                            'admin.bookings.service-categories.*',
                            'admin.bookings.resources.*',
                        ],
                        children: Collection::wrap([
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SERVICES,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_SERVICES, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SERVICES]),
                                label: 'navigation.all_services',
                                to: 'admin.bookings.services.index',
                            ))->gate(BookingsPermission::ViewServices),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SERVICE_CATEGORIES,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_SERVICES, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SERVICE_CATEGORIES]),
                                label: 'navigation.service_categories',
                                to: 'admin.bookings.service-categories.index',
                            ))->gate(BookingsPermission::ViewServices),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_RESOURCES,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_SERVICES, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_RESOURCES]),
                                label: 'navigation.resources',
                                to: 'admin.bookings.resources.index',
                            ))->gate(BookingsPermission::ViewResources),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_TEAM,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_TEAM]),
                        label: 'navigation.bookings_team',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-users',
                        activePatterns: [
                            'admin.bookings.staff.*',
                            'admin.bookings.rota.*',
                            'admin.bookings.time-off.*',
                            'admin.bookings.staff-hours.*',
                        ],
                        children: Collection::wrap([
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_STAFF,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_TEAM, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_STAFF]),
                                label: 'navigation.staff',
                                to: 'admin.bookings.staff.index',
                            ))->gate(BookingsPermission::ViewResources),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_ROTA,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_TEAM, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_ROTA]),
                                label: 'navigation.rota',
                                to: 'admin.bookings.rota.index',
                            ))->gate(BookingsPermission::ViewResources),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_TIME_OFF,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_TEAM, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_TIME_OFF]),
                                label: 'navigation.time_off',
                                to: 'admin.bookings.time-off.index',
                            ))->gate(fn (?Authenticatable $user) => $user?->can('viewAny', TimeOff::class) ?? false),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_STAFF_HOURS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_TEAM, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_STAFF_HOURS]),
                                label: 'navigation.staff_hours',
                                to: 'admin.bookings.staff-hours.index',
                            ))->gate(BookingsPermission::ViewStaffReports),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MESSAGES,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MESSAGES]),
                        label: 'navigation.booking_messages',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-message-square-text',
                        activePatterns: [
                            'admin.bookings.messages.*',
                            'admin.bookings.message-log.*',
                        ],
                        children: Collection::wrap([
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_MESSAGES,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MESSAGES, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_MESSAGES]),
                                label: 'navigation.automatic_messages',
                                to: 'admin.bookings.messages.index',
                            ))->gate(BookingsPermission::ManageMessages),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_MESSAGE_LOG,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MESSAGES, TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_MESSAGE_LOG]),
                                label: 'navigation.message_log',
                                to: 'admin.bookings.message-log.index',
                            ))->gate(BookingsPermission::ViewBookings),
                        ]),
                    ),
                ])->each(fn (MenuItem $item) => $item->module(TenantModule::Bookings)),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Returns true if the tenant takes a kind of booking that runs as timetabled sessions (classes,
     * tickets), or already has a service of that kind, so the Timetable link never hides sessions
     * a tenant already runs
     */
    protected function tenantRunsSessions(): bool
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            return false;
        }

        if (collect($tenant->bookingTypes())->contains(fn (BookingType $type) => $type->usesSessions())) {
            return true;
        }

        $sessionTypes = collect(BookingType::cases())->filter(fn (BookingType $type) => $type->usesSessions());

        return Service::query()->whereIn('booking_type', $sessionTypes)->exists();
    }

    /**
     * Register the Catalogue section of the tenant Main Menu
     * Every item requires the Catalogue module, so the whole section is hidden when it is switched off
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerCatalogueSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_CATALOGUE;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CATALOGUE_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CATALOGUE_LABEL]),
                        label: 'navigation.catalogue',
                        type: MenuItemType::LABEL,
                    ),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CATALOGUE_ITEM_CATALOGUES,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CATALOGUE_ITEM_CATALOGUES]),
                        label: 'navigation.catalogues',
                        type: MenuItemType::LINK,
                        to: 'admin.catalogue.catalogues.index',
                        icon: 'i-lucide-book-open',
                        activePatterns: ['admin.catalogue.catalogues.*'],
                    ))->gate(CataloguePermission::ViewCatalogues),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CATALOGUE_ITEM_TAGS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CATALOGUE_ITEM_TAGS]),
                        label: 'navigation.catalogue_tags',
                        type: MenuItemType::LINK,
                        to: 'admin.catalogue.tags.index',
                        icon: 'i-lucide-tags',
                        activePatterns: ['admin.catalogue.tags.*'],
                    ))->gate(CataloguePermission::ViewCatalogues),
                ])->each(fn (MenuItem $item) => $item->module(TenantModule::Catalogue)),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Register the CMS section of the tenant Main Menu
     * Every item requires the CMS module, so the whole section is hidden when it is switched off
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerCmsSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_CMS;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CMS_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_LABEL]),
                        label: 'navigation.cms',
                        type: MenuItemType::LABEL,
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_PAGES,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_PAGES]),
                        label: 'navigation.pages',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-file-text',
                        activePatterns: ['admin.cms.pages.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_PAGES_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_PAGES, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_PAGES_VIEW]),
                                label: 'navigation.view_pages',
                                to: 'admin.cms.pages.index',
                            )->gate(CmsPermission::ViewContent),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_SAVED_COMPONENTS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_SAVED_COMPONENTS]),
                        label: 'navigation.saved_components',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-component',
                        activePatterns: ['admin.cms.saved-components.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_SAVED_COMPONENTS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_SAVED_COMPONENTS, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_SAVED_COMPONENTS_VIEW]),
                                label: 'navigation.view_saved_components',
                                to: 'admin.cms.saved-components.index',
                            )->gate(CmsPermission::ViewContent),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_LAYOUTS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_LAYOUTS]),
                        label: 'navigation.layouts',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-panels-top-left',
                        activePatterns: ['admin.cms.layouts.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_LAYOUTS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_LAYOUTS, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_LAYOUTS_VIEW]),
                                label: 'navigation.view_layouts',
                                to: 'admin.cms.layouts.index',
                            )->gate(CmsPermission::ViewStructure),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_MENUS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_MENUS]),
                        label: 'navigation.cms_menus',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-menu',
                        activePatterns: ['admin.cms.menus.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_MENUS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_MENUS, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_MENUS_VIEW]),
                                label: 'navigation.view_cms_menus',
                                to: 'admin.cms.menus.index',
                            )->gate(CmsPermission::ViewStructure),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_TEMPLATES,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_TEMPLATES]),
                        label: 'navigation.templates',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-layout-template',
                        activePatterns: ['admin.cms.templates.*', 'admin.cms.import.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_TEMPLATES_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_TEMPLATES, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_TEMPLATES_VIEW]),
                                label: 'navigation.view_templates',
                                to: 'admin.cms.templates.index',
                            )->gate(CmsPermission::ViewStructure),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_REDIRECTS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_REDIRECTS]),
                        label: 'navigation.redirects',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-signpost',
                        activePatterns: ['admin.cms.redirects.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_REDIRECTS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_REDIRECTS, TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_REDIRECTS_VIEW]),
                                label: 'navigation.view_redirects',
                                to: 'admin.cms.redirects.index',
                            )->gate(CmsPermission::ViewStructure),
                        ]),
                    ),
                ])->each(fn (MenuItem $item) => $item->module(TenantModule::Cms)),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Register the CRM section of the tenant Main Menu
     * Every item requires the CRM module, so the whole section is hidden when it is switched off
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerCrmSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_CRM;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CRM_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_LABEL]),
                        label: 'navigation.crm',
                        type: MenuItemType::LABEL,
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_CONTACTS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_CONTACTS]),
                        label: 'navigation.contacts',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-contact',
                        activePatterns: ['admin.crm.contacts.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_CONTACTS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_CONTACTS, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_CONTACTS_VIEW]),
                                label: 'navigation.view_contacts',
                                to: 'admin.crm.contacts.index',
                            )->gate(CrmPermission::ViewContacts),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_FORMS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_FORMS]),
                        label: 'navigation.forms',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-clipboard-list',
                        activePatterns: ['admin.crm.forms.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_FORMS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_FORMS, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_FORMS_VIEW]),
                                label: 'navigation.view_forms',
                                to: 'admin.crm.forms.index',
                            )->gate(CrmPermission::ViewForms),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_SUBMISSIONS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_SUBMISSIONS]),
                        label: 'navigation.form_submissions',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-inbox',
                        activePatterns: ['admin.crm.form-submissions.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_SUBMISSIONS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_SUBMISSIONS, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_SUBMISSIONS_VIEW]),
                                label: 'navigation.view_form_submissions',
                                to: 'admin.crm.form-submissions.index',
                            )->gate(CrmPermission::ViewFormSubmissions),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_ORGANISATION_UNITS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_ORGANISATION_UNITS]),
                        label: 'navigation.organisation_units',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-building-2',
                        activePatterns: ['admin.crm.organisation-units.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_ORGANISATION_UNITS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_ORGANISATION_UNITS, TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_ORGANISATION_UNITS_VIEW]),
                                label: 'navigation.view_organisation_units',
                                to: 'admin.crm.organisation-units.index',
                            )->gate(CrmPermission::ViewOrganisationUnits),
                        ]),
                    ),
                ])->each(fn (MenuItem $item) => $item->module(TenantModule::Crm)),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Register the DJ section of the tenant Main Menu
     * Every item requires the DJ module, so the whole section is hidden when it is switched off.
     * Gigs, Requests and Stats are added here as they're built
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerDjSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_DJ;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_LABEL]),
                        label: 'navigation.dj',
                        type: MenuItemType::LABEL,
                    ),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_REQUESTS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_REQUESTS]),
                        label: 'navigation.requests',
                        type: MenuItemType::LINK,
                        to: 'admin.dj.requests.index',
                        icon: 'i-lucide-inbox',
                        activePatterns: ['admin.dj.requests.*'],
                    ))->gate(DjPermission::ManageRequests),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_GIGS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_GIGS]),
                        label: 'navigation.gigs',
                        type: MenuItemType::LINK,
                        to: 'admin.dj.gigs.index',
                        icon: 'i-lucide-calendar-days',
                        activePatterns: ['admin.dj.gigs.*'],
                    ))->gate(DjPermission::ViewGigs),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_SETLISTS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_SETLISTS]),
                        label: 'navigation.setlists',
                        type: MenuItemType::LINK,
                        to: 'admin.dj.setlists.index',
                        icon: 'i-lucide-list-music',
                        activePatterns: ['admin.dj.setlists.*'],
                    ))->gate(DjPermission::ViewGigs),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_HISTORY,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_HISTORY]),
                        label: 'navigation.history',
                        type: MenuItemType::LINK,
                        to: 'admin.dj.history.index',
                        icon: 'i-lucide-history',
                        activePatterns: ['admin.dj.history.*'],
                    ))->gate(DjPermission::ViewGigs),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_ANNUAL_DROP,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_ANNUAL_DROP]),
                        label: 'navigation.annual_drop',
                        type: MenuItemType::LINK,
                        to: 'admin.dj.annual-drop',
                        icon: 'i-lucide-sparkles',
                        activePatterns: ['admin.dj.annual-drop'],
                    ))->gate(DjPermission::ViewStats),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_TAG_SETS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_TAG_SETS]),
                        label: 'navigation.tag_sets',
                        type: MenuItemType::LINK,
                        to: 'admin.dj.tag-sets.index',
                        icon: 'i-lucide-tags',
                        activePatterns: ['admin.dj.tag-sets.*'],
                    ))->gate(DjPermission::ViewGigs),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_SETTINGS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_SETTINGS]),
                        label: 'navigation.dj_settings',
                        type: MenuItemType::LINK,
                        to: 'admin.site-settings.dj.edit',
                        icon: 'i-lucide-settings-2',
                        activePatterns: ['admin.site-settings.dj.*'],
                    ))->gate(DjPermission::ViewGigs),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY]),
                        label: 'navigation.library',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-library',
                        activePatterns: ['admin.dj.songs.*', 'admin.dj.canonical-artists.*', 'admin.dj.song-tags.*', 'admin.dj.tracks.*', 'admin.dj.artists.*', 'admin.dj.libraries.*', 'admin.dj.matching.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_SONGS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_SONGS]),
                                label: 'navigation.songs',
                                to: 'admin.dj.songs.index',
                            )->gate(DjPermission::ViewLibrary),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_CANONICAL_ARTISTS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_CANONICAL_ARTISTS]),
                                label: 'navigation.canonical_artists',
                                to: 'admin.dj.canonical-artists.index',
                            )->gate(DjPermission::ViewLibrary),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_SONG_TAGS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_SONG_TAGS]),
                                label: 'navigation.song_tags',
                                to: 'admin.dj.song-tags.index',
                            )->gate(DjPermission::ViewLibrary),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_TRACKS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_TRACKS]),
                                label: 'navigation.tracks',
                                to: 'admin.dj.tracks.index',
                            )->gate(DjPermission::ViewLibrary),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_ARTISTS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_ARTISTS]),
                                label: 'navigation.artists',
                                to: 'admin.dj.artists.index',
                            )->gate(DjPermission::ViewLibrary),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_LIBRARIES,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_LIBRARIES]),
                                label: 'navigation.libraries',
                                to: 'admin.dj.libraries.index',
                            )->gate(DjPermission::ViewLibrary),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_MATCHING,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY, TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_MATCHING]),
                                label: 'navigation.matching',
                                to: 'admin.dj.matching.index',
                            )->gate(DjPermission::ViewLibrary),
                        ]),
                    ),
                ])->each(fn (MenuItem $item) => $item->module(TenantModule::Dj)),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Register the Tracker section of the tenant Main Menu
     * Every item requires the Tracker module, so the whole section is hidden when it is switched off
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerTrackerSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_TRACKER;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_TRACKER_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TRACKER_LABEL]),
                        label: 'navigation.tracker',
                        type: MenuItemType::LABEL,
                    ),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TODAY,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TODAY]),
                        label: 'navigation.today',
                        type: MenuItemType::LINK,
                        to: 'admin.tracker.today',
                        icon: 'i-lucide-calendar-check',
                        exact: true,
                    ))->gate(TrackerPermission::ViewTasks),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TASKS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TASKS]),
                        label: 'navigation.tasks',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-list-checks',
                        activePatterns: ['admin.tracker.tasks.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TASKS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TASKS, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TASKS_VIEW]),
                                label: 'navigation.view_tasks',
                                to: 'admin.tracker.tasks.index',
                            )->gate(TrackerPermission::ViewTasks),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_CATEGORIES,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_CATEGORIES]),
                        label: 'navigation.categories',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-tag',
                        activePatterns: ['admin.tracker.categories.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_CATEGORIES_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_CATEGORIES, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_CATEGORIES_VIEW]),
                                label: 'navigation.view_categories',
                                to: 'admin.tracker.categories.index',
                            )->gate(TrackerPermission::ViewCategories),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_HOLIDAYS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_HOLIDAYS]),
                        label: 'navigation.holidays',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-palmtree',
                        activePatterns: ['admin.tracker.holidays.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_HOLIDAYS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_HOLIDAYS, TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_HOLIDAYS_VIEW]),
                                label: 'navigation.view_holidays',
                                to: 'admin.tracker.holidays.index',
                            )->gate(TrackerPermission::ManageHolidays),
                        ]),
                    ),
                ])->each(fn (MenuItem $item) => $item->module(TenantModule::Tracker)),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Register the Tools section of the tenant Main Menu
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerToolsSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_TOOLS;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_TOOLS_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TOOLS_LABEL]),
                        label: 'navigation.tools',
                        type: MenuItemType::LABEL,
                    ),
                    (new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_TOOLS_ITEM_FILES,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_TOOLS_ITEM_FILES]),
                        label: 'navigation.files',
                        type: MenuItemType::LINK,
                        to: 'admin.file-manager.index',
                        icon: 'i-lucide-folder-open',
                    ))->gate(FileManagerPermission::ViewFiles),
                ]),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Register the Admin section of the tenant Main Menu
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerAdminSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_ADMIN;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_ADMIN_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_LABEL]),
                        label: 'navigation.admin',
                        type: MenuItemType::LABEL,
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS]),
                        label: 'navigation.users',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-users',
                        activePatterns: ['admin.users.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS_VIEW,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS_VIEW]),
                                label: 'navigation.view_users',
                                to: 'admin.users.index',
                            )->gate(CorePermission::ViewUsers),
                            // TODO: Implement Create User
                            //                            new MenuChildItem(
                            //                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS_CREATE,
                            //                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS_CREATE]),
                            //                                label: 'navigation.create_user',
                            //                                to: 'admin.users.create',
                            //                            )->gate(CorePermission::ManageUsers),
                        ]),
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS]),
                        label: 'navigation.site_settings',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-sliders-horizontal',
                        activePatterns: ['admin.site-settings.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_GENERAL,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_GENERAL]),
                                label: 'navigation.general_settings',
                                to: 'admin.site-settings.general.edit',
                            )->gate(SettingsPermission::ViewSettings),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_INDUSTRY,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_INDUSTRY]),
                                label: 'navigation.industry_settings',
                                to: 'admin.site-settings.industry.edit',
                            )->gate(SettingsPermission::ViewSettings),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_THEME,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_THEME]),
                                label: 'navigation.theme_settings',
                                to: 'admin.site-settings.theme.edit',
                            )->gate(SettingsPermission::ViewSettings),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_MAIL,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_MAIL]),
                                label: 'navigation.mail_settings',
                                to: 'admin.site-settings.mail.edit',
                            )->gate(SettingsPermission::ViewSettings),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_PAYMENTS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_PAYMENTS]),
                                label: 'navigation.payment_settings',
                                to: 'admin.site-settings.payments.edit',
                            ))->gate(SettingsPermission::ViewSettings)->module(TenantModule::Bookings),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_MESSAGING,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_MESSAGING]),
                                label: 'navigation.messaging_settings',
                                to: 'admin.site-settings.messaging.edit',
                            ))->gate(SettingsPermission::ViewSettings)->module(TenantModule::Bookings),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_INTEGRATIONS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_INTEGRATIONS]),
                                label: 'navigation.integration_settings',
                                to: 'admin.site-settings.integrations.edit',
                            )->gate(SettingsPermission::ViewSettings),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_EMAIL_PREVIEWS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_EMAIL_PREVIEWS]),
                                label: 'navigation.email_previews',
                                to: 'admin.site-settings.email-previews.index',
                            )->gate(SettingsPermission::ViewSettings),
                            (new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_DJ,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_DJ]),
                                label: 'navigation.site_settings_dj',
                                to: 'admin.site-settings.dj.edit',
                            ))->gate(DjPermission::ViewGigs)->module(TenantModule::Dj),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_API_TOKENS,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_API_TOKENS]),
                                label: 'navigation.api_tokens',
                                to: 'admin.site-settings.api-tokens.index',
                            )->gate(SettingsPermission::ManageApiTokens),
                        ]),
                    ),
                ]),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }

    /**
     * Register the Settings section of the tenant Main Menu
     *
     * @throws DuplicateMenuSectionKeyException
     * @throws MenuKeyDoesNotExistException
     */
    protected function registerAccountSection(NavigationRegistry $registry): void
    {
        $sectionKey = TenantMenu::MENU_MAIN_SECTION_ACCOUNT;

        $registry->addSectionToMenu(
            new MenuSection(
                menuItems: Collection::wrap([
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_ACCOUNT_LABEL,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ACCOUNT_LABEL]),
                        label: 'navigation.account',
                        type: MenuItemType::LABEL,
                    ),
                    new MenuItem(
                        key: TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS,
                        sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS]),
                        label: 'navigation.settings',
                        type: MenuItemType::LINK,
                        icon: 'i-lucide-settings',
                        activePatterns: ['admin.settings.*'],
                        children: Collection::wrap([
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS_PROFILE,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS_PROFILE]),
                                label: 'navigation.profile',
                                to: 'admin.settings.profile.edit',
                            ),
                            new MenuChildItem(
                                key: TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS_SECURITY,
                                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey, TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS, TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS_SECURITY]),
                                label: 'navigation.security',
                                to: 'admin.settings.security.edit',
                            ),
                        ]),
                    ),
                ]),
                sortOrder: NavigationConfig::getSortOrderForKeyParts([$this->menuKey, $sectionKey])
            ),
            $sectionKey,
            $this->menuKey
        );
    }
}

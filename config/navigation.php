<?php

use App\Services\Navigation\Constants\CentralMenu;
use App\Services\Navigation\Constants\TenantMenu;
use App\Services\Navigation\Registrars\CentralMainMenuRegistrar;
use App\Services\Navigation\Registrars\TenantMainMenuRegistrar;

return [
    /*
    |--------------------------------------------------------------------------
    | Navigation Registrars
    |--------------------------------------------------------------------------
    | The registrars that should be loaded via the NavigationServiceProvider
    | Each registrar should register one or more menus (or sections/items/children of a registered menu)
    */
    'registrars' => [
        TenantMainMenuRegistrar::class,
        CentralMainMenuRegistrar::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Navigation Sort Order
    |--------------------------------------------------------------------------
    |
    | You may override the sortOrder of any navigation section, item, or child in
    | the entire application by specifying their keys here.
    |
    | Each entry will have a 'sortOrder' property, and then (optionally) the keys for any children
    | which follow the same pattern.
    |
    | Sorting is relevant only to the parent 'item' for each i.e.
    | The order of child-item within item X has no effect in the order of child-item within item Y
    |
    | In a sidebar menu, for example, this is how ordered sections/items would look:
    |
    | Main Menu
    | ├── (10) Dashboard
    | ├── (20) CMS
    | │   ├── (30) Pages
    | │   └── (40) Layouts
    | ├── (30) CRM
    | │   ├── (1000) Customers
    | │   └── (1001) Forms
    | └── Account (200)
    |     └── (20) Settings
    |         ├── (1) Profile
    |         └── (2) Security
    */
    'sorting' => [
        TenantMenu::MENU_MAIN => [
            TenantMenu::MENU_MAIN_SECTION_DASHBOARD => [
                'sortOrder' => 0,
                'dashboard' => ['sortOrder' => 0],
            ],
            TenantMenu::MENU_MAIN_SECTION_BOOKINGS => [
                'sortOrder' => 10,
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_CALENDAR => ['sortOrder' => 1],
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_BOOKINGS => ['sortOrder' => 2],
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SESSIONS => ['sortOrder' => 4],
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_WAITLIST => ['sortOrder' => 6],
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MONEY => [
                    'sortOrder' => 10,
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_PAYMENTS => ['sortOrder' => 0],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_QUOTES => ['sortOrder' => 10],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_INVOICES => ['sortOrder' => 20],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_GIFT_CARDS => ['sortOrder' => 30],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_PAYMENT_REPORT => ['sortOrder' => 40],
                ],
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_SERVICES => [
                    'sortOrder' => 20,
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SERVICES => ['sortOrder' => 0],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_SERVICE_CATEGORIES => ['sortOrder' => 10],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_RESOURCES => ['sortOrder' => 20],
                ],
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_TEAM => [
                    'sortOrder' => 30,
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_STAFF => ['sortOrder' => 0],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_ROTA => ['sortOrder' => 10],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_TIME_OFF => ['sortOrder' => 20],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_STAFF_HOURS => ['sortOrder' => 30],
                ],
                TenantMenu::MENU_MAIN_SECTION_BOOKINGS_GROUP_MESSAGES => [
                    'sortOrder' => 40,
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_MESSAGES => ['sortOrder' => 0],
                    TenantMenu::MENU_MAIN_SECTION_BOOKINGS_ITEM_MESSAGE_LOG => ['sortOrder' => 10],
                ],
            ],
            TenantMenu::MENU_MAIN_SECTION_CATALOGUE => [
                'sortOrder' => 15,
                TenantMenu::MENU_MAIN_SECTION_CATALOGUE_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_CATALOGUE_ITEM_CATALOGUES => ['sortOrder' => 10],
                TenantMenu::MENU_MAIN_SECTION_CATALOGUE_ITEM_TAGS => ['sortOrder' => 20],
            ],
            TenantMenu::MENU_MAIN_SECTION_CMS => [
                'sortOrder' => 20,
                TenantMenu::MENU_MAIN_SECTION_CMS_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_PAGES => [
                    'sortOrder' => 10,
                    TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_PAGES_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_SAVED_COMPONENTS => [
                    'sortOrder' => 20,
                    TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_SAVED_COMPONENTS_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_LAYOUTS => [
                    'sortOrder' => 70,
                    TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_LAYOUTS_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_MENUS => [
                    'sortOrder' => 75,
                    TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_MENUS_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_TEMPLATES => [
                    'sortOrder' => 80,
                    TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_TEMPLATES_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_REDIRECTS => [
                    'sortOrder' => 90,
                    TenantMenu::MENU_MAIN_SECTION_CMS_ITEM_REDIRECTS_VIEW => ['sortOrder' => 0],
                ],
            ],
            TenantMenu::MENU_MAIN_SECTION_CRM => [
                'sortOrder' => 30,
                TenantMenu::MENU_MAIN_SECTION_CRM_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_CONTACTS => [
                    'sortOrder' => 10,
                    TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_CONTACTS_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_FORMS => [
                    'sortOrder' => 20,
                    TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_FORMS_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_SUBMISSIONS => [
                    'sortOrder' => 25,
                    TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_SUBMISSIONS_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_ORGANISATION_UNITS => [
                    'sortOrder' => 30,
                    TenantMenu::MENU_MAIN_SECTION_CRM_ITEM_ORGANISATION_UNITS_VIEW => ['sortOrder' => 0],
                ],
            ],
            TenantMenu::MENU_MAIN_SECTION_DJ => [
                'sortOrder' => 40,
                TenantMenu::MENU_MAIN_SECTION_DJ_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_REQUESTS => ['sortOrder' => 4],
                TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_GIGS => ['sortOrder' => 5],
                TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_SETLISTS => ['sortOrder' => 6],
                TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_HISTORY => ['sortOrder' => 7],
                TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_ANNUAL_DROP => ['sortOrder' => 8],
                TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_TAG_SETS => ['sortOrder' => 9],
                TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_SETTINGS => ['sortOrder' => 90],
                TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY => [
                    'sortOrder' => 10,
                    TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_SONGS => ['sortOrder' => 0],
                    TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_CANONICAL_ARTISTS => ['sortOrder' => 1],
                    TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_SONG_TAGS => ['sortOrder' => 2],
                    TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_TRACKS => ['sortOrder' => 3],
                    TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_ARTISTS => ['sortOrder' => 4],
                    TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_LIBRARIES => ['sortOrder' => 5],
                    TenantMenu::MENU_MAIN_SECTION_DJ_ITEM_LIBRARY_MATCHING => ['sortOrder' => 6],
                ],
            ],
            TenantMenu::MENU_MAIN_SECTION_TRACKER => [
                'sortOrder' => 50,
                TenantMenu::MENU_MAIN_SECTION_TRACKER_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TODAY => ['sortOrder' => 5],
                TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TASKS => [
                    'sortOrder' => 10,
                    TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_TASKS_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_CATEGORIES => [
                    'sortOrder' => 20,
                    TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_CATEGORIES_VIEW => ['sortOrder' => 0],
                ],
                TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_HOLIDAYS => [
                    'sortOrder' => 30,
                    TenantMenu::MENU_MAIN_SECTION_TRACKER_ITEM_HOLIDAYS_VIEW => ['sortOrder' => 0],
                ],
            ],
            TenantMenu::MENU_MAIN_SECTION_TOOLS => [
                'sortOrder' => 60,
                TenantMenu::MENU_MAIN_SECTION_TOOLS_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_TOOLS_ITEM_FILES => ['sortOrder' => 10],
            ],
            TenantMenu::MENU_MAIN_SECTION_ADMIN => [
                'sortOrder' => 90,
                TenantMenu::MENU_MAIN_SECTION_ADMIN_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS => [
                    'sortOrder' => 10,
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS_VIEW => ['sortOrder' => 0],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS_CREATE => ['sortOrder' => 1],
                ],
                TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS => [
                    'sortOrder' => 20,
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_GENERAL => ['sortOrder' => 0],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_INDUSTRY => ['sortOrder' => 1],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_THEME => ['sortOrder' => 2],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_MAIL => ['sortOrder' => 3],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_MESSAGING => ['sortOrder' => 3],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_PAYMENTS => ['sortOrder' => 3],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_INTEGRATIONS => ['sortOrder' => 4],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_EMAIL_PREVIEWS => ['sortOrder' => 5],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_DJ => ['sortOrder' => 6],
                    TenantMenu::MENU_MAIN_SECTION_ADMIN_ITEM_SITE_SETTINGS_API_TOKENS => ['sortOrder' => 7],
                ],
            ],
            TenantMenu::MENU_MAIN_SECTION_ACCOUNT => [
                'sortOrder' => 100,
                TenantMenu::MENU_MAIN_SECTION_ACCOUNT_LABEL => ['sortOrder' => 0],
                TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS => [
                    'sortOrder' => 1,
                    TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS_PROFILE => ['sortOrder' => 0],
                    TenantMenu::MENU_MAIN_SECTION_ACCOUNT_ITEM_SETTINGS_SECURITY => ['sortOrder' => 1],
                ],
            ],
        ],
        CentralMenu::MENU_MAIN => [
            CentralMenu::MENU_MAIN_SECTION_DASHBOARD => ['sortOrder' => 0],
            CentralMenu::MENU_MAIN_SECTION_TENANTS => ['sortOrder' => 10],
            CentralMenu::MENU_MAIN_SECTION_ADMIN => [
                'sortOrder' => 50,
                CentralMenu::MENU_MAIN_SECTION_ADMIN_LABEL => ['sortOrder' => 0],
                CentralMenu::MENU_MAIN_SECTION_ADMIN_ITEM_USERS => ['sortOrder' => 10],
            ],
            CentralMenu::MENU_MAIN_SECTION_ACCOUNT => ['sortOrder' => 100],
        ],
    ],
];

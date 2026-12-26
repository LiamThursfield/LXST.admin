import type { SelectFieldOption } from '@/types/ui';

/** A redirect's status (see backend `RedirectStatus`). */
export type RedirectStatus = 'active' | 'scheduled' | 'expired' | 'disabled';

/** A redirect, as returned by `RedirectResource`. */
export type RedirectData = {
    id: number;
    url_from: string;
    /** A path on the site, or a full URL when `is_external`. */
    url_to: string;
    is_external: boolean;
    is_enabled: boolean;
    is_permanent: boolean;
    http_status: 301 | 302;
    status: RedirectStatus;
    status_label: string;
    published_at: string | null;
    expired_at: string | null;
    /** The dates on the user's clock, for datetime-local inputs. */
    published_at_local: string | null;
    expired_at_local: string | null;
    actions?: any[];
};

export type TemplateType = 'page' | 'layout' | 'component' | 'repeater';

export type TemplateFieldSettingKey =
    | 'max_length'
    | 'rows'
    | 'min'
    | 'max'
    | 'options'
    | 'default'
    | 'template_id'
    | 'min_items'
    | 'max_items'
    | 'organisation_unit_type';

/** The settings drawn as number inputs in the template builder. */
export type TemplateFieldNumberSettingKey = Exclude<
    TemplateFieldSettingKey,
    'organisation_unit_type' | 'options' | 'default'
>;

/** One of a select field's choices. The site receives the value. */
export type TemplateFieldOption = SelectFieldOption;

/** A component or repeater template a field can nest (see `TemplateController::builderOptions()`). */
export type NestedTemplateOption = {
    id: number;
    type: TemplateType;
    name: string;
    description: string | null;
};

/** A field type the template builder can offer (see `TemplateController::builderOptions()`). */
export type TemplateFieldTypeOption = {
    value: string;
    label: string;
    settingKeys: TemplateFieldSettingKey[];
    /** False for toggles, as off is a valid answer. */
    canBeRequired: boolean;
    /** The template types that allow this field type. */
    templateTypes: TemplateType[];
    /** False until the type's content editor exists. */
    isAvailable: boolean;
    /** The type needs a module the tenant doesn't have (e.g. CRM), so it isn't offered. */
    needsModule: boolean;
};

/** How wide a field is in the content editor (see backend `TemplateFieldWidth`); full by default. */
export type TemplateFieldWidth = 'full' | 'half';

export type TemplateFieldData = {
    id: number | null;
    /** The section it's shown in, or null to sit above the first section. */
    section_id?: number | null;
    type: string;
    type_label?: string;
    name: string;
    slug: string;
    description: string | null;
    is_required: boolean;
    settings: Partial<Record<TemplateFieldNumberSettingKey, number | null>> & {
        options?: TemplateFieldOption[] | null;
        default?: string | null;
        organisation_unit_type?: string | null;
        width?: TemplateFieldWidth | null;
    };
};

/** A named group of a template's fields, shown as one collapsible card when editing content. */
export type TemplateSectionData = {
    id: number | null;
    name: string;
    description: string | null;
    /** Whether it starts collapsed in the content editor. */
    is_collapsed: boolean;
};

/** A template, as returned by `TemplateResource`. */
export type TemplateData = {
    id: number;
    type: TemplateType;
    type_label: string;
    name: string;
    slug: string;
    description: string | null;
    fields_count?: number;
    fields?: TemplateFieldData[];
    sections?: TemplateSectionData[];
    actions?: any[];
};

/** Content for a template's fields, keyed by field slug. */
export type ContentValues = Record<string, any>;

/** A layout, as returned by `LayoutResource`. */
export type LayoutData = {
    id: number;
    template_id: number;
    name: string;
    slug: string;
    template?: { id: number; name: string };
    content?: ContentValues;
    actions?: any[];
};

export type SavedComponentData = {
    id: number;
    template_id: number;
    name: string;
    slug: string;
    template?: { id: number; name: string };
    content?: ContentValues;
    actions?: any[];
};

/** A link field's value: a page, which it follows if its URL changes, or a URL (see `MenuItemData`). */
export type LinkValue = {
    link_type: 'page' | 'url';
    page_id: number | null;
    url: string | null;
    target: string | null;
};

/** A saved component a component field can use, with its content to show read-only. */
export type SavedComponentOption = {
    id: number;
    template_id: number;
    name: string;
    content: ContentValues;
};

/** The saved components a page or layout editor offers. */
export type SavedComponentOptions = {
    items: SavedComponentOption[];
    /** Whether the user can make and edit saved components. */
    canManage: boolean;
};

/** A page or layout using a saved component. */
export type SavedComponentUsage = {
    type: 'page' | 'layout';
    name: string;
    /** The screen the user can open it on, if there is one. */
    url: string | null;
};

export type PublishStatus = 'published' | 'scheduled' | 'expired' | 'draft';

export type PageMetadata = {
    title: string | null;
    description: string | null;
    keywords: string | null;
    canonical: string | null;
    og_title: string | null;
    og_description: string | null;
    og_type: string | null;
    og_url: string | null;
    og_image_file_id: number | null;
};

/** A page, as returned by `PageResource`. */
export type PageData = {
    id: number;
    template_id: number;
    layout_id: number;
    parent_id: number | null;
    name: string;
    slug: string;
    template?: { id: number; name: string };
    url: string | null;
    /** How far to indent the page under its parent in the tree. */
    depth: number;
    status: PublishStatus | null;
    status_label: string | null;
    is_enabled: boolean;
    published_at: string | null;
    expired_at: string | null;
    published_at_local: string | null;
    expired_at_local: string | null;
    children_count?: number;
    content?: ContentValues;
    metadata?: PageMetadata;
    actions?: any[];
};

/** A menu item (see backend `MenuItemData`), with `_key` added by the editor while dragging. */
export type MenuItem = {
    _key?: number;
    label: string;
    link_type: 'page' | 'url';
    page_id: number | null;
    url: string | null;
    target: '_self' | '_blank' | null;
    rel: string | null;
    custom_class: string | null;
    children: MenuItem[];
};

/** A menu, as returned by `MenuResource`. */
export type MenuData = {
    id: number;
    name: string;
    slug: string;
    items_count: number;
    menu_items: MenuItem[];
    actions?: any[];
};

/** A page a menu item can link to. */
export type MenuPageOption = {
    value: number;
    label: string;
    url: string | null;
};

/** Page view stats for the dashboard, from `PageViewAnalyticsQuery`. */
export type PageViewAnalyticsData = {
    range: string;
    totals: { views: number; visitors: number };
    /** Per day (YYYY-MM-DD), or per month (YYYY-MM) over 12 months. */
    series: Array<{ date: string; views: number; visitors: number }>;
    /** `name` is null once the page at that URL is gone. */
    top_pages: Array<{ url: string; name: string | null; views: number }>;
    top_referrers: Array<{ host: string; views: number }>;
};

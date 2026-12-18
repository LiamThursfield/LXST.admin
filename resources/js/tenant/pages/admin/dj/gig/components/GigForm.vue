<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import type { DropdownMenuItem } from '@nuxt/ui';
import {
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/GigController';
import { index as tagSetsIndex } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/TagSetController';
import type { EditorTab } from '@/components/EditorLayout.vue';
import { timezoneOptions } from '@/lib/timezone';
import FileField from '@/tenant/components/file-manager/FileField.vue';
import type {
    GigData,
    RequestDefaults,
    SelectItem,
    TagSetOption,
} from '@/types';

/**
 * Creates or edits a gig, on the editor layout: its Details, Website and Requests tabs hold the form, and
 * the gig's page can add tabs of its own (e.g. Sharing, Setlists) through `extraTabs` and a
 * `tab-{value}` slot for each.
 */
const props = withDefaults(
    defineProps<{
        gig?: GigData;
        defaultTimezone?: string;
        defaults: RequestDefaults;
        requestsModes: SelectItem[];
        /** The tag sets whose tags can be added in one go. */
        tagSets?: TagSetOption[];
        /** A new gig's tags, from the default tag set. */
        defaultTags?: string[];
        /** More tabs after Details, Website and Requests, each filled by its `tab-{value}` slot. */
        extraTabs?: EditorTab[];
    }>(),
    {
        gig: undefined,
        defaultTimezone: undefined,
        tagSets: () => [],
        defaultTags: () => [],
        extraTabs: () => [],
    },
);

defineSlots<{
    /** Badges beside the breadcrumbs, e.g. whether requests are open. */
    badges?(): unknown;
    /** Navbar actions before Save, e.g. Pin. */
    actions?(): unknown;
    /** Above every tab, e.g. a warning about overlapping gigs. */
    notice?(): unknown;
    [tab: `tab-${string}`]: (() => unknown) | undefined;
}>();

const { trans } = useTrans();

/**
 * Request settings are sent as null to follow the default. Select items
 * can't have an empty value, so the "Default" option uses a sentinel.
 */
const DEFAULT = 'default';
const overrides = props.gig?.request_settings ?? {};

const toChoice = (value: boolean | null | undefined) =>
    value === true ? 'yes' : value === false ? 'no' : DEFAULT;
const toNumber = (value: number | null | undefined) =>
    value === null || value === undefined ? '' : String(value);

const form = useForm({
    name: props.gig?.name ?? '',
    venue: props.gig?.venue ?? '',
    location: props.gig?.location ?? '',
    timezone: props.gig?.timezone ?? props.defaultTimezone ?? 'UTC',
    starts_at: props.gig?.starts_at_local ?? '',
    ends_at: props.gig?.ends_at_local ?? '',
    notes: props.gig?.notes ?? '',
    // Gigs made here are listed; those made from play history start hidden
    is_listed: props.gig?.is_listed ?? true,
    tags: [...(props.gig?.tags ?? props.defaultTags)],
    description: props.gig?.description ?? '',
    image_file_id: props.gig?.image_file_id ?? null,
    link_label: props.gig?.link_label ?? '',
    link_url: props.gig?.link_url ?? '',
    start_time_label: props.gig?.start_time_label ?? '',
    end_time_label: props.gig?.end_time_label ?? '',
    request_settings: {
        requests_mode: overrides.requests_mode ?? DEFAULT,
        requests_open_minutes_before: toNumber(
            overrides.requests_open_minutes_before,
        ),
        max_requests_per_visitor: toNumber(overrides.max_requests_per_visitor),
        max_pending_requests: toNumber(overrides.max_pending_requests),
        tracklist_per_page: toNumber(overrides.tracklist_per_page),
        tracklist_delay_minutes: toNumber(overrides.tracklist_delay_minutes),
        allow_custom_requests: toChoice(overrides.allow_custom_requests),
        show_public_list: toChoice(overrides.show_public_list),
        allow_upvotes: toChoice(overrides.allow_upvotes),
        show_pass_labels: toChoice(overrides.show_pass_labels),
        require_captcha: toChoice(overrides.require_captcha),
        show_tracklist: toChoice(overrides.show_tracklist),
    },
});

const timezones = computed(() =>
    timezoneOptions(form.timezone).map((zone) => ({
        value: zone,
        label: zone,
    })),
);

const yesNo = (value: boolean) =>
    value ? trans('dj.request_settings.yes') : trans('dj.request_settings.no');
const limit = (value: number) =>
    value === 0 ? trans('dj.request_settings.no_limit') : String(value);
const withDefault = (label: string) =>
    trans('dj.request_settings.default', { value: label });

const modeItems = computed(() => [
    { value: DEFAULT, label: withDefault(props.defaults.requests_mode_label) },
    ...props.requestsModes.map((mode) => ({
        value: String(mode.value),
        label: mode.label,
    })),
]);

const choiceItems = (defaultValue: boolean) => [
    { value: DEFAULT, label: withDefault(yesNo(defaultValue)) },
    { value: 'yes', label: trans('dj.request_settings.yes') },
    { value: 'no', label: trans('dj.request_settings.no') },
];

const toggles = [
    'allow_custom_requests',
    'show_public_list',
    'allow_upvotes',
    'show_pass_labels',
    'require_captcha',
    'show_tracklist',
] as const;

const tracklistNumbers = [
    'tracklist_per_page',
    'tracklist_delay_minutes',
] as const;

const scheduled = computed(
    () =>
        form.request_settings.requests_mode === 'scheduled' ||
        (form.request_settings.requests_mode === DEFAULT &&
            props.defaults.requests_mode === 'scheduled'),
);

/** Adds a tag set's tags, leaving out ones the gig already has (in any case). */
function addTags(tags: string[]) {
    const have = new Set(form.tags.map((tag) => tag.toLowerCase()));

    form.tags = [
        ...form.tags,
        ...tags.filter((tag) => !have.has(tag.toLowerCase())),
    ];
}

const tagSetItems = computed<DropdownMenuItem[][]>(() => [
    props.tagSets.map((set) => ({
        label: set.name,
        description: set.tags.join(', '),
        onSelect: () => addTags(set.tags),
    })),
    [
        {
            label: trans('dj.gigs.fields.manage_tag_sets'),
            icon: 'i-lucide-settings-2',
            to: tagSetsIndex.url(),
        },
    ],
]);

const timeLabelPlaceholder = (value: string | null) =>
    value ? trans('dj.gigs.fields.time_label_default', { value }) : undefined;

function errorCount(matches: (key: string) => boolean): number {
    return Object.keys(form.errors).filter(matches).length;
}

/** The fields on the Website tab. */
const websiteFields = [
    'is_listed',
    'tags',
    'description',
    'image_file_id',
    'link_label',
    'link_url',
    'start_time_label',
    'end_time_label',
];
const isWebsiteField = (key: string) =>
    websiteFields.includes(key.split('.')[0]);

const tabs = computed<EditorTab[]>(() => [
    {
        value: 'details',
        label: trans('dj.gigs.sections.details'),
        errorCount: errorCount(
            (key) =>
                !key.startsWith('request_settings') && !isWebsiteField(key),
        ),
    },
    {
        value: 'website',
        label: trans('dj.gigs.sections.website'),
        errorCount: errorCount(isWebsiteField),
    },
    {
        value: 'requests',
        label: trans('dj.gigs.sections.requests'),
        errorCount: errorCount((key) => key.startsWith('request_settings')),
    },
    ...props.extraTabs,
]);

const tab = ref('details');

const title = computed(() => props.gig?.name ?? trans('dj.gigs.create'));

const breadcrumbs = computed(() => [
    { label: trans('dj.gigs.title'), to: index.url() },
    { label: props.gig?.name ?? trans('dj.gigs.create') },
]);

function onSubmit() {
    const choice = (value: string) =>
        value === 'yes' ? true : value === 'no' ? false : null;
    const number = (value: string) => (value === '' ? null : Number(value));

    form.transform((data) => ({
        ...data,
        request_settings: {
            requests_mode:
                data.request_settings.requests_mode === DEFAULT
                    ? null
                    : data.request_settings.requests_mode,
            requests_open_minutes_before: number(
                data.request_settings.requests_open_minutes_before,
            ),
            max_requests_per_visitor: number(
                data.request_settings.max_requests_per_visitor,
            ),
            max_pending_requests: number(
                data.request_settings.max_pending_requests,
            ),
            tracklist_per_page: number(
                data.request_settings.tracklist_per_page,
            ),
            tracklist_delay_minutes: number(
                data.request_settings.tracklist_delay_minutes,
            ),
            allow_custom_requests: choice(
                data.request_settings.allow_custom_requests,
            ),
            show_public_list: choice(data.request_settings.show_public_list),
            allow_upvotes: choice(data.request_settings.allow_upvotes),
            show_pass_labels: choice(data.request_settings.show_pass_labels),
            require_captcha: choice(data.request_settings.require_captcha),
            show_tracklist: choice(data.request_settings.show_tracklist),
        },
    })).submit(props.gig ? update(props.gig.id) : store(), {
        preserveScroll: true,
        // Show the first tab with errors, unless the current tab has some
        onError: () => {
            const withErrors = tabs.value.filter((item) => item.errorCount);

            if (
                withErrors.length &&
                !withErrors.some((item) => item.value === tab.value)
            ) {
                tab.value = withErrors[0].value;
            }
        },
    });
}
</script>

<template>
    <EditorLayout
        v-model:tab="tab"
        :title="title"
        :breadcrumbs="breadcrumbs"
        :tabs="tabs"
        :is-dirty="form.isDirty"
        :processing="form.processing"
        :submit-label="gig ? undefined : trans('dj.gigs.create_submit')"
        narrow
        @submit="onSubmit"
    >
        <template v-if="$slots.badges" #badges>
            <slot name="badges" />
        </template>
        <template v-if="$slots.actions" #actions>
            <slot name="actions" />
        </template>

        <slot name="notice" />

        <UPageCard
            v-show="tab === 'details'"
            :title="trans('dj.gigs.sections.details')"
            variant="subtle"
        >
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <UFormField
                    :label="trans('dj.gigs.fields.name')"
                    :error="form.errors.name"
                    class="md:col-span-2"
                    required
                >
                    <UInput v-model="form.name" class="w-full" />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.venue')"
                    :error="form.errors.venue"
                >
                    <UInput v-model="form.venue" class="w-full" />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.location')"
                    :help="trans('dj.gigs.fields.location_help')"
                    :error="form.errors.location"
                >
                    <UInput v-model="form.location" class="w-full" />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.timezone')"
                    :help="trans('dj.gigs.fields.timezone_help')"
                    :error="form.errors.timezone"
                    class="md:col-span-2"
                    required
                >
                    <USelectMenu
                        v-model="form.timezone"
                        :items="timezones"
                        value-key="value"
                        class="w-full"
                    />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.starts_at')"
                    :error="form.errors.starts_at"
                    required
                >
                    <UInput
                        v-model="form.starts_at"
                        type="datetime-local"
                        class="w-full"
                    />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.ends_at')"
                    :error="form.errors.ends_at"
                    required
                >
                    <UInput
                        v-model="form.ends_at"
                        type="datetime-local"
                        class="w-full"
                    />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.notes')"
                    :help="trans('dj.gigs.fields.notes_help')"
                    :error="form.errors.notes"
                    class="md:col-span-2"
                >
                    <UTextarea v-model="form.notes" :rows="3" class="w-full" />
                </UFormField>
            </div>
        </UPageCard>

        <UPageCard
            v-show="tab === 'website'"
            :title="trans('dj.gigs.sections.website')"
            :description="trans('dj.gigs.sections.website_help')"
            variant="subtle"
        >
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <USwitch
                    v-model="form.is_listed"
                    :label="trans('dj.gigs.fields.is_listed')"
                    :description="trans('dj.gigs.fields.is_listed_help')"
                    class="md:col-span-2"
                />
                <UFormField
                    :label="trans('dj.gigs.fields.tags')"
                    :help="trans('dj.gigs.fields.tags_help')"
                    :error="
                        form.errors.tags ??
                        Object.entries(form.errors).find(([key]) =>
                            key.startsWith('tags.'),
                        )?.[1]
                    "
                    class="md:col-span-2"
                >
                    <div class="flex items-start gap-2">
                        <UInputTags v-model="form.tags" class="flex-1" />
                        <UDropdownMenu :items="tagSetItems">
                            <UButton
                                color="neutral"
                                variant="subtle"
                                icon="i-lucide-tags"
                                trailing-icon="i-lucide-chevron-down"
                                :label="trans('dj.gigs.fields.add_tag_set')"
                            />
                        </UDropdownMenu>
                    </div>
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.description')"
                    :error="form.errors.description"
                    class="md:col-span-2"
                >
                    <UTextarea
                        v-model="form.description"
                        :rows="4"
                        class="w-full"
                    />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.image')"
                    :help="trans('dj.gigs.fields.image_help')"
                    name="image_file_id"
                    :error="form.errors.image_file_id"
                    class="md:col-span-2"
                >
                    <FileField v-model="form.image_file_id" images-only />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.link_label')"
                    :help="trans('dj.gigs.fields.link_label_help')"
                    :error="form.errors.link_label"
                >
                    <UInput v-model="form.link_label" class="w-full" />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.link_url')"
                    :help="trans('dj.gigs.fields.link_url_help')"
                    :error="form.errors.link_url"
                >
                    <UInput
                        v-model="form.link_url"
                        type="url"
                        placeholder="https://"
                        class="w-full"
                    />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.start_time_label')"
                    :help="trans('dj.gigs.fields.time_label_help')"
                    :error="form.errors.start_time_label"
                >
                    <UInput
                        v-model="form.start_time_label"
                        :placeholder="
                            timeLabelPlaceholder(defaults.start_time_label)
                        "
                        class="w-full"
                    />
                </UFormField>
                <UFormField
                    :label="trans('dj.gigs.fields.end_time_label')"
                    :help="trans('dj.gigs.fields.time_label_help')"
                    :error="form.errors.end_time_label"
                >
                    <UInput
                        v-model="form.end_time_label"
                        :placeholder="
                            timeLabelPlaceholder(defaults.end_time_label)
                        "
                        class="w-full"
                    />
                </UFormField>
            </div>
        </UPageCard>

        <UPageCard
            v-show="tab === 'requests'"
            :title="trans('dj.gigs.sections.requests')"
            :description="trans('dj.gigs.sections.requests_help')"
            variant="subtle"
        >
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <UFormField
                    :label="trans('dj.request_settings.fields.requests_mode')"
                    :error="form.errors['request_settings.requests_mode']"
                >
                    <USelect
                        v-model="form.request_settings.requests_mode"
                        :items="modeItems"
                        class="w-full"
                    />
                </UFormField>
                <UFormField
                    v-if="scheduled"
                    :label="
                        trans(
                            'dj.request_settings.fields.requests_open_minutes_before',
                        )
                    "
                    :error="
                        form.errors[
                            'request_settings.requests_open_minutes_before'
                        ]
                    "
                >
                    <UInput
                        v-model="
                            form.request_settings.requests_open_minutes_before
                        "
                        type="number"
                        min="0"
                        class="w-full"
                        :placeholder="
                            withDefault(
                                String(defaults.requests_open_minutes_before),
                            )
                        "
                    />
                </UFormField>
                <UFormField
                    :label="
                        trans(
                            'dj.request_settings.fields.max_requests_per_visitor',
                        )
                    "
                    :help="
                        trans(
                            'dj.request_settings.fields.max_requests_per_visitor_help',
                        )
                    "
                    :error="
                        form.errors['request_settings.max_requests_per_visitor']
                    "
                >
                    <UInput
                        v-model="form.request_settings.max_requests_per_visitor"
                        type="number"
                        min="0"
                        class="w-full"
                        :placeholder="
                            withDefault(
                                limit(defaults.max_requests_per_visitor),
                            )
                        "
                    />
                </UFormField>
                <UFormField
                    :label="
                        trans('dj.request_settings.fields.max_pending_requests')
                    "
                    :help="
                        trans(
                            'dj.request_settings.fields.max_pending_requests_help',
                        )
                    "
                    :error="
                        form.errors['request_settings.max_pending_requests']
                    "
                >
                    <UInput
                        v-model="form.request_settings.max_pending_requests"
                        type="number"
                        min="0"
                        class="w-full"
                        :placeholder="
                            withDefault(limit(defaults.max_pending_requests))
                        "
                    />
                </UFormField>
                <UFormField
                    v-for="field in tracklistNumbers"
                    :key="field"
                    :label="trans(`dj.request_settings.fields.${field}`)"
                    :help="
                        field === 'tracklist_delay_minutes'
                            ? trans(
                                  'dj.request_settings.fields.tracklist_delay_minutes_help',
                              )
                            : undefined
                    "
                    :error="form.errors[`request_settings.${field}`]"
                >
                    <UInput
                        v-model="form.request_settings[field]"
                        type="number"
                        min="0"
                        class="w-full"
                        :placeholder="withDefault(String(defaults[field]))"
                    />
                </UFormField>
                <UFormField
                    v-for="toggle in toggles"
                    :key="toggle"
                    :label="trans(`dj.request_settings.fields.${toggle}`)"
                    :help="
                        toggle === 'require_captcha'
                            ? trans(
                                  'dj.request_settings.fields.require_captcha_help',
                              )
                            : undefined
                    "
                    :error="form.errors[`request_settings.${toggle}`]"
                >
                    <USelect
                        v-model="form.request_settings[toggle]"
                        :items="choiceItems(defaults[toggle])"
                        class="w-full"
                    />
                </UFormField>
            </div>
        </UPageCard>

        <div
            v-for="extra in extraTabs"
            v-show="tab === extra.value"
            :key="extra.value"
            class="flex flex-col gap-6"
        >
            <slot :name="`tab-${extra.value}`" />
        </div>
    </EditorLayout>
</template>

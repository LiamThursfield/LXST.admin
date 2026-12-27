<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { accept as acceptAiTags } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongAiTagController';
import { hide as hideSongs } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongBulkController';
import {
    cleanup,
    index,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongController';
import CanonicalBulkDeleteModal from '@/tenant/components/dj/CanonicalBulkDeleteModal.vue';
import LengthRangeInputs from '@/tenant/components/dj/LengthRangeInputs.vue';
import SongAiTagModal from '@/tenant/components/dj/SongAiTagModal.vue';
import SongBulkTagModal from '@/tenant/components/dj/SongBulkTagModal.vue';
import SongExportModal from '@/tenant/components/dj/SongExportModal.vue';
import SongTagBadges from '@/tenant/components/dj/SongTagBadges.vue';
import type {
    PlaylistLibraryData,
    SelectItem,
    SongData,
    SongRekordboxExportData,
    SongTagOptionsData,
} from '@/types';

type SongFilter = {
    search?: string;
    artist_id?: string;
    verified?: string;
    shared?: boolean | string;
    orphaned?: boolean | string;
    hidden?: boolean | string;
    key?: string;
    tags?: Array<string | number>;
    energy?: Array<string | number>;
    tag_source?: string;
    playlist?: string | number;
    bpm_min?: string | number;
    bpm_max?: string | number;
    duration_min?: string | number;
    duration_max?: string | number;
    ai_unchecked?: boolean | string;
    untagged?: boolean | string;
};

const props = defineProps<{
    filter: SongFilter;
    sort: string;
    columns: Array<{ accessorKey: string; header: string }>;
    songs: {
        data: SongData[];
        meta: {
            current_page: number;
            last_page: number;
            total: number;
            per_page: number;
        };
    };
    keys: SelectItem[];
    tagCategories: SongTagOptionsData[];
    tagSources: SelectItem[];
    playlistLibraries: PlaylistLibraryData[];
    artist: string | null;
    removableCount: number;
    uncheckedCount: number;
    aiTagDays: Array<{ date: string; tags_count: number }>;
    canManage: boolean;
    /** Only loaded by the export window. */
    rekordboxExports?: SongRekordboxExportData[];
}>();

const { trans, transChoice } = useTrans();

const isTrue = (value: unknown) =>
    value === true || value === '1' || value === 'true';

const sort = ref(props.sort);

const sortOptions = ['title', 'artist', 'bpm', 'library_tracks_count'].map(
    (value) => ({
        value,
        label: trans(`dj.songs.sorts.${value}`),
    }),
);

const verifiedItems = [
    { value: 'yes', label: trans('dj.songs.filters.verified_yes') },
    { value: 'no', label: trans('dj.songs.filters.verified_no') },
];

/** A tag to filter by, or its category's heading, which has no value. */
type TagItem = { type?: 'label'; label: string; value?: string };

/** Every tag but the energy levels, grouped by category. Hidden ones can still be on songs. */
const tagGroups = computed<TagItem[][]>(() =>
    props.tagCategories
        .filter((category) => !category.is_single && category.tags.length)
        .map((category) => [
            { type: 'label', label: category.label },
            ...category.tags.map((tag) => ({
                value: String(tag.id),
                label: tag.is_hidden
                    ? trans('dj.songs.filters.hidden_tag', { name: tag.name })
                    : tag.name,
            })),
        ]),
);

const tagItems = computed(() =>
    tagGroups.value
        .flat()
        .map(({ value, label }) => ({ value: value ?? null, label })),
);

const energyItems = ['1', '2', '3', '4', '5'].map((level) => ({
    value: level,
    label: level,
}));

/** A playlist to filter by, or its library's heading, which has no value. */
type PlaylistItem = {
    type?: 'label';
    label: string;
    description?: string;
    value?: string;
};

/** Playlists under their library, if more than one has any. Folders tell apart those of the same name. */
const playlistGroups = computed<PlaylistItem[][]>(() =>
    props.playlistLibraries.map((library) => [
        ...(props.playlistLibraries.length > 1
            ? [{ type: 'label' as const, label: library.name }]
            : []),
        ...library.playlists.map((playlist) => ({
            value: String(playlist.id),
            label: playlist.name,
            description: playlist.folders.join(' › ') || undefined,
        })),
    ]),
);

const playlistItems = computed(() =>
    playlistGroups.value.flat().map(({ value, label, description }) => ({
        value: value ?? null,
        label: description ? `${description} › ${label}` : label,
    })),
);

const showMoreFilters = ref(
    Boolean(
        props.filter.energy?.length ||
        props.filter.tag_source ||
        props.filter.playlist ||
        props.filter.bpm_min ||
        props.filter.bpm_max ||
        props.filter.duration_min ||
        props.filter.duration_max ||
        isTrue(props.filter.ai_unchecked) ||
        isTrue(props.filter.untagged),
    ),
);

const { filters, hasFilters, chips, remove, clear, goToPage } = useListFilters({
    url: () => index.url(),
    initial: {
        search: props.filter.search ?? '',
        artist_id: props.filter.artist_id ? String(props.filter.artist_id) : '',
        verified: props.filter.verified ?? '',
        key: props.filter.key ?? '',
        shared: isTrue(props.filter.shared),
        orphaned: isTrue(props.filter.orphaned),
        hidden: isTrue(props.filter.hidden),
        tags: (props.filter.tags ?? []).map(String),
        energy: (props.filter.energy ?? []).map(String),
        tag_source: props.filter.tag_source ?? '',
        playlist: props.filter.playlist ? String(props.filter.playlist) : '',
        bpm_min: props.filter.bpm_min ? String(props.filter.bpm_min) : '',
        bpm_max: props.filter.bpm_max ? String(props.filter.bpm_max) : '',
        duration_min: props.filter.duration_min
            ? String(props.filter.duration_min)
            : '',
        duration_max: props.filter.duration_max
            ? String(props.filter.duration_max)
            : '',
        ai_unchecked: isTrue(props.filter.ai_unchecked),
        untagged: isTrue(props.filter.untagged),
    },
    labels: {
        // Filtering by artist comes from the artist's page
        artist_id: {
            label: trans('dj.tracks.columns.artist'),
            format: () =>
                trans('dj.songs.filters.artist', {
                    name: props.artist ?? trans('dj.tracks.unknown_artist'),
                }),
        },
        verified: {
            label: trans('dj.songs.filters.verified'),
            items: verifiedItems,
        },
        key: { label: trans('dj.tracks.filters.key'), items: () => props.keys },
        shared: { label: trans('dj.songs.filters.shared') },
        orphaned: { label: trans('dj.songs.filters.orphaned') },
        hidden: { label: trans('dj.requests_visibility.filter') },
        tags: { label: trans('dj.songs.filters.tags'), items: tagItems },
        energy: { label: trans('dj.songs.filters.energy'), items: energyItems },
        tag_source: {
            label: trans('dj.songs.filters.tag_source'),
            items: () => props.tagSources,
        },
        playlist: {
            label: trans('dj.songs.filters.playlist'),
            items: playlistItems,
        },
        bpm_min: { label: trans('dj.songs.filters.bpm_min') },
        bpm_max: { label: trans('dj.songs.filters.bpm_max') },
        duration_min: {
            label: trans('dj.length_range.min'),
            format: (minutes) =>
                trans('dj.length_range.min_chip', {
                    minutes: String(minutes),
                }),
        },
        duration_max: {
            label: trans('dj.length_range.max'),
            format: (minutes) =>
                trans('dj.length_range.max_chip', {
                    minutes: String(minutes),
                }),
        },
        ai_unchecked: { label: trans('dj.songs.filters.ai_unchecked') },
        untagged: { label: trans('dj.songs.filters.untagged') },
    },
    extra: () => ({ sort: sort.value }),
});

// Songs ticked on this page, for tagging them together
const selected = ref<Array<string | number>>([]);
const tagOpen = ref(false);
const tagMode = ref<'add' | 'remove'>('add');

/** The songs being tagged. Kept apart from the ticks, which clear before the modal has closed. */
const tagging = ref<SongData[]>([]);

function openTagging(mode: 'add' | 'remove') {
    tagging.value = props.songs.data.filter((song) =>
        selected.value.includes(song.id),
    );
    tagMode.value = mode;
    tagOpen.value = true;
}

function bulkHide(hidden: boolean) {
    router.post(
        hideSongs.url(),
        { song_ids: selected.value.map(Number), hidden },
        { preserveScroll: true, onSuccess: () => (selected.value = []) },
    );
}

const deleteOpen = ref(false);
/** The songs being deleted. Kept apart from the ticks, as for tagging. */
const deletingIds = ref<number[]>([]);

function openDelete() {
    deletingIds.value = selected.value.map(Number);
    deleteOpen.value = true;
}

/** Goes back to the last page with songs on it, if every song on this one was deleted. */
async function afterDelete() {
    selected.value = [];
    await nextTick();

    const { current_page: page, last_page: lastPage } = props.songs.meta;

    if (page > lastPage) {
        goToPage(lastPage);
    }
}

/** The ticked songs with AI tags to check. */
const uncheckedIds = computed(() =>
    props.songs.data
        .filter(
            (song) =>
                selected.value.includes(song.id) &&
                song.tags.some((tag) => tag.needs_review),
        )
        .map((song) => song.id),
);

const aiOpen = ref(false);
const aiMode = ref<'reject' | 'undo'>('undo');
/** The songs being changed, or null for every song. Kept apart from the ticks, as for tagging. */
const aiSongIds = ref<number[] | null>(null);

function openAi(mode: 'reject' | 'undo', songIds: number[] | null) {
    aiMode.value = mode;
    aiSongIds.value = songIds;
    aiOpen.value = true;
}

const aiItems = computed(() => [
    {
        label: trans('dj.songs.ai.accept'),
        icon: 'i-lucide-check',
        onSelect: () =>
            router.post(
                acceptAiTags.url(),
                { song_ids: uncheckedIds.value },
                {
                    preserveScroll: true,
                    onSuccess: () => (selected.value = []),
                },
            ),
    },
    {
        label: trans('dj.songs.ai.reject'),
        icon: 'i-lucide-x',
        onSelect: () => openAi('reject', uncheckedIds.value),
    },
    {
        label: trans('dj.songs.ai.undo'),
        icon: 'i-lucide-undo-2',
        onSelect: () => openAi('undo', uncheckedIds.value),
    },
]);

const exportOpen = ref(false);

/** The tags or playlist the list is filtered by, as a name for exporting it as a playlist. */
const exportName = computed(() => {
    const tagIds = (props.filter.tags ?? []).map(Number);
    const tags = props.tagCategories
        .flatMap((category) => category.tags)
        .filter((tag) => tagIds.includes(tag.id));

    return tags.length
        ? tags.map((tag) => tag.name).join(', ')
        : props.playlistLibraries
              .flatMap((library) => library.playlists)
              .find((playlist) => playlist.id === Number(props.filter.playlist))
              ?.name;
});

const cleanupOpen = ref(false);
const cleaning = ref(false);

function runCleanup() {
    router.post(
        cleanup.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (cleaning.value = true),
            onFinish: () => {
                cleaning.value = false;
                cleanupOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <ListLayout
        v-model:search="filters.search"
        v-model:selected="selected"
        v-model:more-open="showMoreFilters"
        :title="trans('dj.songs.title')"
        :columns="columns"
        link-column="title"
        :rows="songs.data"
        :pagination="songs.meta"
        :search-placeholder="trans('dj.songs.search')"
        :chips="chips"
        :has-filters="hasFilters"
        :selectable="canManage"
        :empty-title="trans('dj.songs.empty')"
        v-model:sort="sort"
        :sort-options="sortOptions"
        @remove-filter="remove"
        @clear-filters="clear"
        @page="goToPage"
    >
        <template #actions>
            <UButton
                color="neutral"
                variant="outline"
                icon="i-lucide-download"
                :label="trans('dj.songs.export.action')"
                @click="exportOpen = true"
            />
        </template>

        <template #notice>
            <p class="text-muted text-sm">
                {{ trans('dj.songs.description') }}
            </p>

            <UAlert
                v-if="removableCount"
                color="warning"
                variant="subtle"
                icon="i-lucide-unlink"
                :description="
                    trans('dj.songs.removable_notice', {
                        count: removableCount,
                    })
                "
                :actions="
                    canManage
                        ? [
                              {
                                  label: trans('dj.songs.cleanup'),
                                  color: 'warning',
                                  variant: 'outline',
                                  onClick: () => (cleanupOpen = true),
                              },
                          ]
                        : []
                "
            />

            <UAlert
                v-if="uncheckedCount"
                color="primary"
                variant="subtle"
                icon="i-lucide-sparkles"
                :description="
                    transChoice('dj.songs.ai.notice', uncheckedCount, {
                        count: uncheckedCount,
                    })
                "
                :actions="[
                    ...(filters.ai_unchecked
                        ? []
                        : [
                              {
                                  label: trans('dj.songs.ai.show'),
                                  variant: 'outline' as const,
                                  onClick: () => {
                                      filters.ai_unchecked = true;
                                  },
                              },
                          ]),
                    ...(canManage
                        ? [
                              {
                                  label: trans('dj.songs.ai.undo'),
                                  color: 'neutral' as const,
                                  variant: 'outline' as const,
                                  onClick: () => openAi('undo', null),
                              },
                          ]
                        : []),
                ]"
            />
        </template>

        <template #filters>
            <USelectMenu
                v-model="filters.tags"
                class="w-full sm:w-44"
                :items="tagGroups"
                value-key="value"
                multiple
                :placeholder="trans('dj.songs.filters.tags')"
                :aria-label="trans('dj.songs.filters.tags')"
                :search-input="{ placeholder: trans('dj.songs.tags.search') }"
            >
                <template #empty>
                    {{ trans('dj.songs.tags.no_results') }}
                </template>
            </USelectMenu>
            <USelect
                v-model="filters.key"
                class="w-full sm:w-36"
                :items="keys"
                :placeholder="trans('dj.tracks.filters.key')"
            />
            <USelect
                v-model="filters.verified"
                class="w-full sm:w-40"
                :items="verifiedItems"
                :placeholder="trans('dj.songs.filters.verified')"
            />
            <ListFilterToggle
                v-model="filters.shared"
                :label="trans('dj.songs.filters.shared')"
            />
            <ListFilterToggle
                v-model="filters.orphaned"
                :label="trans('dj.songs.filters.orphaned')"
            />
            <ListFilterToggle
                v-model="filters.hidden"
                :label="trans('dj.requests_visibility.filter')"
            />
        </template>

        <template #more-filters>
            <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                <USelectMenu
                    v-if="playlistLibraries.length"
                    v-model="filters.playlist"
                    class="w-full sm:w-56"
                    :items="playlistGroups"
                    value-key="value"
                    :filter-fields="['label', 'description']"
                    :content="{ align: 'start' }"
                    :ui="{
                        content: 'min-w-72 sm:min-w-96',
                        itemDescription: 'whitespace-normal',
                    }"
                    :placeholder="trans('dj.songs.filters.playlist')"
                    :aria-label="trans('dj.songs.filters.playlist')"
                    :search-input="{
                        placeholder: trans('dj.songs.filters.playlist_search'),
                    }"
                >
                    <template #empty>
                        {{ trans('dj.songs.filters.playlist_none') }}
                    </template>
                </USelectMenu>
                <div class="flex items-center gap-2">
                    <UInput
                        v-model="filters.bpm_min"
                        class="w-full sm:w-28"
                        type="number"
                        min="0"
                        :placeholder="trans('dj.songs.filters.bpm_min')"
                        :aria-label="trans('dj.songs.filters.bpm_min')"
                    />
                    <UInput
                        v-model="filters.bpm_max"
                        class="w-full sm:w-28"
                        type="number"
                        min="0"
                        :placeholder="trans('dj.songs.filters.bpm_max')"
                        :aria-label="trans('dj.songs.filters.bpm_max')"
                    />
                </div>
                <LengthRangeInputs
                    v-model:min="filters.duration_min"
                    v-model:max="filters.duration_max"
                    show-unit
                />
                <USelect
                    v-model="filters.energy"
                    class="w-full sm:w-36"
                    :items="energyItems"
                    multiple
                    :placeholder="trans('dj.songs.filters.energy')"
                    :aria-label="trans('dj.songs.filters.energy')"
                />
                <USelect
                    v-model="filters.tag_source"
                    class="w-full sm:w-40"
                    :items="tagSources"
                    :placeholder="trans('dj.songs.filters.tag_source')"
                    :aria-label="trans('dj.songs.filters.tag_source')"
                />
                <ListFilterToggle
                    v-model="filters.ai_unchecked"
                    :label="trans('dj.songs.filters.ai_unchecked')"
                />
                <ListFilterToggle
                    v-model="filters.untagged"
                    :label="trans('dj.songs.filters.untagged')"
                />
            </div>
        </template>

        <template #bulk-actions>
            <UButton
                size="sm"
                icon="i-lucide-tag"
                :label="trans('dj.songs.bulk.add')"
                @click="openTagging('add')"
            />
            <UButton
                size="sm"
                color="neutral"
                variant="outline"
                icon="i-lucide-x"
                :label="trans('dj.songs.bulk.remove')"
                @click="openTagging('remove')"
            />
            <UDropdownMenu v-if="uncheckedIds.length" :items="aiItems">
                <UButton
                    size="sm"
                    color="neutral"
                    variant="outline"
                    icon="i-lucide-sparkles"
                    trailing-icon="i-lucide-chevron-down"
                    :label="trans('dj.songs.ai.title')"
                />
            </UDropdownMenu>
            <UButton
                size="sm"
                color="neutral"
                variant="outline"
                icon="i-lucide-eye-off"
                :label="trans('dj.requests_visibility.hide')"
                @click="bulkHide(true)"
            />
            <UButton
                size="sm"
                color="neutral"
                variant="outline"
                icon="i-lucide-eye"
                :label="trans('dj.requests_visibility.show')"
                @click="bulkHide(false)"
            />
            <UButton
                size="sm"
                color="error"
                variant="outline"
                icon="i-lucide-trash"
                :label="trans('common.actions.delete')"
                @click="openDelete"
            />
        </template>

        <template #title-cell="{ row }">
            <div class="flex min-w-48 flex-col">
                <span class="flex items-center gap-1">
                    <Link
                        :href="row.original.url"
                        class="text-highlighted font-medium hover:underline"
                    >
                        {{ row.original.title }}
                    </Link>
                    <UIcon
                        v-if="row.original.is_verified"
                        name="i-lucide-badge-check"
                        class="text-success size-4"
                        :aria-label="trans('dj.matching.verified')"
                    />
                </span>
                <span class="text-muted text-xs">
                    {{
                        row.original.artist?.name ??
                        trans('dj.tracks.unknown_artist')
                    }}
                    <UBadge
                        v-if="
                            row.original.is_hidden_from_requests ||
                            row.original.is_artist_hidden_from_requests
                        "
                        color="neutral"
                        variant="subtle"
                        size="sm"
                        icon="i-lucide-eye-off"
                    >
                        {{
                            row.original.is_hidden_from_requests
                                ? trans('dj.requests_visibility.hidden')
                                : trans(
                                      'dj.requests_visibility.hidden_with_artist',
                                  )
                        }}
                    </UBadge>
                </span>
            </div>
        </template>

        <template #bpm-cell="{ row }">{{ row.original.bpm ?? '' }}</template>

        <template #key-cell="{ row }">
            <UBadge v-if="row.original.key" color="neutral" variant="subtle">
                {{ row.original.key.camelot }}
            </UBadge>
        </template>

        <template #tags-cell="{ row }">
            <SongTagBadges :tags="row.original.tags" />
        </template>

        <template #library_tracks_count-cell="{ row }">
            <span>{{ row.original.library_tracks_count }}</span>
            <span
                v-if="row.original.libraries_count > 1"
                class="text-muted text-xs"
            >
                ·
                {{
                    trans('dj.songs.in_libraries', {
                        count: row.original.libraries_count,
                    })
                }}
            </span>
        </template>

        <SongBulkTagModal
            v-model:open="tagOpen"
            :mode="tagMode"
            :songs="tagging"
            :categories="tagCategories"
            @saved="selected = []"
        />

        <CanonicalBulkDeleteModal
            v-model:open="deleteOpen"
            record="song"
            :ids="deletingIds"
            @deleted="afterDelete"
        />

        <SongAiTagModal
            v-model:open="aiOpen"
            :mode="aiMode"
            :song-ids="aiSongIds"
            :days="aiTagDays"
            @saved="selected = []"
        />

        <SongExportModal
            v-model:open="exportOpen"
            :filter="filter"
            :sort="props.sort"
            :suggested-name="exportName"
            :exports="rekordboxExports"
        />

        <UModal v-model:open="cleanupOpen" :title="trans('dj.songs.cleanup')">
            <template #body>
                <p class="text-sm">
                    {{ trans('dj.songs.confirm_cleanup') }}
                </p>
            </template>
            <template #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :label="trans('common.actions.cancel')"
                        @click="cleanupOpen = false"
                    />
                    <UButton
                        color="warning"
                        :loading="cleaning"
                        :label="trans('dj.songs.cleanup')"
                        @click="runCleanup"
                    />
                </div>
            </template>
        </UModal>
    </ListLayout>
</template>

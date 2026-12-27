<script setup lang="ts">
import { useForm, useHttp } from '@inertiajs/vue3';
import type { DropdownMenuItem } from '@nuxt/ui';
import { VueDraggable } from 'vue-draggable-plus';
import { search as searchSongs } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/CanonicalTrackController';
import { store as storeGuestPass } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/GuestPassController';
import { show as showBuilder } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistBuilderController';
import {
    destroy,
    duplicate,
    index,
    update,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistController';
import {
    reorder,
    store as addItem,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistItemController';
import GuestPassesCard from '@/tenant/components/dj/GuestPassesCard.vue';
import SetlistMixingRulesCard from '@/tenant/components/dj/SetlistMixingRulesCard.vue';
import SetlistRekordboxModal from '@/tenant/components/dj/SetlistRekordboxModal.vue';
import SetlistSong from '@/tenant/components/dj/SetlistSong.vue';
import SetlistTransition from '@/tenant/components/dj/SetlistTransition.vue';
import type {
    GuestPassData,
    MixingRulesData,
    RekordboxExportData,
    SelectItem,
    SetlistData,
    SetlistItemData,
    SetlistSongType,
    TransitionData,
} from '@/types';

const props = defineProps<{
    setlist: { data: SetlistData };
    items: { data: SetlistItemData[] };
    gigs: SelectItem[];
    visibilities: SelectItem[];
    types: SelectItem[];
    /** Between the running order's songs. */
    transitions: TransitionData[];
    mixingRules: MixingRulesData;
    keyRules: SelectItem[];
    /** One for each library that has any of its songs. */
    rekordboxExports: RekordboxExportData[];
    /** About how long the running order takes, in seconds. */
    playingTime: number;
    canManage: boolean;
    guestPasses?: { data: GuestPassData[] } | null;
}>();

const { trans } = useTrans();
const setlist = computed(() => props.setlist.data);

const typeOrder: SetlistSongType[] = ['must_play', 'maybe', 'do_not_play'];
// Songs in the order they're played; dragging changes it. Do not plays are kept apart.
const runningOrder = ref<SetlistItemData[]>([]);
const doNotPlay = computed(() =>
    props.items.data.filter((item) => item.type === 'do_not_play'),
);

watch(
    () => props.items.data,
    (items) => {
        runningOrder.value = items.filter(
            (item) => item.type !== 'do_not_play',
        );
    },
    { immediate: true },
);

const transitionsByItem = computed(
    () =>
        new Map(
            props.transitions.map((transition) => [
                transition.to_item_id,
                transition,
            ]),
        ),
);

/** The transition into a song, unless it has just been dragged and isn't rated in its new place yet. */
function transitionInto(index: number): TransitionData | null {
    const transition = transitionsByItem.value.get(
        runningOrder.value[index].id,
    );

    return transition?.from_item_id === runningOrder.value[index - 1]?.id
        ? (transition ?? null)
        : null;
}

function saveOrder() {
    router.put(
        reorder.url(setlist.value.id),
        {
            item_ids: [...runningOrder.value, ...doNotPlay.value].map(
                (item) => item.id,
            ),
        },
        { preserveScroll: true, preserveState: true },
    );
}

// The setlist's details
const details = useForm({
    name: setlist.value.name,
    gig_id: setlist.value.gig?.id ?? null,
    visibility: setlist.value.visibility,
    description: setlist.value.description ?? '',
});

const detailsOpen = ref(false);

function openDetails() {
    details.defaults({
        name: setlist.value.name,
        gig_id: setlist.value.gig?.id ?? null,
        visibility: setlist.value.visibility,
        description: setlist.value.description ?? '',
    });
    details.reset();
    details.clearErrors();
    detailsOpen.value = true;
}

function saveDetails() {
    details.submit(update(setlist.value.id), {
        preserveScroll: true,
        onSuccess: () => (detailsOpen.value = false),
    });
}

// Adding a song from the library, or a custom one
const mode = ref<'library' | 'custom'>('library');
const songSearch = ref('');
const songResults = ref<
    Array<{ id: number; title: string; artist: string | null }>
>([]);
const searcher = useHttp();
const addForm = useForm({
    canonical_track_id: null as number | null,
    custom_artist: '',
    custom_title: '',
    type: 'must_play' as SetlistSongType,
    note: '',
});

const findSongs = useDebounceFn(async () => {
    if (songSearch.value.trim() === '') {
        songResults.value = [];

        return;
    }

    try {
        const response = (await searcher.get(
            searchSongs.url({ query: { search: songSearch.value } }),
        )) as {
            data: Array<{ id: number; title: string; artist: string | null }>;
        };
        songResults.value = response.data;
    } catch {
        songResults.value = [];
    }
}, 250);

watch(songSearch, () => findSongs());

function add() {
    addForm
        .transform((data) =>
            mode.value === 'library'
                ? {
                      canonical_track_id: data.canonical_track_id,
                      type: data.type,
                      note: data.note || null,
                  }
                : {
                      custom_artist: data.custom_artist,
                      custom_title: data.custom_title || null,
                      type: data.type,
                      note: data.note || null,
                  },
        )
        .submit(addItem(setlist.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                addForm.reset(
                    'canonical_track_id',
                    'custom_artist',
                    'custom_title',
                    'note',
                );
                songSearch.value = '';
            },
        });
}

const modeItems = computed(() => [
    { value: 'library', label: trans('dj.setlists.from_library') },
    { value: 'custom', label: trans('dj.setlists.custom') },
]);

const canAdd = computed(() =>
    mode.value === 'library'
        ? addForm.canonical_track_id !== null
        : addForm.custom_artist.trim() !== '',
);

// Duplicating and deleting
const duplicateOpen = ref(false);
const duplicateForm = useForm({ name: '', gig_id: null as number | null });

function openDuplicate() {
    duplicateForm.name = trans('dj.setlists.copy_of', {
        name: setlist.value.name,
    });
    duplicateForm.gig_id = null;
    duplicateOpen.value = true;
}

function runDuplicate() {
    duplicateForm.submit(duplicate(setlist.value.id), {
        onSuccess: () => (duplicateOpen.value = false),
    });
}

const deleteOpen = ref(false);
const rekordboxOpen = ref(false);

const breadcrumbs = computed(() => [
    { label: trans('dj.setlists.title'), to: index.url() },
    { label: setlist.value.name },
]);

const setLength = computed(() => {
    const minutes = Math.max(1, Math.round(props.playingTime / 60));

    return minutes < 60
        ? trans('dj.setlists.length_minutes', { minutes })
        : trans('dj.setlists.length_hours', {
              hours: Math.floor(minutes / 60),
              minutes: minutes % 60,
          });
});

const facts = computed(() => [
    {
        label: trans('dj.setlists.fields.gig'),
        value: setlist.value.gig?.name ?? trans('dj.setlists.no_gig'),
        href: setlist.value.gig?.url,
    },
    {
        label: trans('dj.setlists.fields.visibility'),
        value: setlist.value.visibility_label,
    },
    ...(runningOrder.value.length
        ? [
              {
                  label: trans('dj.setlists.length'),
                  value: setLength.value,
              },
          ]
        : []),
    ...typeOrder.map((type) => ({
        label: props.types.find((item) => item.value === type)?.label ?? type,
        value: setlist.value.counts[type],
    })),
]);

const menu = computed<DropdownMenuItem[][]>(() =>
    props.canManage
        ? [
              [
                  {
                      label: trans('dj.setlists.duplicate'),
                      icon: 'i-lucide-copy',
                      onSelect: openDuplicate,
                  },
              ],
              [
                  {
                      label: trans('common.actions.delete'),
                      icon: 'i-lucide-trash',
                      color: 'error',
                      onSelect: () => (deleteOpen.value = true),
                  },
              ],
          ]
        : [],
);

const gigItems = computed(() => [
    { value: null, label: trans('dj.setlists.no_gig') },
    ...props.gigs,
]);
</script>

<template>
    <RecordLayout
        :title="setlist.name"
        :breadcrumbs="breadcrumbs"
        :subtitle="setlist.gig?.name"
        :menu="menu"
        :editable="canManage"
        @edit="openDetails"
    >
        <template #badges>
            <UBadge color="neutral" variant="subtle">
                {{ setlist.visibility_label }}
            </UBadge>
        </template>

        <template v-if="canManage || rekordboxExports.length" #actions>
            <UButton
                v-if="rekordboxExports.length"
                color="neutral"
                variant="outline"
                icon="i-lucide-download"
                :aria-label="trans('dj.setlists.rekordbox.action')"
                @click="rekordboxOpen = true"
            >
                <span class="hidden sm:inline">
                    {{ trans('dj.setlists.rekordbox.action') }}
                </span>
            </UButton>
            <UButton
                v-if="canManage"
                as="Link"
                :href="showBuilder.url({ query: { setlist: setlist.id } })"
                color="neutral"
                variant="outline"
                icon="i-lucide-wand-sparkles"
                :aria-label="trans('dj.setlists.builder.build_from')"
            >
                <span class="hidden sm:inline">
                    {{ trans('dj.setlists.builder.build_from') }}
                </span>
            </UButton>
        </template>

        <UPageCard
            v-if="canManage"
            :title="trans('dj.setlists.add_song')"
            variant="subtle"
        >
            <form class="flex flex-col gap-4" @submit.prevent="add">
                <URadioGroup
                    v-model="mode"
                    :items="modeItems"
                    orientation="horizontal"
                />

                <template v-if="mode === 'library'">
                    <UInput
                        v-model="songSearch"
                        icon="i-lucide-search"
                        class="w-full"
                        :loading="searcher.processing"
                        :placeholder="trans('dj.setlists.search_songs')"
                    />
                    <ul
                        v-if="songSearch"
                        class="flex max-h-56 flex-col gap-1 overflow-y-auto"
                    >
                        <li v-for="song in songResults" :key="song.id">
                            <button
                                type="button"
                                class="hover:bg-elevated flex w-full flex-col rounded-md px-3 py-2 text-start"
                                :class="{
                                    'bg-elevated ring-primary ring-1 ring-inset':
                                        addForm.canonical_track_id === song.id,
                                }"
                                @click="addForm.canonical_track_id = song.id"
                            >
                                <span
                                    class="text-highlighted text-sm font-medium"
                                    >{{ song.title }}</span
                                >
                                <span
                                    v-if="song.artist"
                                    class="text-muted text-xs"
                                    >{{ song.artist }}</span
                                >
                            </button>
                        </li>
                        <li
                            v-if="!songResults.length && !searcher.processing"
                            class="text-muted px-3 py-2 text-sm"
                        >
                            {{ trans('dj.setlists.no_results') }}
                        </li>
                    </ul>
                    <p
                        v-if="addForm.errors.canonical_track_id"
                        class="text-error text-sm"
                    >
                        {{ addForm.errors.canonical_track_id }}
                    </p>
                </template>

                <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <UFormField
                        :label="trans('dj.setlists.fields.custom_artist')"
                        :error="addForm.errors.custom_artist"
                        required
                    >
                        <UInput
                            v-model="addForm.custom_artist"
                            class="w-full"
                        />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.setlists.fields.custom_title')"
                        :error="addForm.errors.custom_title"
                    >
                        <UInput v-model="addForm.custom_title" class="w-full" />
                    </UFormField>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <UFormField
                        :label="trans('dj.setlists.fields.type')"
                        :error="addForm.errors.type"
                    >
                        <USelect
                            v-model="addForm.type"
                            :items="types"
                            class="w-full"
                        />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.setlists.fields.note')"
                        :error="addForm.errors.note"
                        class="sm:col-span-2"
                    >
                        <UInput
                            v-model="addForm.note"
                            class="w-full"
                            :placeholder="
                                trans('dj.setlists.fields.note_placeholder')
                            "
                        />
                    </UFormField>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <UButton
                        as="Link"
                        :href="
                            showBuilder.url({
                                query: {
                                    setlist: setlist.id,
                                    type: 'song_by_song',
                                },
                            })
                        "
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-list-plus"
                        :label="trans('dj.setlists.builder.suggest')"
                    />
                    <UButton
                        type="submit"
                        icon="i-lucide-plus"
                        class="ms-auto"
                        :disabled="!canAdd"
                        :loading="addForm.processing"
                        :label="trans('dj.setlists.add')"
                    />
                </div>
            </form>
        </UPageCard>

        <UPageCard
            :title="trans('dj.setlists.running_order')"
            :description="
                canManage ? trans('dj.setlists.running_order_help') : undefined
            "
            variant="subtle"
        >
            <p v-if="!runningOrder.length" class="text-muted text-sm">
                {{ trans('dj.setlists.no_songs') }}
            </p>

            <VueDraggable
                v-model="runningOrder"
                handle=".drag-handle"
                :disabled="!canManage"
                class="flex flex-col"
                @end="saveOrder"
            >
                <div v-for="(item, index) in runningOrder" :key="item.id">
                    <SetlistTransition
                        v-if="transitionInto(index)"
                        :transition="transitionInto(index)!"
                        :rates-keys="mixingRules.key_rule !== 'off'"
                    />
                    <SetlistSong
                        :setlist-id="setlist.id"
                        :item="item"
                        :types="types"
                        :can-manage="canManage"
                    >
                        <template #leading>
                            <UIcon
                                v-if="canManage"
                                name="i-lucide-grip-vertical"
                                class="drag-handle text-muted mt-1 size-4 shrink-0 cursor-grab"
                                :aria-label="trans('dj.setlists.drag')"
                            />
                            <span
                                class="text-muted w-5 shrink-0 text-end text-sm tabular-nums leading-6"
                                >{{ index + 1 }}</span
                            >
                        </template>
                    </SetlistSong>
                </div>
            </VueDraggable>
        </UPageCard>

        <UPageCard
            v-if="doNotPlay.length"
            :title="trans('dj.setlists.do_not_play')"
            :description="trans('dj.setlists.do_not_play_help')"
            variant="subtle"
        >
            <div class="divide-default flex flex-col divide-y">
                <SetlistSong
                    v-for="item in doNotPlay"
                    :key="item.id"
                    :setlist-id="setlist.id"
                    :item="item"
                    :types="types"
                    :can-manage="canManage"
                />
            </div>
        </UPageCard>

        <template #sidebar>
            <RecordFacts :title="trans('dj.setlists.details')" :facts="facts">
                <p
                    v-if="setlist.description"
                    class="border-default mt-3 whitespace-pre-line border-t pt-3 text-sm"
                >
                    {{ setlist.description }}
                </p>
            </RecordFacts>

            <SetlistMixingRulesCard
                :setlist-id="setlist.id"
                :rules="mixingRules"
                :key-rules="keyRules"
                :can-manage="canManage"
            />

            <GuestPassesCard
                v-if="guestPasses"
                :passes="guestPasses.data"
                :title="trans('dj.guest_passes.title')"
                :description="trans('dj.guest_passes.setlist_help')"
                :store-url="storeGuestPass.url(setlist.id)"
            />
        </template>

        <SetlistRekordboxModal
            v-model:open="rekordboxOpen"
            :setlist-id="setlist.id"
            :exports="rekordboxExports"
        />

        <UModal
            v-model:open="detailsOpen"
            :title="trans('dj.setlists.edit_details')"
        >
            <template #body>
                <form
                    id="setlist-details"
                    class="flex flex-col gap-4"
                    @submit.prevent="saveDetails"
                >
                    <UFormField
                        :label="trans('dj.setlists.fields.name')"
                        :error="details.errors.name"
                        required
                    >
                        <UInput v-model="details.name" class="w-full" />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.setlists.fields.gig')"
                        :error="details.errors.gig_id"
                    >
                        <USelectMenu
                            v-model="details.gig_id"
                            :items="gigItems"
                            value-key="value"
                            class="w-full"
                        />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.setlists.fields.visibility')"
                        :help="trans('dj.setlists.fields.visibility_help')"
                        :error="details.errors.visibility"
                    >
                        <USelect
                            v-model="details.visibility"
                            :items="visibilities"
                            class="w-full"
                        />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.setlists.fields.description')"
                        :error="details.errors.description"
                    >
                        <UTextarea
                            v-model="details.description"
                            :rows="3"
                            class="w-full"
                        />
                    </UFormField>
                </form>
            </template>
            <template #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :label="trans('common.actions.cancel')"
                        @click="detailsOpen = false"
                    />
                    <UButton
                        type="submit"
                        form="setlist-details"
                        :loading="details.processing"
                        :label="trans('dj.setlists.save')"
                    />
                </div>
            </template>
        </UModal>

        <UModal
            v-model:open="duplicateOpen"
            :title="trans('dj.setlists.duplicate_title')"
            :description="trans('dj.setlists.duplicate_help')"
        >
            <template #body>
                <form
                    id="setlist-duplicate"
                    class="flex flex-col gap-4"
                    @submit.prevent="runDuplicate"
                >
                    <UFormField
                        :label="trans('dj.setlists.fields.name')"
                        :error="duplicateForm.errors.name"
                        required
                    >
                        <UInput
                            v-model="duplicateForm.name"
                            class="w-full"
                            autofocus
                        />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.setlists.fields.gig')"
                        :error="duplicateForm.errors.gig_id"
                    >
                        <USelectMenu
                            v-model="duplicateForm.gig_id"
                            :items="gigItems"
                            value-key="value"
                            class="w-full"
                        />
                    </UFormField>
                </form>
            </template>
            <template #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :label="trans('common.actions.cancel')"
                        @click="duplicateOpen = false"
                    />
                    <UButton
                        type="submit"
                        form="setlist-duplicate"
                        :loading="duplicateForm.processing"
                        :label="trans('dj.setlists.duplicate')"
                    />
                </div>
            </template>
        </UModal>

        <UModal
            v-model:open="deleteOpen"
            :title="trans('common.actions.delete')"
        >
            <template #body>
                <p class="text-sm">
                    {{
                        trans('dj.setlists.confirm_delete', {
                            name: setlist.name,
                        })
                    }}
                </p>
            </template>
            <template #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :label="trans('common.actions.cancel')"
                        @click="deleteOpen = false"
                    />
                    <UButton
                        color="error"
                        :label="trans('common.actions.delete')"
                        @click="router.delete(destroy.url(setlist.id))"
                    />
                </div>
            </template>
        </UModal>
    </RecordLayout>
</template>

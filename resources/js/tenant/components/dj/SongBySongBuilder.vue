<script setup lang="ts">
// Imported explicitly, as the generated component types don't include them
import UDrawer from '@nuxt/ui/components/Drawer.vue';
import UTabs from '@nuxt/ui/components/Tabs.vue';
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core';
import type { SetSoFarData, SongSuggestionData } from '@/types';
import { clock } from './clock';
import NextSongCard from './NextSongCard.vue';
import SetSoFar from './SetSoFar.vue';
import SuggestionFiltersFooter from './SuggestionFiltersFooter.vue';
import SuggestionFiltersPanel from './SuggestionFiltersPanel.vue';

/**
 * Builds a set song by song: what to play next, and the set so far beside it. On smaller screens, the set
 * and the filters are in a drawer that slides up from a bar at the bottom. It can carry on a setlist, whose
 * own songs stay as they are.
 */
const props = defineProps<{
    set: SetSoFarData;
    /** The name of the setlist it carries on, if any. */
    setlist: string | null;
    suggestions: SongSuggestionData[];
    mixingCount: number;
    ratesKeys: boolean;
    loading: boolean;
    /** How long the set should be, in minutes or in songs. */
    minutes: number | null;
    songCount: number | null;
    maxSongs: number;
    /** Whether anything narrows down the suggestions. */
    isFiltered: boolean;
}>();

defineSlots<{
    /** The filters above the suggestions. */
    filters(): unknown;
    /** Every filter's fields, for a panel or the drawer. */
    'filter-fields'(): unknown;
}>();

const areFiltersOpen = defineModel<boolean>('filtersOpen', { required: true });

const emit = defineEmits<{
    add: [id: number];
    remove: [id: number];
    shuffle: [];
    clear: [];
    save: [];
}>();

const { trans, transChoice } = useTrans();
const toast = useToast();

const label = (key: string, values: Record<string, string | number> = {}) =>
    trans(`dj.setlists.builder.song_by_song.${key}`, values);

const isWide = useBreakpoints(breakpointsTailwind).greaterOrEqual('lg');

const isSetOpen = ref(false);

/** The drawer on smaller screens, for the set or the filters. */
const isDrawerOpen = computed({
    get: () => !isWide.value && (isSetOpen.value || areFiltersOpen.value),
    set: (isOpen) => {
        if (!isOpen) {
            isSetOpen.value = false;
            areFiltersOpen.value = false;
        }
    },
});

const tab = computed({
    get: () => (areFiltersOpen.value ? 'filters' : 'set'),
    set: (value) => {
        areFiltersOpen.value = value === 'filters';
        isSetOpen.value = value === 'set';
    },
});

const title = computed(
    () => props.setlist ?? trans('dj.setlists.builder.result.title'),
);

const tabs = computed(() => [
    { value: 'set', label: trans('dj.setlists.builder.result.title') },
    { value: 'filters', label: trans('dj.setlists.builder.filters.title') },
]);

const count = computed(() => props.set.songs.length);
const pickedCount = computed(
    () => props.set.songs.filter((song) => song.item_id === null).length,
);

const isFull = computed(() => pickedCount.value >= props.maxSongs);

const soFar = computed(() =>
    props.minutes === null
        ? label('so_far_songs', {
              count: count.value,
              target: props.songCount ?? 0,
              length: clock(props.set.length),
          })
        : transChoice(
              'dj.setlists.builder.song_by_song.so_far_time',
              count.value,
              {
                  count: count.value,
                  length: clock(props.set.length),
                  target: clock(props.minutes * 60),
              },
          ),
);

const percent = computed(() => {
    const done =
        props.minutes === null
            ? count.value / (props.songCount || 1)
            : props.set.length / (props.minutes * 60);

    return Math.min(100, Math.round(done * 100));
});

const setFields = computed(() => ({
    set: props.set,
    isSetlist: props.setlist !== null,
    ratesKeys: props.ratesKeys,
    loading: props.loading,
    percent: percent.value,
    isFull: isFull.value,
    canSave: pickedCount.value > 0,
}));

const reached = computed(() => {
    if (!count.value || props.set.is_short) {
        return null;
    }

    if (props.setlist && !pickedCount.value) {
        return label('already_reached', { name: props.setlist });
    }

    return props.minutes === null
        ? label('reached_songs', { target: props.songCount ?? 0 })
        : label('reached_time', {
              target: transChoice(
                  'dj.setlists.builder.length.minutes',
                  props.minutes,
                  { count: props.minutes },
              ),
          });
});

const nextCard = useTemplateRef<HTMLElement>('nextCard');

// The song picked goes from the suggestions, so the keyboard carries on from the new ones
watch(count, async () => {
    await nextTick();

    if (!isDrawerOpen.value) {
        nextCard.value?.focus({ preventScroll: true });
    }
});

function save() {
    isDrawerOpen.value = false;
    emit('save');
}

function add(song: { id: number; title: string }) {
    if (props.set.songs.some(({ id }) => id === song.id)) {
        toast.add({
            title: label('already_added', { title: song.title }),
            color: 'warning',
        });

        return;
    }

    emit('add', song.id);
}
</script>

<template>
    <div
        class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]"
    >
        <div ref="nextCard" tabindex="-1" class="min-w-0 outline-none">
            <NextSongCard
                :set="set"
                :suggestions="suggestions"
                :mixing-count="mixingCount"
                :rates-keys="ratesKeys"
                :loading="loading"
                :is-full="isFull"
                :reached="reached"
                :is-filtered="isFiltered"
                @add="add"
                @shuffle="$emit('shuffle')"
                @clear="$emit('clear')"
            >
                <template #filters><slot name="filters" /></template>
            </NextSongCard>
        </div>

        <template v-if="isWide">
            <section
                class="bg-elevated/50 ring-default sticky top-0 flex max-h-[calc(100dvh-12rem)] min-w-0 flex-col gap-4 rounded-lg p-6 ring"
                :aria-label="title"
            >
                <div>
                    <h2 class="text-highlighted font-semibold">{{ title }}</h2>
                    <p
                        class="text-muted text-sm tabular-nums"
                        aria-live="polite"
                    >
                        {{ soFar }}
                    </p>
                </div>
                <SetSoFar
                    v-bind="setFields"
                    @add="add"
                    @remove="(id) => $emit('remove', id)"
                    @save="save"
                />
            </section>

            <SuggestionFiltersPanel
                v-model:open="areFiltersOpen"
                @clear="$emit('clear')"
            >
                <slot name="filter-fields" />
            </SuggestionFiltersPanel>
        </template>

        <template v-else>
            <button
                type="button"
                class="bg-elevated ring-accented focus-visible:outline-primary sticky bottom-0 z-10 flex min-w-0 flex-col gap-2 rounded-lg px-4 py-3 text-left shadow-lg ring focus-visible:outline-2"
                aria-haspopup="dialog"
                @click="tab = 'set'"
            >
                <span class="flex w-full items-center gap-2">
                    <UIcon
                        name="i-lucide-chevron-up"
                        class="text-muted size-5 shrink-0"
                    />
                    <span class="text-highlighted truncate font-medium">
                        {{ title }}
                    </span>
                    <span
                        class="text-muted ml-auto shrink-0 text-sm tabular-nums"
                        aria-live="polite"
                    >
                        {{ soFar }}
                    </span>
                </span>
                <UProgress
                    :model-value="percent"
                    size="xs"
                    :color="set.is_short ? 'primary' : 'success'"
                    aria-hidden="true"
                />
            </button>

            <!-- Only the handle drags it, so its lists and fields can be scrolled and used -->
            <UDrawer
                v-model:open="isDrawerOpen"
                handle-only
                :title="
                    tab === 'set'
                        ? title
                        : trans('dj.setlists.builder.filters.title')
                "
                :description="
                    tab === 'set'
                        ? soFar
                        : trans('dj.setlists.builder.filters.help')
                "
                close
                :ui="{
                    container: 'h-[85dvh] overflow-hidden',
                    body: 'flex min-h-0 flex-col gap-4',
                }"
            >
                <template #body>
                    <UTabs
                        v-model="tab"
                        :items="tabs"
                        :content="false"
                        class="w-full shrink-0"
                    />
                    <SetSoFar
                        v-if="tab === 'set'"
                        class="flex-1"
                        v-bind="setFields"
                        @add="add"
                        @remove="(id) => $emit('remove', id)"
                        @save="save"
                    />
                    <template v-else>
                        <div
                            class="-mx-1 flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto px-1"
                        >
                            <slot name="filter-fields" />
                        </div>
                        <SuggestionFiltersFooter
                            @clear="$emit('clear')"
                            @done="isDrawerOpen = false"
                        />
                    </template>
                </template>
            </UDrawer>
        </template>
    </div>
</template>

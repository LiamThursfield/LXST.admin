<script setup lang="ts">
import { formatTime } from '@/lib/timezone';
import {
    useArtistRunItems,
    useArtistRunLimit,
} from '@/tenant/components/dj/artistRun';
import LiveSuggestionRow from '@/tenant/components/dj/LiveSuggestionRow.vue';
import SearchPicker from '@/tenant/components/dj/SearchPicker.vue';
import type { PickedRecord } from '@/tenant/components/dj/SearchPicker.vue';
import SetlistMixingRulesFields from '@/tenant/components/dj/SetlistMixingRulesFields.vue';
import SetlistPoolFields from '@/tenant/components/dj/SetlistPoolFields.vue';
import SuggestionFilterBar from '@/tenant/components/dj/SuggestionFilterBar.vue';
import {
    filterCount,
    withoutFilters,
} from '@/tenant/components/dj/suggestionFilters';
import SuggestionFiltersPanel from '@/tenant/components/dj/SuggestionFiltersPanel.vue';
import { useLiveSuggestions } from '@/tenant/composables/dj/useLiveSuggestions';
import type {
    LiveSuggestionSetup,
    MixingRulesData,
    MusicalKeyData,
    PlayingSongData,
    RequestQueueData,
    RequestQueueGig,
    SelectItem,
} from '@/types';

/**
 * What's playing at a gig and what could go next, for booth mode
 */
const props = defineProps<{
    gig: RequestQueueGig;
    playing: PlayingSongData | null;
    requests: RequestQueueData;
    setup: LiveSuggestionSetup;
    gigs: SelectItem[];
}>();

const { trans } = useTrans();

const label = (key: string, values: Record<string, string | number> = {}) =>
    trans(`dj.queue.live.${key}`, values);

const live = useLiveSuggestions(
    props.gig.id,
    () => props.playing,
    () => props.setup,
);

const isChoosing = ref(false);
const areFiltersOpen = ref(false);

const field = (key: string) => trans(`dj.setlists.builder.fields.${key}`);

const pool = computed({
    get: () => live.options.pool,
    set: (choices) => {
        live.options.pool = choices;
    },
});

const isFiltered = computed(
    () => pool.value.search.trim() !== '' || filterCount(pool.value) > 0,
);

function clearFilters() {
    pool.value = withoutFilters(pool.value);
}

useArtistRunLimit(
    () => live.options,
    () => props.setup.max_artist_run,
);

const artistRunItems = useArtistRunItems();
const countItems = computed(() =>
    props.setup.suggestion_counts.map((value) => ({
        value,
        label: String(value),
    })),
);

const copyOf = (rules: MixingRulesData): MixingRulesData =>
    JSON.parse(JSON.stringify(rules));

/** The mixing rules as they're being changed, starting with the gig's. */
const rules = ref(copyOf(live.options.mixingRules ?? props.setup.mixing_rules));

// Rules that are the same as the setlist's follow it if it changes
watch(
    rules,
    (changed) => {
        live.options.mixingRules =
            JSON.stringify(changed) === JSON.stringify(props.setup.mixing_rules)
                ? null
                : copyOf(changed);
    },
    { deep: true },
);

/** The problem with a field, or with one of the things chosen in it. */
const errorOf = (name: string) =>
    live.errors[name] ??
    Object.entries(live.errors).find(([key]) =>
        key.startsWith(`${name}.`),
    )?.[1];

const mixingErrors = computed(() =>
    Object.fromEntries(
        Object.entries(live.errors)
            .filter(([key]) => key.startsWith('mixing_rules.'))
            .map(([key, message]) => [key.slice(13), message]),
    ),
);

const details = (song: { bpm: number | null; key: MusicalKeyData | null }) =>
    [song.bpm && `${song.bpm} BPM`, song.key?.camelot]
        .filter(Boolean)
        .join(' · ');

const nameOf = (song: { title: string; artist: string | null }) =>
    [song.title, song.artist].filter(Boolean).join(' – ');

const songIds = (requests: RequestQueueData[keyof RequestQueueData]) =>
    requests.map((request) => request.song_id);

// From the requests on the page, so they're as up to date as those are
const votes = computed(
    () =>
        new Map(
            [...props.requests.pending, ...props.requests.accepted].map(
                (request) => [request.song_id, request.votes],
            ),
        ),
);

/** Leaves out any marked played by hand since they were suggested. */
const suggestions = computed(() => {
    const played = songIds(props.requests.played);

    return (live.answer?.suggestions ?? []).filter(
        ({ id }) => !played.includes(id),
    );
});

/** What the suggestions follow, when it isn't simply the song playing. */
const note = computed(() => {
    const answer = live.answer;

    if (!answer) {
        return null;
    }

    if (live.chosen) {
        return answer.after && label('after', { song: nameOf(answer.after) });
    }

    // With nothing playing, that's said in its place
    if (!props.playing || answer.is_after_latest) {
        return null;
    }

    return answer.after
        ? label('unknown', { song: nameOf(answer.after) })
        : label('none_known');
});

/** Whether there's too little known about the song playing to match anything to it. */
const isUnknown = computed(
    () =>
        !live.chosen &&
        props.playing !== null &&
        live.answer !== null &&
        !live.answer.is_after_latest,
);

const caution = computed(() => {
    if (
        !live.answer?.after ||
        live.answer.mixing_count ||
        !suggestions.value.length
    ) {
        return null;
    }

    return trans(
        `dj.setlists.builder.song_by_song.${
            suggestions.value.every(({ mix }) => mix?.rating === 'unknown')
                ? 'unknown_mix'
                : 'none_mix'
        }`,
    );
});

/** What went wrong, and the button to put it right. */
const failure = computed(() => {
    if (!live.hasFailed) {
        return null;
    }

    return Object.keys(live.errors).length
        ? {
              description: label('check_filters'),
              action: trans('dj.setlists.builder.filters.all'),
              onClick: () => {
                  areFiltersOpen.value = true;
              },
          }
        : {
              description: label('failed'),
              action: label('retry'),
              onClick: () => void live.shuffle(),
          };
});

// The search goes once its song is followed, or the next one plays
watch(
    () => live.chosen,
    () => {
        isChoosing.value = false;
    },
);
</script>

<template>
    <section class="flex flex-col gap-6">
        <div class="bg-elevated/50 flex flex-col gap-4 rounded-lg p-5">
            <div class="flex flex-col gap-1" aria-live="polite">
                <template v-if="playing">
                    <p class="text-muted flex items-center gap-2 text-base">
                        <UIcon
                            v-if="playing.is_on_now"
                            name="i-lucide-disc-3"
                            class="text-primary size-5 motion-safe:animate-spin"
                            aria-hidden="true"
                        />
                        {{
                            playing.is_on_now || !playing.played_at
                                ? label('now_playing')
                                : label('last_played', {
                                      time: formatTime(
                                          playing.played_at,
                                          gig.timezone,
                                      ),
                                  })
                        }}
                    </p>
                    <h2 class="text-highlighted text-2xl font-bold">
                        {{ playing.title }}
                    </h2>
                    <p class="text-muted text-xl">{{ playing.artist }}</p>
                    <p v-if="details(playing)" class="text-lg tabular-nums">
                        {{ details(playing) }}
                    </p>
                </template>
                <p v-else class="text-muted text-lg">
                    {{ label('nothing_playing') }}
                </p>
            </div>

            <UAlert
                v-if="note"
                :color="isUnknown ? 'warning' : 'neutral'"
                variant="subtle"
                :icon="isUnknown ? 'i-lucide-circle-help' : 'i-lucide-info'"
                :description="note"
            />

            <SearchPicker
                v-if="isChoosing || isUnknown"
                :model-value="[]"
                record="song"
                :placeholder="label('search')"
                @update:model-value="
                    ([song]: PickedRecord[]) => song && live.follow(song)
                "
            />
            <div v-else class="flex flex-wrap gap-2">
                <UButton
                    v-if="live.chosen"
                    size="lg"
                    icon="i-lucide-radio"
                    :disabled="live.isLoading"
                    :label="label('follow')"
                    @click="live.follow(null)"
                />
                <UButton
                    size="lg"
                    color="neutral"
                    variant="outline"
                    icon="i-lucide-blend"
                    :label="label('choose')"
                    @click="isChoosing = true"
                />
            </div>
        </div>

        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-highlighted text-xl font-semibold">
                    {{ label('title') }}
                </h2>
                <UButton
                    size="lg"
                    color="neutral"
                    variant="outline"
                    icon="i-lucide-shuffle"
                    :loading="live.isLoading"
                    :label="label('shuffle')"
                    @click="live.shuffle()"
                />
            </div>

            <SuggestionFilterBar
                v-model:choices="pool"
                :quick-tags="setup.quick_tags"
                :tag-categories="setup.tag_categories"
                large
                @open="areFiltersOpen = true"
            />

            <UAlert
                v-if="failure"
                color="error"
                variant="subtle"
                icon="i-lucide-circle-alert"
                :description="failure.description"
                :actions="[
                    {
                        label: failure.action,
                        color: 'neutral',
                        variant: 'outline',
                        onClick: failure.onClick,
                    },
                ]"
            />

            <UAlert
                v-if="caution"
                color="warning"
                variant="subtle"
                icon="i-lucide-triangle-alert"
                :description="caution"
            />

            <div
                v-if="!live.answer && live.isLoading"
                class="flex flex-col gap-4"
                aria-hidden="true"
            >
                <USkeleton
                    v-for="place in live.options.suggestions"
                    :key="place"
                    class="h-28 w-full"
                />
            </div>
            <ul
                v-else-if="suggestions.length"
                class="flex flex-col gap-4 transition-opacity"
                :class="{ 'opacity-60': live.isLoading }"
                :aria-busy="live.isLoading"
            >
                <LiveSuggestionRow
                    v-for="song in suggestions"
                    :key="song.id"
                    :song="song"
                    :votes="votes.get(song.id) ?? null"
                    :rates-keys="live.mixingRules.key_rule !== 'off'"
                />
            </ul>
            <div
                v-else-if="live.answer"
                class="flex flex-wrap items-center justify-between gap-2"
                role="status"
            >
                <p class="text-muted text-lg">
                    {{
                        isFiltered
                            ? trans(
                                  'dj.setlists.builder.song_by_song.none_match',
                              )
                            : label('none_left')
                    }}
                </p>
                <UButton
                    v-if="isFiltered"
                    size="lg"
                    color="neutral"
                    variant="outline"
                    :label="trans('dj.setlists.builder.filters.clear')"
                    @click="clearFilters"
                />
            </div>
        </div>

        <SuggestionFiltersPanel
            v-model:open="areFiltersOpen"
            :help="label('filters_help')"
            @clear="clearFilters"
        >
            <SetlistPoolFields
                v-model:choices="pool"
                :tag-matches="setup.tag_matches"
                :tag-categories="setup.tag_categories"
                :playlist-libraries="setup.playlist_libraries"
                :gigs="gigs"
                :preferences="setup.preferences"
                :preference-help="
                    trans('dj.setlists.builder.suggestion_preference_help')
                "
                :error-of="errorOf"
            />
            <UFormField
                :label="field('suggestions')"
                :error="errorOf('suggestions')"
            >
                <USelect
                    v-model="live.options.suggestions"
                    :items="countItems"
                    class="w-full"
                />
            </UFormField>
            <UFormField
                :label="field('max_artist_run')"
                :error="errorOf('max_artist_run')"
            >
                <USelect
                    v-model="live.options.maxArtistRun"
                    :items="artistRunItems"
                    class="w-full"
                />
            </UFormField>

            <USeparator />

            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-highlighted font-semibold">
                    {{ trans('dj.setlists.mixing.title') }}
                </h3>
                <UButton
                    v-if="live.options.mixingRules"
                    color="neutral"
                    variant="link"
                    class="p-0"
                    :label="label('usual_rules')"
                    @click="rules = copyOf(setup.mixing_rules)"
                />
            </div>
            <SetlistMixingRulesFields
                v-model:rules="rules"
                :key-rules="setup.key_rules"
                :errors="mixingErrors"
                only-mixing
            />
        </SuggestionFiltersPanel>
    </section>
</template>

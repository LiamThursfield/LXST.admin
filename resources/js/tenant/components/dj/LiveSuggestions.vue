<script setup lang="ts">
import { formatTime } from '@/lib/timezone';
import LiveSuggestionOptionsPanel from '@/tenant/components/dj/LiveSuggestionOptionsPanel.vue';
import LiveSuggestionRow from '@/tenant/components/dj/LiveSuggestionRow.vue';
import SearchPicker from '@/tenant/components/dj/SearchPicker.vue';
import type { PickedRecord } from '@/tenant/components/dj/SearchPicker.vue';
import { useLiveSuggestions } from '@/tenant/composables/dj/useLiveSuggestions';
import type {
    LiveSuggestionOptions,
    LiveSuggestionSetup,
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
const areOptionsOpen = ref(false);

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

    if (!props.playing) {
        return label('nothing_playing');
    }

    if (answer.is_after_latest) {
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

const failure = computed(() =>
    live.hasFailed
        ? Object.keys(live.errors).length
            ? label('check_options')
            : label('failed')
        : null,
);

async function follow(song: PickedRecord | null) {
    if (await live.follow(song)) {
        isChoosing.value = false;
    }
}

async function apply(options: LiveSuggestionOptions) {
    if (await live.change(options)) {
        areOptionsOpen.value = false;
    }
}
</script>

<template>
    <section class="flex flex-col gap-6">
        <div
            v-if="playing"
            class="bg-elevated/50 flex flex-col gap-1 rounded-lg p-5"
            aria-live="polite"
        >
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
                              time: formatTime(playing.played_at, gig.timezone),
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
        </div>

        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-highlighted text-xl font-semibold">
                    {{ label('title') }}
                </h2>
                <div class="flex flex-wrap gap-2">
                    <UButton
                        size="lg"
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-shuffle"
                        :loading="live.isLoading"
                        :label="label('shuffle')"
                        @click="live.shuffle()"
                    />
                    <UButton
                        size="lg"
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-sliders-horizontal"
                        :label="label('options.title')"
                        @click="areOptionsOpen = true"
                    />
                </div>
            </div>

            <UAlert
                v-if="failure"
                color="error"
                variant="subtle"
                icon="i-lucide-circle-alert"
                :description="failure"
                :actions="[
                    {
                        label: label('retry'),
                        color: 'neutral',
                        variant: 'outline',
                        onClick: () => void live.shuffle(),
                    },
                ]"
            />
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
                    ([song]: PickedRecord[]) => song && follow(song)
                "
            />
            <div v-else class="flex flex-wrap gap-2">
                <UButton
                    v-if="live.chosen"
                    size="lg"
                    icon="i-lucide-radio"
                    :disabled="live.isLoading"
                    :label="label('follow')"
                    @click="follow(null)"
                />
                <UButton
                    size="lg"
                    color="neutral"
                    variant="ghost"
                    icon="i-lucide-search"
                    :label="label('choose')"
                    @click="isChoosing = true"
                />
            </div>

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
            <p v-else-if="live.answer" class="text-muted text-lg">
                {{ label('none_left') }}
            </p>
        </div>

        <LiveSuggestionOptionsPanel
            v-model:open="areOptionsOpen"
            :options="live.options"
            :setup="setup"
            :gigs="gigs"
            :errors="live.errors"
            :loading="live.isLoading"
            @apply="apply"
        />
    </section>
</template>

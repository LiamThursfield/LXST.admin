<script setup lang="ts">
import { formatTime } from '@/lib/timezone';
import { searchPlayed } from '@/tenant/components/dj/songsPlayed';
import type { PlayedSong } from '@/tenant/components/dj/songsPlayed';

/**
 * What a gig has played so far, latest first, with a search to check whether a song's been played,
 * for booth mode
 */
const props = defineProps<{
    songs: PlayedSong[];
    timezone: string;
}>();

const { trans, transChoice } = useTrans();

const label = (key: string) => trans(`dj.queue.history.${key}`);

/** How many show at first. Searching always looks through them all. */
const RECENT = 12;

const search = ref('');
const isShowingAll = ref(false);

const matches = computed(() => searchPlayed(props.songs, search.value));

const shown = computed(
    () =>
        matches.value ??
        (isShowingAll.value ? props.songs : props.songs.slice(0, RECENT)),
);

const summary = computed(() => {
    if (!props.songs.length) {
        return label('empty');
    }

    if (matches.value) {
        return matches.value.length
            ? transChoice('dj.queue.history.matches', matches.value.length)
            : label('no_matches');
    }

    // The songs are latest first, with any without a time at the end
    const first = props.songs.findLast((song) => song.played_at)?.played_at;

    return first
        ? transChoice('dj.queue.history.count_since', props.songs.length, {
              time: formatTime(first, props.timezone),
          })
        : transChoice('dj.queue.history.count', props.songs.length);
});

const details = (song: PlayedSong) =>
    [song.bpm && `${song.bpm} BPM`, song.key?.camelot]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <section class="flex flex-col gap-3" :aria-label="label('title')">
        <UInput
            v-if="songs.length"
            v-model="search"
            icon="i-lucide-search"
            size="xl"
            class="w-full"
            maxlength="255"
            autocomplete="off"
            :placeholder="label('search')"
            :aria-label="label('search')"
        >
            <template v-if="search" #trailing>
                <UButton
                    color="neutral"
                    variant="link"
                    icon="i-lucide-x"
                    class="p-0"
                    :aria-label="label('clear_search')"
                    @click="search = ''"
                />
            </template>
        </UInput>

        <p class="text-muted text-lg" role="status">{{ summary }}</p>

        <ul v-if="shown.length" class="divide-default divide-y">
            <li
                v-for="song in shown"
                :key="song.key_id"
                class="flex items-baseline gap-3 py-3"
            >
                <span class="text-muted w-12 shrink-0 text-base tabular-nums">
                    {{
                        song.played_at
                            ? formatTime(song.played_at, timezone)
                            : ''
                    }}
                </span>
                <!-- The BPM and key go under the artist on a phone, to leave room for the title -->
                <div
                    class="flex min-w-0 flex-1 flex-col sm:flex-row sm:items-baseline sm:justify-between sm:gap-3"
                >
                    <div class="flex min-w-0 flex-col">
                        <span class="text-highlighted text-lg font-semibold">
                            {{ song.title }}
                        </span>
                        <span class="text-muted truncate text-base">
                            {{ song.artist }}
                        </span>
                    </div>
                    <span
                        v-if="details(song)"
                        class="text-muted shrink-0 text-base tabular-nums"
                    >
                        {{ details(song) }}
                    </span>
                </div>
            </li>
        </ul>

        <UButton
            v-if="!matches && shown.length < songs.length"
            size="xl"
            color="neutral"
            variant="outline"
            block
            :label="label('earlier')"
            @click="isShowingAll = true"
        />
    </section>
</template>

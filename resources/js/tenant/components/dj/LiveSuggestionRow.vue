<script setup lang="ts">
import SetlistTransition from '@/tenant/components/dj/SetlistTransition.vue';
import SongTagBadges from '@/tenant/components/dj/SongTagBadges.vue';
import type { LiveSuggestionsData } from '@/types';

/**
 * A song that could be played next, in booth mode: why it's there and how the last one mixes into it
 */
const props = defineProps<{
    song: LiveSuggestionsData['suggestions'][number];
    /** How many have asked for it, or null when it's not a request that's still open. */
    votes: number | null;
    ratesKeys: boolean;
}>();

const { trans, transChoice } = useTrans();

const details = computed(() =>
    [props.song.bpm && `${props.song.bpm} BPM`, props.song.key?.camelot]
        .filter(Boolean)
        .join(' · '),
);
</script>

<template>
    <li class="border-default flex flex-col gap-1 rounded-lg border p-4">
        <div class="flex items-start justify-between gap-3">
            <div class="flex min-w-0 flex-col">
                <span class="text-highlighted text-xl font-semibold">
                    {{ song.title }}
                </span>
                <span class="text-muted text-lg">{{ song.artist }}</span>
            </div>
            <span class="text-muted shrink-0 text-lg tabular-nums">
                {{ details }}
            </span>
        </div>
        <SetlistTransition
            v-if="song.mix"
            :transition="song.mix"
            :rates-keys="ratesKeys"
            large
        />
        <div class="flex flex-wrap items-center gap-1.5 empty:hidden">
            <UBadge
                v-if="song.setlist_type"
                :color="song.setlist_type === 'must_play' ? 'success' : 'info'"
                variant="subtle"
                size="lg"
            >
                {{ trans(`enums.setlist_song_type.${song.setlist_type}`) }}
            </UBadge>
            <UBadge
                v-if="votes !== null"
                color="primary"
                variant="subtle"
                size="lg"
            >
                {{
                    trans('dj.queue.live.requested', {
                        votes: transChoice('dj.queue.votes', votes),
                    })
                }}
            </UBadge>
            <SongTagBadges v-if="song.tags.length" :tags="song.tags" />
        </div>
    </li>
</template>

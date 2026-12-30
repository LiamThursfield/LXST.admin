<script setup lang="ts">
import type { VenueRepeats } from './types';

defineProps<{ repeats: VenueRepeats }>();

const { trans, transChoice } = useTrans();
</script>

<template>
    <UPageCard variant="subtle" :ui="{ container: 'gap-2' }">
        <h2 class="text-highlighted break-words font-semibold">
            {{ trans('dj.dashboard.repeats.title', { venue: repeats.venue }) }}
        </h2>
        <template v-if="repeats.songs.length">
            <p class="text-muted text-sm">
                {{
                    trans('dj.dashboard.repeats.description', {
                        count: repeats.sets,
                    })
                }}
            </p>
            <ul class="divide-default flex flex-col divide-y text-sm">
                <li
                    v-for="(song, position) in repeats.songs"
                    :key="position"
                    class="flex min-w-0 flex-col py-2"
                >
                    <span class="text-highlighted truncate">{{
                        song.title
                    }}</span>
                    <span class="text-muted truncate text-xs">{{
                        song.artist
                    }}</span>
                </li>
            </ul>
            <p v-if="repeats.more" class="text-muted text-sm">
                {{ transChoice('dj.dashboard.repeats.more', repeats.more) }}
            </p>
        </template>
        <p v-else class="text-muted text-sm">
            {{ trans('dj.dashboard.repeats.none', { count: repeats.sets }) }}
        </p>
    </UPageCard>
</template>

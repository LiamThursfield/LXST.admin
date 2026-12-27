<script setup lang="ts" generic="Song extends SetSongData">
import { clock } from '@/tenant/components/dj/clock';
import SetlistTransition from '@/tenant/components/dj/SetlistTransition.vue';
import type { MixData, SetSongData } from '@/types';

/**
 * A set's songs in running order, with how each mixes into the next and when it starts. The slot goes
 * at the end of each song, for what can be done with it.
 */
defineProps<{
    /** Each mix is into the next song. */
    set: { songs: Song[]; mixes: MixData[] };
    /** Whether the rules it was built by look at keys. */
    ratesKeys: boolean;
}>();

defineSlots<{
    default(props: { song: Song }): unknown;
}>();

const { trans } = useTrans();
</script>

<template>
    <ol class="flex flex-col">
        <li v-for="(song, index) in set.songs" :key="index">
            <SetlistTransition
                v-if="index > 0"
                :transition="set.mixes[index - 1]"
                :rates-keys="ratesKeys"
            />
            <div class="flex items-start gap-3 py-2">
                <span
                    class="text-muted w-5 shrink-0 text-end text-sm tabular-nums leading-6"
                >
                    {{ index + 1 }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-x-2">
                        <span class="text-highlighted font-medium">
                            {{ song.title || song.artist }}
                        </span>
                        <span v-if="song.title" class="text-muted text-sm">
                            {{ song.artist }}
                        </span>
                    </p>
                    <p class="text-muted text-xs tabular-nums">
                        {{
                            [
                                clock(song.starts_at),
                                song.bpm && `${song.bpm} BPM`,
                                song.key?.value,
                            ]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                    </p>
                    <p v-if="song.copy" class="text-muted text-xs">
                        {{
                            trans('dj.setlists.builder.result.copy', {
                                title: [
                                    song.copy.title,
                                    song.copy.service ??
                                        trans('dj.setlists.copies.file'),
                                ].join(' · '),
                            })
                        }}
                    </p>
                </div>
                <slot :song="song" />
            </div>
        </li>
    </ol>
</template>

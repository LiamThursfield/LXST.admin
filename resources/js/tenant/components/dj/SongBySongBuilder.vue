<script setup lang="ts">
import type { BuiltSetData, SongSuggestionData } from '@/types';
import BuiltSetSongs from './BuiltSetSongs.vue';
import { clock } from './clock';
import NextSongCard from './NextSongCard.vue';

/**
 * Builds a set song by song: what to play next, and the set so far
 */
const props = defineProps<{
    set: BuiltSetData;
    suggestions: SongSuggestionData[];
    mixingCount: number;
    ratesKeys: boolean;
    loading: boolean;
    /** How long the set should be, in minutes or in songs. */
    minutes: number | null;
    songCount: number | null;
    maxSongs: number;
}>();

const emit = defineEmits<{
    add: [id: number];
    remove: [id: number];
    shuffle: [];
    save: [];
}>();

const { trans, transChoice } = useTrans();
const toast = useToast();

const label = (key: string, values: Record<string, string | number> = {}) =>
    trans(`dj.setlists.builder.song_by_song.${key}`, values);

const count = computed(() => props.set.songs.length);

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

const reached = computed(() => {
    if (!count.value || props.set.is_short) {
        return null;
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
    nextCard.value?.focus({ preventScroll: true });
});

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
    <div class="flex flex-col gap-6">
        <div ref="nextCard" tabindex="-1" class="outline-none">
            <NextSongCard
                :set="set"
                :suggestions="suggestions"
                :mixing-count="mixingCount"
                :rates-keys="ratesKeys"
                :loading="loading"
                :is-full="count >= maxSongs"
                :reached="reached"
                @add="add"
                @shuffle="$emit('shuffle')"
            />
        </div>

        <UPageCard
            v-if="count"
            :title="trans('dj.setlists.builder.result.title')"
            variant="subtle"
        >
            <template #description>
                <span aria-live="polite">{{ soFar }}</span>
            </template>

            <BuiltSetSongs v-slot="{ song }" :set="set" :rates-keys="ratesKeys">
                <UButton
                    color="neutral"
                    variant="ghost"
                    icon="i-lucide-x"
                    class="shrink-0"
                    :disabled="loading"
                    :aria-label="label('remove_song', { title: song.title })"
                    @click="$emit('remove', song.id)"
                />
            </BuiltSetSongs>

            <div class="flex justify-end">
                <UButton
                    icon="i-lucide-save"
                    :disabled="loading"
                    :label="trans('dj.setlists.builder.save.action')"
                    @click="$emit('save')"
                />
            </div>
        </UPageCard>
    </div>
</template>

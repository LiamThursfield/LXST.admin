<script setup lang="ts">
import type { MusicalKeyData, SetSoFarData, SongSuggestionData } from '@/types';
import SearchPicker from './SearchPicker.vue';
import type { PickedRecord } from './SearchPicker.vue';
import SetlistTransition from './SetlistTransition.vue';
import SongTagBadges from './SongTagBadges.vue';

/**
 * Picks a set's next song, or its first, from suggestions that mix well with the last one, which can be
 * filtered, or by searching for any other
 */
const props = defineProps<{
    set: SetSoFarData;
    suggestions: SongSuggestionData[];
    /** How many songs mix well with the last one, whether they're suggested or not. */
    mixingCount: number;
    ratesKeys: boolean;
    loading: boolean;
    /** The set has as many songs as it can. */
    isFull: boolean;
    /** What to say once the set is as long as was asked for. */
    reached: string | null;
    /** Whether anything narrows down the suggestions. */
    isFiltered: boolean;
}>();

defineSlots<{
    /** What narrows down the suggestions. */
    filters(): unknown;
}>();

defineEmits<{
    add: [song: { id: number; title: string }];
    shuffle: [];
    clear: [];
}>();

const { trans, transChoice } = useTrans();

const label = (key: string, values: Record<string, string | number> = {}) =>
    trans(`dj.setlists.builder.song_by_song.${key}`, values);

const last = computed(() => props.set.songs.at(-1) ?? null);

const details = (song: { bpm: number | null; key: MusicalKeyData | null }) =>
    [song.bpm && `${song.bpm} BPM`, song.key?.value]
        .filter(Boolean)
        .join(' · ');

/** What to know about the suggestions when none of them mix well, as far as anyone can tell. */
const caution = computed(() => {
    if (!last.value || !props.suggestions.length || props.mixingCount) {
        return null;
    }

    return props.suggestions.every(({ mix }) => mix?.rating === 'unknown')
        ? label('unknown_mix')
        : label('none_mix');
});

const help = computed(() =>
    last.value === null
        ? label('first_help')
        : label('after', {
              song: [last.value.title, last.value.artist, details(last.value)]
                  .filter(Boolean)
                  .join(' · '),
          }),
);
</script>

<template>
    <UPageCard
        :title="last ? label('next') : label('first')"
        :description="help"
        variant="subtle"
    >
        <UAlert
            v-if="reached"
            color="success"
            variant="subtle"
            icon="i-lucide-circle-check"
            :description="reached"
        />

        <p v-if="isFull" class="text-muted text-sm">{{ label('full') }}</p>
        <template v-else>
            <slot name="filters" />

            <UAlert
                v-if="caution"
                color="warning"
                variant="subtle"
                icon="i-lucide-triangle-alert"
                :description="caution"
            />
            <div
                v-if="!suggestions.length"
                class="flex flex-wrap items-center justify-between gap-2"
                role="status"
            >
                <p class="text-muted text-sm">
                    {{ label(isFiltered ? 'none_match' : 'none_left') }}
                </p>
                <UButton
                    v-if="isFiltered"
                    color="neutral"
                    variant="outline"
                    :label="trans('dj.setlists.builder.filters.clear')"
                    @click="$emit('clear')"
                />
            </div>

            <ul
                v-else
                class="divide-default flex flex-col divide-y transition-opacity"
                :class="{ 'opacity-60': loading }"
                :aria-busy="loading"
            >
                <li
                    v-for="song in suggestions"
                    :key="song.id"
                    class="flex items-start gap-3 py-3 first:pt-0 last:pb-0"
                >
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-x-2">
                            <span class="text-highlighted font-medium">
                                {{ song.title }}
                            </span>
                            <span class="text-muted text-sm">
                                {{ song.artist }}
                            </span>
                        </p>
                        <p class="text-muted text-xs tabular-nums">
                            {{ details(song) }}
                        </p>
                        <SetlistTransition
                            v-if="song.mix"
                            :transition="song.mix"
                            :rates-keys="ratesKeys"
                        />
                        <SongTagBadges
                            v-if="song.tags.length"
                            :tags="song.tags"
                            class="mt-1"
                        />
                    </div>
                    <UButton
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-plus"
                        class="shrink-0"
                        :disabled="loading"
                        :label="label('add')"
                        :aria-label="label('add_song', { title: song.title })"
                        @click="$emit('add', song)"
                    />
                </li>
            </ul>

            <div
                v-if="suggestions.length"
                class="flex flex-wrap items-center justify-between gap-2"
            >
                <p class="text-muted text-sm">
                    <template v-if="last && mixingCount">
                        {{
                            transChoice(
                                'dj.setlists.builder.song_by_song.mixing',
                                mixingCount,
                                { count: mixingCount },
                            )
                        }}
                    </template>
                </p>
                <UButton
                    color="neutral"
                    variant="outline"
                    icon="i-lucide-shuffle"
                    :loading="loading"
                    :label="label('shuffle')"
                    @click="$emit('shuffle')"
                />
            </div>

            <USeparator />

            <UFormField :label="label('any_song')">
                <!-- Each choice goes straight in the set, so none is kept here -->
                <SearchPicker
                    :model-value="[]"
                    record="song"
                    :placeholder="label('search')"
                    @update:model-value="
                        ([song]: PickedRecord[]) =>
                            song &&
                            $emit('add', { id: song.id, title: song.label })
                    "
                />
            </UFormField>
        </template>
    </UPageCard>
</template>

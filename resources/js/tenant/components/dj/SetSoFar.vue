<script setup lang="ts">
import type { SetSoFarData } from '@/types';
import BuiltSetSongs from './BuiltSetSongs.vue';
import SearchPicker from './SearchPicker.vue';
import type { PickedRecord } from './SearchPicker.vue';

/**
 * A set being built song by song: how far along it is, a search to add any song, and its songs. Only
 * the songs scroll, so it fills whatever it's in.
 */
const props = defineProps<{
    set: SetSoFarData;
    /** Whether it carries on a setlist, so new songs are told apart from the setlist's own. */
    isSetlist: boolean;
    ratesKeys: boolean;
    loading: boolean;
    /** How much of what was asked for there is, up to 100. */
    percent: number;
    /** The set has as many songs as it can. */
    isFull: boolean;
    canSave: boolean;
}>();

defineEmits<{
    add: [song: { id: number; title: string }];
    remove: [id: number];
    save: [];
}>();

const { trans } = useTrans();

const label = (key: string, values: Record<string, string | number> = {}) =>
    trans(`dj.setlists.builder.song_by_song.${key}`, values);

const songList = useTemplateRef<HTMLElement>('songList');

/** The latest song is the one the next has to mix with. */
function showLatest() {
    songList.value?.scrollTo({ top: songList.value.scrollHeight });
}

onMounted(showLatest);
watch(
    () => props.set.songs.length,
    (count, before) => count > before && showLatest(),
    { flush: 'post' },
);
</script>

<template>
    <div class="flex min-h-0 flex-col gap-4">
        <UProgress
            :model-value="percent"
            size="sm"
            :color="set.is_short ? 'primary' : 'success'"
            :aria-label="label('progress')"
        />

        <!-- Each choice goes straight in the set, so none is kept here -->
        <SearchPicker
            v-if="!isFull"
            :model-value="[]"
            record="song"
            :placeholder="label('search')"
            @update:model-value="
                ([song]: PickedRecord[]) =>
                    song && $emit('add', { id: song.id, title: song.label })
            "
        />

        <div ref="songList" class="min-h-0 flex-1 overflow-y-auto">
            <p v-if="!set.songs.length" class="text-muted text-sm">
                {{ label('empty') }}
            </p>
            <BuiltSetSongs
                v-else
                v-slot="{ song }"
                :set="set"
                :rates-keys="ratesKeys"
            >
                <template v-if="song.id !== null && song.item_id === null">
                    <UBadge
                        v-if="isSetlist"
                        color="primary"
                        variant="subtle"
                        class="shrink-0"
                    >
                        {{ label('new') }}
                    </UBadge>
                    <UButton
                        color="neutral"
                        variant="ghost"
                        icon="i-lucide-x"
                        class="shrink-0"
                        :disabled="loading"
                        :aria-label="
                            label('remove_song', { title: song.title ?? '' })
                        "
                        @click="$emit('remove', song.id)"
                    />
                </template>
            </BuiltSetSongs>
        </div>

        <UButton
            v-if="canSave"
            size="lg"
            block
            icon="i-lucide-save"
            :disabled="loading"
            :label="trans('dj.setlists.builder.save.action')"
            @click="$emit('save')"
        />
    </div>
</template>

<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { search as searchArtists } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/CanonicalArtistController';
import { search as searchSongs } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/CanonicalTrackController';

/** A chosen song or artist. */
export type PickedRecord = {
    id: number;
    label: string;
    /** A song's artist. */
    detail: string | null;
};

/**
 * Picks songs or artists by searching for them, as there can be thousands, and lists those chosen.
 * With `single`, there's only ever one.
 */
const props = defineProps<{
    record: 'song' | 'artist';
    placeholder: string;
    single?: boolean;
}>();

const picked = defineModel<PickedRecord[]>({ required: true });

const { trans } = useTrans();

// Null, as the menu keeps showing what was picked when it's undefined. Its types only allow undefined.
const nothingChosen = null as unknown as undefined;

const search = ref('');
const results = ref<PickedRecord[]>([]);
const searcher = useHttp();

const find = useDebounceFn(async () => {
    const options = { query: { search: search.value } };

    try {
        if (props.record === 'artist') {
            const response = (await searcher.get(
                searchArtists.url(options),
            )) as { data: Array<{ id: number; name: string }> };

            results.value = response.data.map((artist) => ({
                id: artist.id,
                label: artist.name,
                detail: null,
            }));
        } else {
            const response = (await searcher.get(searchSongs.url(options))) as {
                data: Array<{
                    id: number;
                    title: string;
                    artist: string | null;
                }>;
            };

            results.value = response.data.map((song) => ({
                id: song.id,
                label: song.title,
                detail: song.artist,
            }));
        }
    } catch {
        results.value = [];
    }
}, 250);

watch(search, () => find());

const items = computed(() =>
    results.value
        .filter((result) => !picked.value.some(({ id }) => id === result.id))
        .map((result) => ({
            value: result.id,
            label: result.label,
            description: result.detail ?? undefined,
        })),
);

function pick(id: unknown) {
    const result = results.value.find((option) => option.id === id);

    if (result) {
        picked.value = props.single ? [result] : [...picked.value, result];
    }
}

function remove(id: number) {
    picked.value = picked.value.filter((option) => option.id !== id);
}

function onOpen(isOpen: boolean) {
    if (isOpen && !results.value.length) {
        find();
    }
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <ul v-if="picked.length" class="flex flex-wrap gap-2">
            <li v-for="option in picked" :key="option.id" class="max-w-full">
                <UBadge
                    color="neutral"
                    variant="subtle"
                    size="lg"
                    class="max-w-full"
                >
                    <span class="truncate">
                        {{ option.label }}
                        <span v-if="option.detail" class="text-muted">
                            · {{ option.detail }}
                        </span>
                    </span>
                    <UButton
                        color="neutral"
                        variant="link"
                        size="xs"
                        icon="i-lucide-x"
                        class="p-0"
                        :aria-label="
                            trans('dj.setlists.builder.remove_choice', {
                                name: option.label,
                            })
                        "
                        @click="remove(option.id)"
                    />
                </UBadge>
            </li>
        </ul>

        <USelectMenu
            v-if="!single || !picked.length"
            v-model:search-term="search"
            :model-value="nothingChosen"
            :items="items"
            value-key="value"
            ignore-filter
            :loading="searcher.processing"
            :placeholder="placeholder"
            :aria-label="placeholder"
            :search-input="{
                placeholder: trans('dj.setlists.builder.search'),
            }"
            class="w-full"
            @update:model-value="pick"
            @update:open="onOpen"
        >
            <template #empty>
                {{ trans('dj.setlists.no_results') }}
            </template>
        </USelectMenu>
    </div>
</template>

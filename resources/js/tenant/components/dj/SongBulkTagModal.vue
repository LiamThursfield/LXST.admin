<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    tag as tagSongs,
    untag as untagSongs,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongBulkController';
import type { SongData, SongTagOptionsData } from '@/types';

/**
 * Adds tags to the ticked songs by hand, or takes off ones they have
 */
const props = defineProps<{
    mode: 'add' | 'remove';
    songs: SongData[];
    categories: SongTagOptionsData[];
}>();

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [] }>();

const { trans, transChoice } = useTrans();

const chosen = ref<number[]>([]);

/** The energy level to set; a song only has one, so it's chosen apart from the rest. */
const level = ref<number | null>(null);

const form = useForm({
    song_ids: [] as number[],
    song_tag_ids: [] as number[],
});

watch(open, (isOpen) => {
    if (isOpen) {
        chosen.value = [];
        level.value = null;
        form.clearErrors();
    }
});

const adding = computed(() => props.mode === 'add');

/** A tag to choose, or its category's heading, which has no value. */
type TagItem = { type?: 'label'; label: string; value?: number };

/** Every tag still offered to add, or the ones the songs have to remove, grouped by category. */
const items = computed<TagItem[][]>(() => {
    const onSongs = new Set(
        props.songs.flatMap((song) => song.tags.map((tag) => tag.id)),
    );

    return props.categories
        .map((category) => ({
            category,
            tags: category.tags.filter((tag) =>
                adding.value
                    ? !tag.is_hidden && !category.is_single
                    : onSongs.has(tag.id),
            ),
        }))
        .filter((group) => group.tags.length)
        .map(({ category, tags }) => [
            { type: 'label', label: category.label },
            ...tags.map((tag) => ({
                label: category.is_single
                    ? trans('dj.songs.tags.energy_short', { level: tag.name })
                    : tag.name,
                value: tag.id,
            })),
        ]);
});

const energy = computed(() =>
    adding.value
        ? props.categories.find((category) => category.is_single)
        : undefined,
);

const tagIds = computed(() =>
    level.value === null ? chosen.value : [...chosen.value, level.value],
);

const error = computed(
    () =>
        form.errors.song_tag_ids ??
        form.errors.song_ids ??
        Object.values(form.errors)[0],
);

function submit() {
    if (!tagIds.value.length) {
        return;
    }

    form.song_ids = props.songs.map((song) => song.id);
    form.song_tag_ids = tagIds.value;

    form.submit(adding.value ? tagSongs() : untagSongs(), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            emit('saved');
        },
    });
}
</script>

<template>
    <UModal
        v-model:open="open"
        :title="
            transChoice(`dj.songs.bulk.${mode}_title`, songs.length, {
                count: songs.length,
            })
        "
        :description="trans(`dj.songs.bulk.${mode}_help`)"
    >
        <template #body>
            <p v-if="!items.length" class="text-muted text-sm">
                {{ trans('dj.songs.bulk.nothing_to_remove') }}
            </p>

            <div v-else class="flex flex-col gap-4">
                <UFormField
                    :label="trans('dj.songs.bulk.fields.tags')"
                    :error="error"
                >
                    <USelectMenu
                        v-model="chosen"
                        :items="items"
                        value-key="value"
                        multiple
                        class="w-full"
                        :placeholder="trans('dj.songs.bulk.choose')"
                        :search-input="{
                            placeholder: trans('dj.songs.tags.search'),
                        }"
                    >
                        <template #empty>
                            {{ trans('dj.songs.tags.no_results') }}
                        </template>
                    </USelectMenu>
                </UFormField>

                <UFormField
                    v-if="energy"
                    :label="trans('dj.songs.bulk.fields.energy')"
                    :help="trans('dj.songs.bulk.keep_energy')"
                >
                    <div
                        class="flex gap-1"
                        role="group"
                        :aria-label="energy.label"
                    >
                        <UButton
                            v-for="option in energy.tags"
                            :key="option.id"
                            size="sm"
                            square
                            class="w-8 justify-center"
                            :color="level === option.id ? 'primary' : 'neutral'"
                            :variant="level === option.id ? 'solid' : 'outline'"
                            :label="option.name"
                            :aria-label="
                                trans('dj.songs.tags.energy_short', {
                                    level: option.name,
                                })
                            "
                            :aria-pressed="level === option.id"
                            @click="
                                level = level === option.id ? null : option.id
                            "
                        />
                    </div>
                </UFormField>
            </div>
        </template>

        <template #footer>
            <div class="flex w-full justify-end gap-2">
                <UButton
                    color="neutral"
                    variant="ghost"
                    :label="trans('common.actions.cancel')"
                    @click="open = false"
                />
                <UButton
                    :disabled="!tagIds.length"
                    :loading="form.processing"
                    :label="trans(`dj.songs.bulk.${mode}`)"
                    @click="submit"
                />
            </div>
        </template>
    </UModal>
</template>

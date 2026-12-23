<script setup lang="ts">
import {
    destroy,
    store,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongTagAssignmentController';
import type { SongTagCategoryData, SongTagSource } from '@/types';

/**
 * A song's tags by category, each with where it came from, added and taken off in place
 */
const props = defineProps<{
    songId: number;
    categories: SongTagCategoryData[];
    canManage: boolean;
}>();

const { trans } = useTrans();

/** Tags no one added by hand stand out with an icon, next to the source's name. */
const sourceIcons: Record<SongTagSource, string | undefined> = {
    manual: undefined,
    rekordbox: 'i-lucide-disc-3',
    ai: 'i-lucide-sparkles',
};

/**
 * The add menus' value, as nothing stays chosen. Null, as they'd keep the last choice themselves if
 * it were undefined, but typed as undefined, which is all their types allow.
 */
const noChoice = null as unknown as undefined;

// One change at a time, so two quick clicks can't cross
const busy = ref(false);

const visit = {
    preserveScroll: true,
    onStart: () => (busy.value = true),
    onFinish: () => (busy.value = false),
};

function add(tagId: number) {
    router.post(store.url(props.songId), { song_tag_id: tagId }, visit);
}

function remove(tagId: number) {
    router.delete(destroy.url([props.songId, tagId]), visit);
}

/** Choosing the current energy level again clears it. */
function setLevel(category: SongTagCategoryData, tagId: number) {
    if (category.tags[0]?.id === tagId) {
        remove(tagId);
    } else {
        add(tagId);
    }
}

/** The category's tags the song doesn't have yet. */
function choices(category: SongTagCategoryData) {
    const has = new Set(category.tags.map((tag) => tag.id));

    return category.options
        .filter((option) => !has.has(option.id))
        .map((option) => ({ label: option.name, value: option.id }));
}
</script>

<template>
    <UCard variant="subtle">
        <h2 class="text-highlighted text-sm font-semibold">
            {{ trans('dj.songs.tags.title') }}
        </h2>
        <p class="text-muted mt-1 text-sm">
            {{ trans('dj.songs.tags.help') }}
        </p>

        <dl class="mt-4 flex flex-col gap-4 text-sm">
            <div
                v-for="category in categories"
                :key="category.value"
                class="flex flex-col gap-1.5"
            >
                <dt class="text-muted">{{ category.label }}</dt>

                <dd
                    v-if="category.is_single && canManage"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1.5"
                >
                    <div
                        class="flex gap-1"
                        role="group"
                        :aria-label="category.label"
                    >
                        <UButton
                            v-for="option in category.options"
                            :key="option.id"
                            size="sm"
                            square
                            class="w-8 justify-center"
                            :color="
                                category.tags[0]?.id === option.id
                                    ? 'primary'
                                    : 'neutral'
                            "
                            :variant="
                                category.tags[0]?.id === option.id
                                    ? 'solid'
                                    : 'outline'
                            "
                            :label="option.name"
                            :aria-label="
                                category.tags[0]?.id === option.id
                                    ? trans('dj.songs.tags.clear_energy')
                                    : trans('dj.songs.tags.set_energy', {
                                          level: option.name,
                                      })
                            "
                            :aria-pressed="category.tags[0]?.id === option.id"
                            :disabled="busy"
                            @click="setLevel(category, option.id)"
                        />
                    </div>
                    <span v-if="category.tags[0]" class="text-muted text-xs">
                        {{ category.tags[0].source_label }}
                    </span>
                </dd>

                <dd v-else class="flex flex-wrap items-center gap-1.5">
                    <UBadge
                        v-for="tag in category.tags"
                        :key="tag.id"
                        color="neutral"
                        variant="outline"
                        class="max-w-full"
                    >
                        <span class="truncate">
                            {{
                                category.is_single
                                    ? trans('dj.songs.tags.energy_level', {
                                          level: tag.name,
                                      })
                                    : tag.name
                            }}
                        </span>
                        <span
                            class="text-muted inline-flex items-center gap-1 font-normal"
                        >
                            <UIcon
                                v-if="sourceIcons[tag.source]"
                                :name="sourceIcons[tag.source]!"
                                class="size-3"
                            />
                            {{ tag.source_label }}
                        </span>
                        <UButton
                            v-if="canManage"
                            color="neutral"
                            variant="link"
                            size="xs"
                            icon="i-lucide-x"
                            class="p-0"
                            :aria-label="
                                trans('dj.songs.tags.remove', {
                                    name: tag.name,
                                })
                            "
                            :disabled="busy"
                            @click="remove(tag.id)"
                        />
                    </UBadge>

                    <USelectMenu
                        v-if="canManage && choices(category).length"
                        :model-value="noChoice"
                        :items="choices(category)"
                        value-key="value"
                        size="xs"
                        variant="ghost"
                        icon="i-lucide-plus"
                        trailing-icon=""
                        :placeholder="trans('dj.songs.tags.add')"
                        :aria-label="
                            trans('dj.songs.tags.add_to', {
                                category: category.label.toLowerCase(),
                            })
                        "
                        :search-input="{
                            placeholder: trans('dj.songs.tags.search'),
                        }"
                        :ui="{ content: 'min-w-48' }"
                        :disabled="busy"
                        @update:model-value="add"
                    >
                        <template #empty>
                            {{ trans('dj.songs.tags.no_results') }}
                        </template>
                    </USelectMenu>

                    <span
                        v-if="!canManage && !category.tags.length"
                        class="text-muted"
                    >
                        {{ trans('dj.songs.tags.none') }}
                    </span>
                </dd>
            </div>
        </dl>
    </UCard>
</template>

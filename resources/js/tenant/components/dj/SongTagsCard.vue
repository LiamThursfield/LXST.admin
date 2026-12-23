<script setup lang="ts">
import {
    accept,
    reject,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongAiTagController';
import {
    destroy,
    store,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongTagAssignmentController';
import { songTagSourceIcons } from '@/tenant/components/dj/songTagSources';
import type { SongTagCategoryData } from '@/types';

/**
 * A song's tags by category, each with where it came from, added and taken off in place. AI's can be
 * accepted or rejected one by one (taking one off rejects it), or together.
 */
const props = defineProps<{
    songId: number;
    categories: SongTagCategoryData[];
    canManage: boolean;
}>();

const { trans } = useTrans();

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

const uncheckedCount = computed(
    () =>
        props.categories
            .flatMap((category) => category.tags)
            .filter((tag) => tag.needs_review).length,
);

function acceptTag(tagId: number) {
    router.post(
        accept.url(),
        { song_ids: [props.songId], song_tag_ids: [tagId] },
        visit,
    );
}

function acceptAll() {
    router.post(accept.url(), { song_ids: [props.songId] }, visit);
}

function rejectAll() {
    router.post(reject.url(), { song_ids: [props.songId] }, visit);
}

/** Choosing the current energy level again clears it. */
function setLevel(category: SongTagCategoryData, tagId: number) {
    if (category.tags[0]?.id === tagId) {
        remove(tagId);
    } else {
        add(tagId);
    }
}

type SongTag = SongTagCategoryData['tags'][number];

/** Where a tag came from: a playlist by name, when it was one. */
function sourceOf(tag: SongTag): string {
    if (tag.needs_review) {
        return trans('dj.songs.tags.unchecked');
    }

    return tag.playlists.length
        ? trans('dj.songs.tags.from_playlist', {
              names: tag.playlists.join(', '),
          })
        : tag.source_label;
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

        <div
            v-if="canManage && uncheckedCount"
            class="mt-3 flex flex-wrap gap-2"
        >
            <UButton
                size="xs"
                icon="i-lucide-check"
                :label="trans('dj.songs.ai.accept')"
                :disabled="busy"
                @click="acceptAll"
            />
            <UButton
                size="xs"
                color="neutral"
                variant="outline"
                icon="i-lucide-x"
                :label="trans('dj.songs.ai.reject')"
                :disabled="busy"
                @click="rejectAll"
            />
        </div>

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
                    <span
                        v-if="category.tags[0]"
                        class="inline-flex items-center gap-1 text-xs"
                        :class="
                            category.tags[0].needs_review
                                ? 'text-primary'
                                : 'text-muted'
                        "
                    >
                        {{ sourceOf(category.tags[0]) }}
                        <UButton
                            v-if="category.tags[0].needs_review"
                            color="primary"
                            variant="link"
                            size="xs"
                            icon="i-lucide-check"
                            class="p-0"
                            :aria-label="
                                trans('dj.songs.tags.accept', {
                                    name: trans('dj.songs.tags.energy_short', {
                                        level: category.tags[0].name,
                                    }),
                                })
                            "
                            :disabled="busy"
                            @click="acceptTag(category.tags[0].id)"
                        />
                    </span>
                </dd>

                <dd v-else class="flex flex-wrap items-center gap-1.5">
                    <UBadge
                        v-for="tag in category.tags"
                        :key="tag.id"
                        :color="tag.needs_review ? 'primary' : 'neutral'"
                        variant="outline"
                        class="max-w-full"
                    >
                        <span class="shrink-0">
                            {{
                                category.is_single
                                    ? trans('dj.songs.tags.energy_level', {
                                          level: tag.name,
                                      })
                                    : tag.name
                            }}
                        </span>
                        <span
                            class="inline-flex min-w-0 items-center gap-1 font-normal"
                            :class="{ 'text-muted': !tag.needs_review }"
                        >
                            <UIcon
                                v-if="songTagSourceIcons[tag.source]"
                                :name="songTagSourceIcons[tag.source]!"
                                class="size-3 shrink-0"
                            />
                            <span class="truncate" :title="sourceOf(tag)">
                                {{ sourceOf(tag) }}
                            </span>
                        </span>
                        <UButton
                            v-if="canManage && tag.needs_review"
                            color="primary"
                            variant="link"
                            size="xs"
                            icon="i-lucide-check"
                            class="p-0"
                            :aria-label="
                                trans('dj.songs.tags.accept', {
                                    name: tag.name,
                                })
                            "
                            :disabled="busy"
                            @click="acceptTag(tag.id)"
                        />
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

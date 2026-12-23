<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import type { DropdownMenuItem } from '@nuxt/ui';
import { VueDraggable } from 'vue-draggable-plus';
import {
    merge,
    reorder,
    store,
    update,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongTagController';
import type { SongTagData, SongTagListData } from '@/types';

/**
 * One category of song tags: its tags in order, each with how many songs have it, and the ways to
 * change them
 */
const props = defineProps<{
    category: SongTagListData;
    canManage: boolean;
}>();

const { trans, transChoice } = useTrans();

// A copy to drag, as the order is saved afterwards
const tags = ref<SongTagData[]>([]);

watch(
    () => props.category.tags,
    (list) => (tags.value = [...list]),
    { immediate: true },
);

function saveOrder() {
    router.put(
        reorder.url(),
        {
            category: props.category.value,
            song_tag_ids: tags.value.map((tag) => tag.id),
        },
        { preserveScroll: true },
    );
}

/** Moves a tag up or down one, for those not dragging. */
function move(tag: SongTagData, by: -1 | 1) {
    const from = tags.value.findIndex((item) => item.id === tag.id);
    const list = [...tags.value];

    list.splice(from, 1);
    list.splice(from + by, 0, tag);
    tags.value = list;
    saveOrder();
}

const adding = useForm({ category: props.category.value, name: '' });

function add() {
    adding.submit(store(), {
        preserveScroll: true,
        onSuccess: () => adding.reset('name'),
    });
}

/** The tag being renamed or merged. It's kept while its modal closes. */
const current = ref<SongTagData | null>(null);

const renameOpen = ref(false);
const renaming = useForm({ name: '' });

function openRename(tag: SongTagData) {
    current.value = tag;
    renaming.name = tag.name;
    renaming.clearErrors();
    renameOpen.value = true;
}

function rename() {
    renaming.submit(update(current.value!.id), {
        preserveScroll: true,
        onSuccess: () => (renameOpen.value = false),
    });
}

const mergeOpen = ref(false);
const merging = useForm({ into_id: undefined as number | undefined });

function openMerge(tag: SongTagData) {
    current.value = tag;
    merging.into_id = undefined;
    merging.clearErrors();
    mergeOpen.value = true;
}

function submitMerge() {
    merging.submit(merge(current.value!.id), {
        preserveScroll: true,
        onSuccess: () => (mergeOpen.value = false),
    });
}

/** The tags another can be merged into. */
function mergeTargets(tag: SongTagData | null) {
    return props.category.tags
        .filter((other) => other.id !== tag?.id && !other.is_hidden)
        .map((other) => ({ label: other.name, value: other.id }));
}

function setHidden(tag: SongTagData, hidden: boolean) {
    router.patch(
        update.url(tag.id),
        { is_hidden: hidden },
        { preserveScroll: true },
    );
}

function menu(tag: SongTagData, index: number): DropdownMenuItem[][] {
    return [
        [
            {
                label: trans('dj.song_tags.rename'),
                icon: 'i-lucide-pencil',
                onSelect: () => openRename(tag),
            },
            {
                label: trans('dj.song_tags.merge'),
                icon: 'i-lucide-merge',
                disabled: !mergeTargets(tag).length,
                onSelect: () => openMerge(tag),
            },
            {
                label: trans(
                    tag.is_hidden ? 'dj.song_tags.show' : 'dj.song_tags.hide',
                ),
                icon: tag.is_hidden ? 'i-lucide-eye' : 'i-lucide-eye-off',
                onSelect: () => setHidden(tag, !tag.is_hidden),
            },
        ],
        [
            {
                label: trans('dj.song_tags.move_up'),
                icon: 'i-lucide-arrow-up',
                disabled: index === 0,
                onSelect: () => move(tag, -1),
            },
            {
                label: trans('dj.song_tags.move_down'),
                icon: 'i-lucide-arrow-down',
                disabled: index === tags.value.length - 1,
                onSelect: () => move(tag, 1),
            },
        ],
    ];
}
</script>

<template>
    <UCard variant="subtle">
        <h2 class="text-highlighted text-sm font-semibold">
            {{ category.label }}
        </h2>
        <p v-if="category.is_fixed" class="text-muted mt-1 text-sm">
            {{ trans('dj.song_tags.energy_help') }}
        </p>

        <p v-if="!tags.length" class="text-muted mt-3 text-sm">
            {{ trans('dj.song_tags.empty') }}
        </p>

        <VueDraggable
            v-model="tags"
            tag="ul"
            handle=".song-tag-drag-handle"
            :disabled="!canManage"
            :animation="150"
            class="divide-default mt-3 divide-y"
            @end="saveOrder"
        >
            <li
                v-for="(tag, index) in tags"
                :key="tag.id"
                class="flex min-h-10 items-center gap-2 py-1 text-sm"
            >
                <UIcon
                    v-if="canManage"
                    name="i-lucide-grip-vertical"
                    class="song-tag-drag-handle text-muted size-4 shrink-0 cursor-grab"
                    :aria-label="trans('dj.song_tags.drag', { name: tag.name })"
                />
                <span
                    class="wrap-anywhere min-w-0"
                    :class="tag.is_hidden ? 'text-muted' : 'text-highlighted'"
                >
                    {{ tag.name }}
                </span>
                <UBadge
                    v-if="tag.is_hidden"
                    color="neutral"
                    variant="subtle"
                    size="sm"
                    icon="i-lucide-eye-off"
                    :label="trans('dj.song_tags.hidden')"
                />

                <component
                    :is="tag.songs_count ? Link : 'span'"
                    :href="tag.songs_count ? tag.songs_url : undefined"
                    class="text-muted ms-auto shrink-0"
                    :class="{ 'hover:underline': tag.songs_count }"
                >
                    {{
                        transChoice('dj.song_tags.songs', tag.songs_count, {
                            count: tag.songs_count,
                        })
                    }}
                </component>

                <UDropdownMenu
                    v-if="canManage"
                    :items="menu(tag, index)"
                    :content="{ align: 'end' }"
                >
                    <UButton
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        icon="i-lucide-ellipsis"
                        :aria-label="
                            trans('dj.song_tags.actions_for', {
                                name: tag.name,
                            })
                        "
                    />
                </UDropdownMenu>
            </li>
        </VueDraggable>

        <form
            v-if="canManage"
            class="border-default mt-1 border-t pt-3"
            @submit.prevent="add"
        >
            <UFormField :error="adding.errors.name ?? adding.errors.category">
                <div class="flex gap-2">
                    <UInput
                        v-model="adding.name"
                        size="sm"
                        maxlength="60"
                        class="min-w-0 flex-1"
                        :placeholder="trans('dj.song_tags.fields.name')"
                        :aria-label="
                            trans('dj.song_tags.add_to', {
                                category: category.label.toLowerCase(),
                            })
                        "
                    />
                    <UButton
                        type="submit"
                        size="sm"
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-plus"
                        :label="trans('dj.song_tags.add')"
                        :disabled="!adding.name.trim()"
                        :loading="adding.processing"
                    />
                </div>
            </UFormField>
        </form>

        <UModal
            v-model:open="renameOpen"
            :title="
                trans('dj.song_tags.rename_title', {
                    name: current?.name ?? '',
                })
            "
        >
            <template #body>
                <form @submit.prevent="rename">
                    <UFormField
                        :label="trans('dj.song_tags.fields.name')"
                        :error="renaming.errors.name"
                        required
                    >
                        <UInput
                            v-model="renaming.name"
                            maxlength="60"
                            class="w-full"
                            autofocus
                        />
                    </UFormField>
                    <SubmitOnEnter />
                </form>
            </template>
            <template #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :label="trans('common.actions.cancel')"
                        @click="renameOpen = false"
                    />
                    <UButton
                        :label="trans('dj.song_tags.rename')"
                        :disabled="!renaming.name.trim()"
                        :loading="renaming.processing"
                        @click="rename"
                    />
                </div>
            </template>
        </UModal>

        <UModal
            v-model:open="mergeOpen"
            :title="
                trans('dj.song_tags.merge_title', {
                    name: current?.name ?? '',
                })
            "
            :description="
                trans('dj.song_tags.merge_help', {
                    name: current?.name ?? '',
                })
            "
        >
            <template #body>
                <UFormField
                    :label="trans('dj.song_tags.fields.into')"
                    :error="merging.errors.into_id"
                    required
                >
                    <USelectMenu
                        v-model="merging.into_id"
                        :items="mergeTargets(current)"
                        value-key="value"
                        class="w-full"
                        :placeholder="trans('dj.song_tags.search')"
                        :search-input="{
                            placeholder: trans('dj.song_tags.search'),
                        }"
                    />
                </UFormField>
            </template>
            <template #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :label="trans('common.actions.cancel')"
                        @click="mergeOpen = false"
                    />
                    <UButton
                        color="warning"
                        :label="trans('dj.song_tags.merge_submit')"
                        :disabled="!merging.into_id"
                        :loading="merging.processing"
                        @click="submitMerge"
                    />
                </div>
            </template>
        </UModal>
    </UCard>
</template>

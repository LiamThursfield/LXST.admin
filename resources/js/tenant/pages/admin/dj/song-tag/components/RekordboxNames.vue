<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import type { DropdownMenuItem } from '@nuxt/ui';
import {
    destroy,
    update,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongTagNameController';
import type { RekordboxNameData, SongTagListData } from '@/types';

/**
 * The My Tags and genres in the DJ's libraries, to say which song tags each means: ones on the list,
 * a new one, or none
 */
const props = defineProps<{
    names: RekordboxNameData[];
    categories: SongTagListData[];
    canManage: boolean;
}>();

const { trans, transChoice } = useTrans();

type Status = RekordboxNameData['status'];

const status = ref<Status>('unmatched');

const statuses = computed(() =>
    (['unmatched', 'matched', 'ignored'] as const).map((value) => ({
        value,
        label: trans(`enums.song_tag_name_status.${value}`),
        count: props.names.filter((name) => name.status === value).length,
    })),
);

const shown = computed(() =>
    props.names.filter((name) => name.status === status.value),
);

/** Each tag's name, with an energy level saying what it is. */
const tagNames = computed(
    () =>
        new Map(
            props.categories.flatMap((category) =>
                category.tags.map((tag) => [
                    tag.id,
                    category.is_fixed
                        ? trans('dj.songs.tags.energy_short', {
                              level: tag.name,
                          })
                        : tag.name,
                ]),
            ),
        ),
);

/** The name being changed. It's kept while its modal closes. */
const current = ref<RekordboxNameData | null>(null);

const chooseOpen = ref(false);
const choosing = useForm({ name: '', song_tag_ids: [] as number[] });

/** A tag to choose, or its category's heading, which has no value. */
type TagItem = { type?: 'label'; label: string; value?: number };

/** The tags still offered, and any hidden one the name already means, by category. */
const tagItems = computed<TagItem[][]>(() =>
    props.categories
        .map((category) => ({
            label: category.label,
            tags: category.tags.filter(
                (tag) =>
                    !tag.is_hidden || current.value?.tag_ids.includes(tag.id),
            ),
        }))
        .filter((group) => group.tags.length)
        .map((group) => [
            { type: 'label', label: group.label },
            ...group.tags.map((tag) => ({
                label: tagNames.value.get(tag.id) ?? tag.name,
                value: tag.id,
            })),
        ]),
);

function openChoose(name: RekordboxNameData) {
    current.value = name;
    choosing.name = name.name;
    choosing.song_tag_ids = [...name.tag_ids];
    choosing.clearErrors();
    chooseOpen.value = true;
}

function choose() {
    choosing.submit(update(), {
        preserveScroll: true,
        onSuccess: () => (chooseOpen.value = false),
    });
}

const createOpen = ref(false);
const creating = useForm({
    name: '',
    new_tag: { category: 'genre', name: '' },
});

const newTagCategories = computed(() =>
    props.categories
        .filter((category) => !category.is_fixed)
        .map((category) => ({ value: category.value, label: category.label })),
);

function openCreate(name: RekordboxNameData) {
    current.value = name;
    creating.name = name.name;
    creating.new_tag = { category: 'genre', name: name.name };
    creating.clearErrors();
    createOpen.value = true;
}

function create() {
    creating.submit(update(), {
        preserveScroll: true,
        onSuccess: () => (createOpen.value = false),
    });
}

function ignore(name: RekordboxNameData) {
    router.put(
        update.url(),
        { name: name.name, is_ignored: true },
        { preserveScroll: true },
    );
}

function reset(name: RekordboxNameData) {
    router.delete(destroy.url(), {
        data: { name: name.name },
        preserveScroll: true,
    });
}

function menu(name: RekordboxNameData): DropdownMenuItem[] {
    return [
        {
            label: trans('dj.song_tags.names.create'),
            icon: 'i-lucide-plus',
            onSelect: () => openCreate(name),
        },
        ...(name.status === 'ignored'
            ? []
            : [
                  {
                      label: trans('dj.song_tags.names.ignore'),
                      icon: 'i-lucide-eye-off',
                      onSelect: () => ignore(name),
                  },
              ]),
        ...(name.is_saved
            ? [
                  {
                      label: trans('dj.song_tags.names.reset'),
                      icon: 'i-lucide-undo-2',
                      onSelect: () => reset(name),
                  },
              ]
            : []),
    ];
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <p class="text-muted max-w-3xl text-sm">
            {{ trans('dj.song_tags.names.description') }}
        </p>

        <p v-if="!names.length" class="text-muted text-sm">
            {{ trans('dj.song_tags.names.empty') }}
        </p>

        <template v-else>
            <div
                class="flex flex-wrap gap-2"
                role="group"
                :aria-label="trans('dj.song_tags.names.show')"
            >
                <UButton
                    v-for="option in statuses"
                    :key="option.value"
                    size="sm"
                    color="neutral"
                    :variant="status === option.value ? 'solid' : 'outline'"
                    :label="`${option.label} (${option.count})`"
                    :aria-pressed="status === option.value"
                    @click="status = option.value"
                />
            </div>

            <UCard variant="subtle" :ui="{ body: 'py-2 sm:py-2' }">
                <p v-if="!shown.length" class="text-muted py-2 text-sm">
                    {{ trans(`dj.song_tags.names.none.${status}`) }}
                </p>

                <ul v-else class="divide-default divide-y">
                    <li
                        v-for="name in shown"
                        :key="name.key"
                        class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm"
                    >
                        <div class="min-w-0 flex-1 basis-40">
                            <p class="text-highlighted wrap-anywhere">
                                {{ name.name }}
                            </p>
                            <p class="text-muted text-xs">
                                {{
                                    transChoice(
                                        'dj.song_tags.songs',
                                        name.songs_count,
                                        { count: name.songs_count },
                                    )
                                }}
                            </p>
                        </div>

                        <div
                            v-if="name.tag_ids.length"
                            class="flex min-w-0 flex-1 basis-40 flex-wrap gap-1"
                        >
                            <UBadge
                                v-for="id in name.tag_ids"
                                :key="id"
                                color="neutral"
                                variant="subtle"
                                :label="tagNames.get(id)"
                            />
                        </div>

                        <div v-if="canManage" class="flex items-center gap-1">
                            <UButton
                                size="sm"
                                color="neutral"
                                variant="outline"
                                :label="
                                    trans(
                                        name.status === 'matched'
                                            ? 'dj.song_tags.names.change'
                                            : 'dj.song_tags.names.choose',
                                    )
                                "
                                :aria-label="
                                    trans('dj.song_tags.names.choose_title', {
                                        name: name.name,
                                    })
                                "
                                @click="openChoose(name)"
                            />
                            <UDropdownMenu
                                :items="menu(name)"
                                :content="{ align: 'end' }"
                            >
                                <UButton
                                    size="sm"
                                    color="neutral"
                                    variant="ghost"
                                    icon="i-lucide-ellipsis"
                                    :aria-label="
                                        trans('dj.song_tags.actions_for', {
                                            name: name.name,
                                        })
                                    "
                                />
                            </UDropdownMenu>
                        </div>
                    </li>
                </ul>
            </UCard>
        </template>

        <UModal
            v-model:open="chooseOpen"
            :title="
                trans('dj.song_tags.names.choose_title', {
                    name: current?.name ?? '',
                })
            "
            :description="
                trans('dj.song_tags.names.choose_help', {
                    name: current?.name ?? '',
                })
            "
        >
            <template #body>
                <UFormField
                    :label="trans('dj.song_tags.names.fields.tags')"
                    :error="
                        choosing.errors.song_tag_ids ??
                        Object.values(choosing.errors)[0]
                    "
                >
                    <USelectMenu
                        v-model="choosing.song_tag_ids"
                        :items="tagItems"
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
            </template>
            <template #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :label="trans('common.actions.cancel')"
                        @click="chooseOpen = false"
                    />
                    <UButton
                        :label="trans('common.actions.save')"
                        :disabled="!choosing.song_tag_ids.length"
                        :loading="choosing.processing"
                        @click="choose"
                    />
                </div>
            </template>
        </UModal>

        <UModal
            v-model:open="createOpen"
            :title="
                trans('dj.song_tags.names.create_title', {
                    name: current?.name ?? '',
                })
            "
            :description="
                trans('dj.song_tags.names.create_help', {
                    name: current?.name ?? '',
                })
            "
        >
            <template #body>
                <form class="flex flex-col gap-4" @submit.prevent="create">
                    <UFormField
                        :label="trans('dj.song_tags.fields.category')"
                        :error="creating.errors['new_tag.category']"
                        required
                    >
                        <USelect
                            v-model="creating.new_tag.category"
                            :items="newTagCategories"
                            class="w-full"
                        />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.song_tags.fields.name')"
                        :error="
                            creating.errors['new_tag.name'] ??
                            creating.errors.name
                        "
                        required
                    >
                        <UInput
                            v-model="creating.new_tag.name"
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
                        @click="createOpen = false"
                    />
                    <UButton
                        :label="trans('dj.song_tags.add')"
                        :disabled="!creating.new_tag.name.trim()"
                        :loading="creating.processing"
                        @click="create"
                    />
                </div>
            </template>
        </UModal>
    </div>
</template>

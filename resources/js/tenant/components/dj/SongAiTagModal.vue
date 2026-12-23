<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    reject,
    undo,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongAiTagController';

/**
 * Confirms rejecting or undoing the unchecked AI tags on some songs. Without songs, it undoes those on
 * every song, from a chosen day on.
 */
const props = defineProps<{
    mode: 'reject' | 'undo';
    songIds: number[] | null;
    /** The days AI added tags, latest first, each with how many were added from then on. */
    days?: Array<{ date: string; tags_count: number }>;
}>();

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ saved: [] }>();

const { trans, transChoice } = useTrans();

const since = ref<string>();

/** Every day but the first, which is the same as undoing them all. */
const sinceItems = computed(() => {
    const days = props.days ?? [];
    const first = days.at(-1);
    const label = (key: string, count: number, date = '') =>
        transChoice(`dj.songs.ai.${key}`, count, { count, date });

    return [
        ...days.slice(0, -1).map((day) => ({
            value: day.date,
            label: label(
                'since',
                day.tags_count,
                new Date(`${day.date}T12:00:00`).toLocaleDateString(undefined, {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                }),
            ),
        })),
        ...(first
            ? [{ value: 'all', label: label('all', first.tags_count) }]
            : []),
    ];
});

const form = useForm({});

watch(open, (isOpen) => {
    if (isOpen) {
        since.value = sinceItems.value[0]?.value;
        form.clearErrors();
    }
});

const error = computed(() => Object.values(form.errors)[0] as string);

const title = computed(() =>
    props.songIds
        ? transChoice(`dj.songs.ai.${props.mode}_title`, props.songIds.length, {
              count: props.songIds.length,
          })
        : trans('dj.songs.ai.undo_since_title'),
);

function submit() {
    form.transform(() =>
        props.songIds
            ? { song_ids: props.songIds }
            : since.value === 'all'
              ? { all: true }
              : { since: since.value },
    ).submit(props.mode === 'reject' ? reject() : undo(), {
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
        :title="title"
        :description="trans(`dj.songs.ai.${mode}_help`)"
    >
        <template v-if="!songIds || error" #body>
            <UFormField
                v-if="!songIds"
                :label="trans('dj.songs.ai.fields.since')"
                :error="error"
            >
                <USelect v-model="since" :items="sinceItems" class="w-full" />
            </UFormField>
            <p v-else class="text-error text-sm">{{ error }}</p>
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
                    color="warning"
                    :disabled="!songIds && !since"
                    :loading="form.processing"
                    :label="trans(`dj.songs.ai.${mode}`)"
                    @click="submit"
                />
            </div>
        </template>
    </UModal>
</template>

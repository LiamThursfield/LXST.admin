<script setup lang="ts">
import { useForm, useHttp } from '@inertiajs/vue3';
import {
    deletePreview,
    destroy,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongBulkController';

/**
 * Deletes the ticked songs, saying first which are kept and what else would be deleted
 */
const props = defineProps<{
    songIds: number[];
}>();

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ deleted: [] }>();

const { trans, transChoice } = useTrans();

type Preview = {
    deletable: number;
    /** Songs still in a library, which can't be deleted. */
    kept: number;
    counts: { plays: number; setlists: number; requests: number; tags: number };
};

const preview = ref<Preview | null>(null);
const previewFailed = ref(false);
const previewRequest = useHttp({ song_ids: [] as number[] });

const form = useForm({ song_ids: [] as number[] });

/** Which opening of the modal a preview is for, so a slow one never shows for other songs. */
let opening = 0;

async function loadPreview() {
    const current = ++opening;
    let result: Preview | undefined;

    preview.value = null;
    previewFailed.value = false;
    previewRequest.song_ids = props.songIds;

    try {
        // Nothing comes back from a failed validation, e.g. a song was already deleted
        result = (await previewRequest.post(deletePreview.url())) as
            Preview | undefined;
    } catch {
        result = undefined;
    }

    if (current === opening) {
        preview.value = result ?? null;
        previewFailed.value = !result;
    }
}

watch(open, (isOpen) => {
    if (isOpen) {
        form.clearErrors();
        loadPreview();
    }
});

const alsoDeleted = computed(() => {
    const counts = preview.value?.counts;

    if (!counts) {
        return [];
    }

    return [
        { key: 'dj.songs.delete.plays', count: counts.plays },
        { key: 'dj.songs.bulk.delete_setlists', count: counts.setlists },
        { key: 'dj.songs.delete.requests', count: counts.requests },
        { key: 'dj.songs.delete.tags', count: counts.tags },
    ]
        .filter(({ count }) => count)
        .map(({ key, count }) => transChoice(key, count));
});

const error = computed(() =>
    previewFailed.value
        ? trans('dj.songs.bulk.preview_failed')
        : Object.values(form.errors)[0],
);

function submit() {
    form.song_ids = props.songIds;

    form.submit(destroy(), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            emit('deleted');
        },
    });
}
</script>

<template>
    <UModal
        v-model:open="open"
        :title="transChoice('dj.songs.bulk.delete_title', songIds.length)"
    >
        <template #body>
            <div class="flex flex-col gap-3 text-sm">
                <UAlert
                    v-if="error"
                    color="error"
                    variant="subtle"
                    icon="i-lucide-circle-alert"
                    :description="error"
                />

                <template v-if="preview">
                    <p v-if="preview.deletable">
                        {{
                            transChoice(
                                'dj.songs.bulk.confirm_delete',
                                preview.deletable,
                            )
                        }}
                    </p>
                    <template v-if="alsoDeleted.length">
                        <p>{{ trans('dj.songs.delete.also') }}</p>
                        <ul class="list-disc ps-5">
                            <li v-for="line in alsoDeleted" :key="line">
                                {{ line }}
                            </li>
                        </ul>
                    </template>
                    <UAlert
                        v-if="preview.kept"
                        color="warning"
                        variant="subtle"
                        icon="i-lucide-library"
                        :description="
                            transChoice('dj.songs.bulk.will_keep', preview.kept)
                        "
                    />
                </template>
                <USkeleton v-else-if="!previewFailed" class="h-5 w-3/4" />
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
                    color="error"
                    :disabled="!preview?.deletable"
                    :loading="form.processing"
                    :label="trans('common.actions.delete')"
                    @click="submit"
                />
            </div>
        </template>
    </UModal>
</template>

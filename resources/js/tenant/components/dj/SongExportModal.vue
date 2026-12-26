<script setup lang="ts">
import exportSongs from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongExportController';

/** Downloads the whole song library as JSON, and says what's in the file. */
const open = defineModel<boolean>('open', { default: false });

const { trans } = useTrans();
</script>

<template>
    <UModal
        v-model:open="open"
        :title="trans('dj.songs.export.title')"
        :description="trans('dj.songs.export.help')"
    >
        <template #body>
            <div class="flex flex-col gap-4 text-sm">
                <p>{{ trans('dj.songs.export.contents') }}</p>
                <UAlert
                    color="warning"
                    variant="subtle"
                    icon="i-lucide-history"
                    :description="trans('dj.songs.export.play_history')"
                />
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
                    as="a"
                    :href="exportSongs.url()"
                    download
                    icon="i-lucide-download"
                    :label="trans('dj.songs.export.download')"
                />
            </div>
        </template>
    </UModal>
</template>

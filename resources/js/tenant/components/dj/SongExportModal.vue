<script setup lang="ts">
import exportSongs from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongExportController';
import rekordbox from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SongRekordboxController';
import RekordboxImportSteps from '@/tenant/components/dj/RekordboxImportSteps.vue';
import type { SongRekordboxExportData } from '@/types';

/**
 * Downloads the songs the list is filtered to as a playlist for Rekordbox, or the whole library as
 * JSON, and says what's in the file.
 */
const props = defineProps<{
    /** The list's filters and order, as it was loaded with them. */
    filter: Record<string, string | number | boolean | Array<string | number>>;
    sort: string;
    /** A name for the playlist, from the filters, if they suggest one. */
    suggestedName?: string;
    /** What the playlist would have for each library, once loaded. */
    exports?: SongRekordboxExportData[];
}>();

const open = defineModel<boolean>('open', { default: false });

const { trans, transChoice } = useTrans();

const label = (key: string) => trans(`dj.songs.export.${key}`);

const format = ref<'rekordbox' | 'json'>('rekordbox');

const formatItems = (['rekordbox', 'json'] as const).map((value) => ({
    value,
    label: label(`formats.${value}`),
    description: label(`formats.${value}_help`),
}));

const name = ref('');
const loading = ref(false);
const chosenId = ref<number>();

const chosen = computed(
    () =>
        props.exports?.find(
            ({ library_id }) => library_id === chosenId.value,
        ) ?? props.exports?.[0],
);

const libraryItems = computed(() =>
    (props.exports ?? []).map(({ library_id, library }) => ({
        value: library_id,
        label: library,
    })),
);

// The songs may have changed since it was last open, so they're counted each time
watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    name.value = props.suggestedName || label('rekordbox.default_name');
    router.reload({
        only: ['rekordboxExports'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
});

const downloadUrl = computed(() => {
    if (format.value === 'json') {
        return exportSongs.url();
    }

    return chosen.value && !loading.value
        ? rekordbox.url(chosen.value.library_id, {
              query: {
                  name: name.value,
                  filter: props.filter,
                  sort: props.sort,
              },
          })
        : undefined;
});
</script>

<template>
    <UModal v-model:open="open" :title="label('title')">
        <template #body>
            <div class="flex flex-col gap-6">
                <URadioGroup
                    v-model="format"
                    :items="formatItems"
                    :legend="label('format')"
                />

                <div class="border-primary flex flex-col gap-6 border-l-2 pl-4">
                    <template v-if="format === 'json'">
                        <p class="text-sm">{{ label('contents') }}</p>
                        <UAlert
                            color="warning"
                            variant="subtle"
                            icon="i-lucide-history"
                            :description="label('play_history')"
                        />
                    </template>

                    <div v-else-if="loading" class="flex flex-col gap-3">
                        <USkeleton class="h-8 w-full" />
                        <USkeleton class="h-4 w-2/3" />
                    </div>

                    <template v-else-if="chosen">
                        <UFormField :label="label('rekordbox.name')">
                            <UInput
                                v-model="name"
                                class="w-full"
                                maxlength="255"
                            />
                        </UFormField>

                        <UFormField
                            v-if="libraryItems.length > 1"
                            :label="trans('dj.setlists.rekordbox.library')"
                            :help="trans('dj.setlists.rekordbox.library_help')"
                        >
                            <USelect
                                :model-value="chosen.library_id"
                                :items="libraryItems"
                                class="w-full"
                                @update:model-value="
                                    (id) => (chosenId = Number(id))
                                "
                            />
                        </UFormField>

                        <div class="flex flex-col gap-2 text-sm">
                            <p>
                                {{
                                    transChoice(
                                        chosen.tracks_count > chosen.songs_count
                                            ? 'dj.songs.export.rekordbox.songs_with_copies'
                                            : 'dj.songs.export.rekordbox.songs',
                                        chosen.songs_count,
                                        {
                                            count: chosen.songs_count,
                                            tracks: chosen.tracks_count,
                                        },
                                    )
                                }}
                            </p>
                            <p v-if="chosen.left_out_count">
                                {{
                                    transChoice(
                                        'dj.songs.export.rekordbox.left_out',
                                        chosen.left_out_count,
                                        { count: chosen.left_out_count },
                                    )
                                }}
                            </p>
                        </div>

                        <RekordboxImportSteps />

                        <p class="text-sm">{{ label('rekordbox.my_tag') }}</p>
                    </template>

                    <p v-else class="text-sm">{{ label('rekordbox.none') }}</p>
                </div>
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
                    v-if="downloadUrl"
                    :href="downloadUrl"
                    external
                    download
                    icon="i-lucide-download"
                    :label="label('download')"
                />
            </div>
        </template>
    </UModal>
</template>

<script setup lang="ts">
import rekordbox from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistRekordboxController';
import type { RekordboxExportData } from '@/types';

/** Downloads a setlist as a playlist for Rekordbox, and says how to import it. */
const props = defineProps<{
    setlistId: number;
    /** What the playlist would have for each library, the one with the most songs first. */
    exports: RekordboxExportData[];
}>();

const open = defineModel<boolean>('open', { default: false });

const { trans, transChoice } = useTrans();

const label = (key: string) => trans(`dj.setlists.rekordbox.${key}`);

const chosenId = ref<number>();

const chosen = computed(
    () =>
        props.exports.find(({ library_id }) => library_id === chosenId.value) ??
        props.exports[0],
);

const libraryItems = computed(() =>
    props.exports.map(({ library_id, library }) => ({
        value: library_id,
        label: library,
    })),
);

const steps = ['file', 'show', 'import', 'no'];
</script>

<template>
    <UModal
        v-model:open="open"
        :title="label('title')"
        :description="label('help')"
    >
        <template #body>
            <div v-if="chosen" class="flex flex-col gap-6">
                <UFormField
                    v-if="exports.length > 1"
                    :label="label('library')"
                    :help="label('library_help')"
                >
                    <USelect
                        :model-value="chosen.library_id"
                        :items="libraryItems"
                        class="w-full"
                        @update:model-value="(id) => (chosenId = Number(id))"
                    />
                </UFormField>

                <div class="flex flex-col gap-2 text-sm">
                    <p>
                        {{
                            transChoice(
                                'dj.setlists.rekordbox.songs',
                                chosen.count,
                                { count: chosen.count },
                            )
                        }}
                    </p>
                    <template v-if="chosen.left_out.length">
                        <p>
                            {{
                                transChoice(
                                    'dj.setlists.rekordbox.left_out',
                                    chosen.left_out.length,
                                    { count: chosen.left_out.length },
                                )
                            }}
                        </p>
                        <ul
                            class="text-muted max-h-40 list-disc overflow-y-auto pl-5"
                        >
                            <li
                                v-for="(song, index) in chosen.left_out"
                                :key="index"
                            >
                                {{ song }}
                            </li>
                        </ul>
                    </template>
                </div>

                <div class="flex flex-col gap-2 text-sm">
                    <p class="text-highlighted font-medium">
                        {{ label('steps_title') }}
                    </p>
                    <ol class="flex list-decimal flex-col gap-1 pl-5">
                        <li v-for="step in steps" :key="step">
                            {{ label(`steps.${step}`) }}
                        </li>
                    </ol>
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
                    v-if="chosen"
                    as="a"
                    :href="
                        rekordbox.url({
                            setlist: setlistId,
                            library: chosen.library_id,
                        })
                    "
                    download
                    icon="i-lucide-download"
                    :label="label('download')"
                />
            </div>
        </template>
    </UModal>
</template>

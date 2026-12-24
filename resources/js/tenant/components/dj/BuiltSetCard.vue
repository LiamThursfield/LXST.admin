<script setup lang="ts">
import { clock } from '@/tenant/components/dj/clock';
import SetlistTransition from '@/tenant/components/dj/SetlistTransition.vue';
import type { BuiltSetData } from '@/types';

/**
 * A built set in running order, with how each song mixes into the next. Songs can be ticked to keep
 * while the rest are replaced.
 */
defineProps<{
    set: BuiltSetData;
    /** Whether the rules it was built by look at keys. */
    ratesKeys: boolean;
    /** Whether what to build from has changed since. */
    isOutdated: boolean;
    building: boolean;
}>();

defineEmits<{ build: []; fill: []; save: [] }>();

const kept = defineModel<number[]>('kept', { required: true });

const { trans, transChoice } = useTrans();

function toggle(id: number, isKept: boolean) {
    kept.value = isKept
        ? [...kept.value, id]
        : kept.value.filter((keptId) => keptId !== id);
}
</script>

<template>
    <UPageCard
        :title="trans('dj.setlists.builder.result.title')"
        :description="
            [
                trans('dj.setlists.builder.result.summary', {
                    songs: set.songs.length,
                    length: clock(set.length),
                }),
                transChoice(
                    set.is_from_reply
                        ? 'dj.setlists.builder.result.from_reply'
                        : 'dj.setlists.builder.result.matching',
                    set.matching_count,
                    { count: set.matching_count },
                ),
            ].join('. ')
        "
        variant="subtle"
    >
        <UAlert
            v-for="warning in set.warnings"
            :key="warning"
            color="warning"
            variant="subtle"
            icon="i-lucide-triangle-alert"
            :description="warning"
        />
        <UAlert
            v-if="isOutdated"
            color="neutral"
            variant="subtle"
            icon="i-lucide-info"
            :description="trans('dj.setlists.builder.result.changed')"
        />

        <template v-if="set.songs.length">
            <p class="text-muted text-sm">
                {{ trans('dj.setlists.builder.result.keep_help') }}
            </p>

            <ol class="flex flex-col">
                <li v-for="(song, index) in set.songs" :key="song.id">
                    <SetlistTransition
                        v-if="index > 0"
                        :transition="set.mixes[index - 1]"
                        :rates-keys="ratesKeys"
                    />
                    <div class="flex items-start gap-3 py-2">
                        <span
                            class="text-muted w-5 shrink-0 text-end text-sm tabular-nums leading-6"
                        >
                            {{ index + 1 }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-x-2">
                                <span class="text-highlighted font-medium">
                                    {{ song.title }}
                                </span>
                                <span class="text-muted text-sm">
                                    {{ song.artist }}
                                </span>
                            </p>
                            <p class="text-muted text-xs tabular-nums">
                                {{
                                    [
                                        clock(song.starts_at),
                                        song.bpm && `${song.bpm} BPM`,
                                        song.key?.value,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </p>
                            <p v-if="song.copy" class="text-muted text-xs">
                                {{
                                    trans('dj.setlists.builder.result.copy', {
                                        title: [
                                            song.copy.title,
                                            song.copy.service ??
                                                trans(
                                                    'dj.setlists.copies.file',
                                                ),
                                        ].join(' · '),
                                    })
                                }}
                            </p>
                        </div>
                        <UBadge
                            v-if="song.is_must_play"
                            color="success"
                            variant="subtle"
                            class="shrink-0"
                        >
                            {{ trans('dj.setlists.builder.result.must_play') }}
                        </UBadge>
                        <UCheckbox
                            v-else
                            :model-value="kept.includes(song.id)"
                            :label="trans('dj.setlists.builder.result.keep')"
                            :aria-label="
                                trans('dj.setlists.builder.result.keep_song', {
                                    title: song.title,
                                })
                            "
                            class="shrink-0"
                            @update:model-value="
                                (value) => toggle(song.id, value === true)
                            "
                        />
                    </div>
                </li>
            </ol>
        </template>

        <p
            v-if="set.is_from_reply && set.is_short"
            class="text-muted text-end text-sm"
        >
            {{ trans('dj.setlists.builder.result.fill_help') }}
        </p>
        <div class="flex flex-wrap justify-end gap-2">
            <UButton
                v-if="set.is_from_reply && set.is_short"
                color="neutral"
                variant="outline"
                icon="i-lucide-list-plus"
                :disabled="building"
                :label="trans('dj.setlists.builder.result.fill')"
                @click="$emit('fill')"
            />
            <!-- Building an AI's songs again would only give the same set -->
            <UButton
                v-if="!set.is_from_reply || kept.length"
                color="neutral"
                variant="outline"
                icon="i-lucide-refresh-cw"
                :loading="building"
                :label="
                    kept.length
                        ? trans('dj.setlists.builder.rebuild', {
                              count: kept.length,
                          })
                        : trans('dj.setlists.builder.build_again')
                "
                @click="$emit('build')"
            />
            <UButton
                v-if="set.songs.length"
                icon="i-lucide-save"
                :disabled="building"
                :label="trans('dj.setlists.builder.save.action')"
                @click="$emit('save')"
            />
        </div>
    </UPageCard>
</template>

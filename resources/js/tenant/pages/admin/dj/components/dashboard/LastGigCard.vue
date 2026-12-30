<script setup lang="ts">
import { formatDate } from './format';
import type { LastGig } from './types';
import { useSetLength } from './useSetLength';

const props = defineProps<{ gig: LastGig }>();

const { trans } = useTrans();
const setLength = useSetLength();

const tiles = computed(() => [
    { key: 'tracks', value: String(props.gig.tracks) },
    { key: 'length', value: setLength(props.gig.minutes) },
    { key: 'bpm', value: String(props.gig.bpm ?? '–') },
    // Nothing to compare with without an earlier set at the venue
    ...(props.gig.repeated === null
        ? []
        : [{ key: 'repeated', value: `${props.gig.repeated}%` }]),
]);
</script>

<template>
    <UPageCard variant="subtle" :ui="{ container: 'gap-4' }">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <h2 class="text-muted text-sm font-medium uppercase">
                    {{ trans('dj.dashboard.last_gig.title') }}
                </h2>
                <p class="text-highlighted break-words font-semibold">
                    {{ gig.name }}
                </p>
                <p class="text-muted text-sm">
                    <template v-if="gig.venue">{{ gig.venue }} · </template>
                    {{ formatDate(gig.starts_at, gig.timezone) }}
                </p>
            </div>
            <UButton
                as="Link"
                :href="gig.stats_url"
                color="neutral"
                variant="subtle"
                icon="i-lucide-chart-line"
                :label="trans('dj.dashboard.stats')"
            />
        </div>
        <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div
                v-for="tile in tiles"
                :key="tile.key"
                :title="
                    tile.key === 'repeated'
                        ? trans('dj.dashboard.last_gig.repeated_help')
                        : undefined
                "
            >
                <dt class="text-muted text-sm">
                    {{ trans(`dj.dashboard.last_gig.${tile.key}`) }}
                </dt>
                <dd class="text-highlighted text-2xl font-semibold">
                    {{ tile.value }}
                </dd>
            </div>
        </dl>
    </UPageCard>
</template>

<script setup lang="ts">
import ULink from '@nuxt/ui/components/Link.vue';
import type { ToSortRow } from './types';

defineProps<{ rows: ToSortRow[] }>();

const { trans, transChoice } = useTrans();
</script>

<template>
    <UPageCard variant="subtle" :ui="{ container: 'gap-2' }">
        <h2 class="text-muted text-sm font-medium uppercase">
            {{ trans('dj.dashboard.to_sort.title') }}
        </h2>
        <ul class="divide-default flex flex-col divide-y">
            <li v-for="row in rows" :key="row.key">
                <ULink :to="row.url" class="flex items-center gap-3 py-3">
                    <span
                        class="text-highlighted min-w-10 text-2xl font-semibold tabular-nums"
                    >
                        {{ row.count }}{{ row.capped ? '+' : '' }}
                    </span>
                    <span class="flex-1 text-sm">
                        {{
                            transChoice(
                                `dj.dashboard.to_sort.${row.key}`,
                                row.count,
                            )
                        }}
                    </span>
                    <UIcon
                        name="i-lucide-chevron-right"
                        class="size-4 shrink-0"
                    />
                </ULink>
            </li>
        </ul>
    </UPageCard>
</template>

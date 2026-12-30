<script setup lang="ts">
import { Deferred, Head, usePoll } from '@inertiajs/vue3';
import ULink from '@nuxt/ui/components/Link.vue';
import UProgress from '@nuxt/ui/components/Progress.vue';
import LastGigCard from './components/dashboard/LastGigCard.vue';
import RepeatsCard from './components/dashboard/RepeatsCard.vue';
import TopCard from './components/dashboard/TopCard.vue';
import ToSortCard from './components/dashboard/ToSortCard.vue';
import type {
    DashboardTop,
    LastGig,
    Tagging,
    ToSortRow,
    VenueRepeats,
} from './components/dashboard/types';

const props = defineProps<{
    top: DashboardTop;
    /** Each is null without permission to see it; loaded after the page otherwise */
    toSort?: ToSortRow[] | null;
    tagging?: Tagging | null;
    lastGig?: LastGig | null;
    repeats?: VenueRepeats | null;
    annualDropUrl: string | null;
}>();

const { trans } = useTrans();
const numberFormat = new Intl.NumberFormat();

// Keeps up while a gig's on
const { start, stop } = usePoll(30000, { only: ['top'] }, { autoStart: false });

watch(
    () => props.top.state === 'live',
    (live) => (live ? start() : stop()),
    { immediate: true },
);

// The top card has the row to itself unless there's something to sort, or there might be
const hasToSort = computed(
    () => props.toSort !== null && props.toSort?.length !== 0,
);
</script>

<template>
    <UDashboardPanel>
        <template #header>
            <UDashboardNavbar :title="trans('dj.dashboard.title')">
                <template #leading>
                    <UDashboardSidebarCollapse as="button" :disabled="false" />
                </template>
                <template v-if="annualDropUrl" #right>
                    <UButton
                        as="Link"
                        :href="annualDropUrl"
                        color="neutral"
                        variant="ghost"
                        icon="i-lucide-sparkles"
                        :label="trans('dj.dashboard.annual_drop')"
                    />
                </template>
            </UDashboardNavbar>
        </template>

        <template #body>
            <Head :title="trans('dj.dashboard.title')" />

            <div class="flex flex-col gap-4 sm:gap-6">
                <div class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-3">
                    <TopCard
                        :top="top"
                        :class="hasToSort ? 'lg:col-span-2' : 'lg:col-span-3'"
                    />
                    <Deferred v-if="hasToSort" data="toSort">
                        <template #fallback>
                            <USkeleton class="h-44" />
                        </template>
                        <ToSortCard v-if="toSort" :rows="toSort" />
                    </Deferred>
                </div>

                <Deferred v-if="lastGig !== null" data="lastGig">
                    <template #fallback>
                        <USkeleton class="h-44" />
                    </template>
                    <LastGigCard v-if="lastGig" :gig="lastGig" />
                </Deferred>

                <Deferred v-if="repeats !== null" data="repeats">
                    <template #fallback>
                        <USkeleton class="h-64" />
                    </template>
                    <RepeatsCard v-if="repeats" :repeats="repeats" />
                </Deferred>

                <Deferred v-if="tagging !== null" data="tagging">
                    <template #fallback>
                        <USkeleton class="h-8" />
                    </template>
                    <div
                        v-if="tagging"
                        class="text-muted flex flex-col gap-1 text-xs"
                    >
                        <ULink :to="tagging.url" class="self-start">
                            {{
                                trans('dj.dashboard.tagging.label', {
                                    tagged: numberFormat.format(tagging.tagged),
                                    total: numberFormat.format(tagging.total),
                                })
                            }}
                        </ULink>
                        <UProgress
                            :model-value="tagging.tagged"
                            :max="tagging.total"
                            size="xs"
                            :aria-label="trans('dj.dashboard.tagging.songs')"
                        />
                    </div>
                </Deferred>
            </div>
        </template>
    </UDashboardPanel>
</template>

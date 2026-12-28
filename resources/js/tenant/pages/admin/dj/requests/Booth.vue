<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
// Imported explicitly, as the generated component types don't include UTabs
import UTabs from '@nuxt/ui/components/Tabs.vue';
import { index } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/RequestQueueController';
import BoothLayout from '@/layouts/BoothLayout.vue';
import LiveSuggestions from '@/tenant/components/dj/LiveSuggestions.vue';
import PlayedSongs from '@/tenant/components/dj/PlayedSongs.vue';
import RequestCard from '@/tenant/components/dj/RequestCard.vue';
import RequestModeControl from '@/tenant/components/dj/RequestModeControl.vue';
import { songsPlayed } from '@/tenant/components/dj/songsPlayed';
import { useRequestQueue } from '@/tenant/composables/dj/useRequestQueue';
import type {
    GigPlayData,
    LiveSuggestionSetup,
    PlayingSongData,
    RequestQueueData,
    RequestQueueGig,
    SelectItem,
} from '@/types';

defineOptions({ layout: BoothLayout });

const props = defineProps<{
    gig: RequestQueueGig | null;
    requests: RequestQueueData | null;
    gigs: SelectItem[];
    /** The latest song reported, if any. */
    playing: PlayingSongData | null;
    /** Everything played, latest first, or null when the user can't see the library. */
    plays: GigPlayData[] | null;
    /** Null when there's no gig, or the user can't see the library to suggest from. */
    suggestionOptions: LiveSuggestionSetup | null;
}>();

const { trans } = useTrans();
const { busy, setStatus, setMode } = useRequestQueue(
    () => props.gig,
    ['playing', 'plays'],
);

const exitUrl = computed(() =>
    index.url(props.gig ? { query: { gig: props.gig.id } } : {}),
);

const played = computed(() =>
    songsPlayed(props.plays ?? [], props.requests?.played ?? []),
);

// On a phone, there's only room for one at a time. Otherwise, what to play next always shows, beside
// either of the others.
const tab = ref<'requests' | 'next' | 'played'>('requests');
const sideTab = computed({
    get: () => (tab.value === 'played' ? 'played' : 'requests'),
    set: (value) => {
        tab.value = value;
    },
});

const sideTabs = computed(() => [
    {
        value: 'requests',
        label: trans('dj.queue.title'),
        badge: props.requests?.pending.length || undefined,
    },
    {
        value: 'played',
        label: trans('dj.queue.history.title'),
        badge: played.value.length || undefined,
    },
]);
const tabs = computed(() => [
    sideTabs.value[0],
    { value: 'next', label: trans('dj.queue.live.title') },
    sideTabs.value[1],
]);
</script>

<template>
    <div
        class="mx-auto flex w-full flex-col gap-6 p-4 sm:p-6"
        :class="suggestionOptions ? 'max-w-7xl' : 'max-w-3xl'"
    >
        <Head :title="trans('dj.queue.booth')" />

        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-highlighted text-2xl font-bold sm:text-3xl">
                {{ gig?.name ?? trans('dj.queue.title') }}
            </h1>
            <UButton
                as="Link"
                :href="exitUrl"
                size="lg"
                color="neutral"
                variant="ghost"
                icon="i-lucide-minimize"
                :label="trans('dj.queue.exit_booth')"
            />
        </header>

        <p v-if="!gig || !requests" class="text-muted text-lg">
            {{ trans('dj.queue.no_gig') }}
        </p>

        <template v-else>
            <UTabs
                v-if="suggestionOptions"
                v-model="tab"
                :items="tabs"
                :content="false"
                size="xl"
                class="w-full md:hidden"
            />
            <div
                class="grid grid-cols-1 items-start gap-8"
                :class="{ 'md:grid-cols-2': suggestionOptions }"
            >
                <LiveSuggestions
                    v-if="suggestionOptions"
                    :key="gig.id"
                    class="min-w-0"
                    :class="{ 'max-md:hidden': tab !== 'next' }"
                    :gig="gig"
                    :playing="playing"
                    :requests="requests"
                    :setup="suggestionOptions"
                    :gigs="gigs"
                />
                <div
                    class="flex min-w-0 flex-col gap-6"
                    :class="{ 'max-md:hidden': tab === 'next' }"
                >
                    <UTabs
                        v-if="suggestionOptions"
                        v-model="sideTab"
                        :items="sideTabs"
                        :content="false"
                        size="xl"
                        class="w-full max-md:hidden"
                    />
                    <PlayedSongs
                        v-if="suggestionOptions"
                        v-show="sideTab === 'played'"
                        :key="gig.id"
                        :songs="played"
                        :timezone="gig.timezone"
                    />
                    <div
                        v-show="sideTab === 'requests'"
                        class="flex flex-col gap-6"
                    >
                        <RequestModeControl :gig="gig" large @mode="setMode" />

                        <section
                            v-for="status in ['pending', 'accepted'] as const"
                            :key="status"
                            class="flex flex-col gap-4"
                        >
                            <h2 class="text-highlighted text-xl font-semibold">
                                {{ trans(`dj.queue.sections.${status}`) }}
                                <span class="text-muted font-normal">{{
                                    requests[status].length
                                }}</span>
                            </h2>
                            <RequestCard
                                v-for="item in requests[status]"
                                :key="item.id"
                                :item="item"
                                :timezone="gig.timezone"
                                :busy="busy.includes(item.id)"
                                large
                                @status="(next) => setStatus(item, next)"
                            />
                            <p
                                v-if="!requests[status].length"
                                class="text-muted text-lg"
                            >
                                {{ trans('dj.queue.empty') }}
                            </p>
                        </section>

                        <section
                            v-if="requests.played.length"
                            class="flex flex-col gap-4"
                        >
                            <h2 class="text-highlighted text-xl font-semibold">
                                {{ trans('dj.queue.sections.played') }}
                            </h2>
                            <RequestCard
                                v-for="item in requests.played.slice(0, 5)"
                                :key="item.id"
                                :item="item"
                                :timezone="gig.timezone"
                                :busy="busy.includes(item.id)"
                                large
                                @status="(next) => setStatus(item, next)"
                            />
                        </section>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>

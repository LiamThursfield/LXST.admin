<script setup lang="ts">
import ULink from '@nuxt/ui/components/Link.vue';
import { formatDateTime } from '@/lib/timezone';
import { daysUntil, formatDate } from './format';
import type { DashboardTop } from './types';
import { useSetLength } from './useSetLength';

const props = defineProps<{ top: DashboardTop }>();

const { trans, transChoice } = useTrans();
const setLength = useSetLength();

const gig = computed(() =>
    props.top.state === 'nothing' ? null : props.top.gig,
);

const place = computed(() =>
    [gig.value?.venue, gig.value?.location].filter(Boolean).join(', '),
);

const countdown = computed(() => {
    if (props.top.state !== 'upcoming') {
        return '';
    }

    const { starts_at: startsAt, timezone } = props.top.gig;
    const minutes = Math.ceil(
        (new Date(startsAt).getTime() - Date.now()) / 60_000,
    );

    if (minutes <= 0) {
        return trans('dj.dashboard.upcoming.now');
    }

    if (minutes < 60) {
        return transChoice('dj.dashboard.upcoming.in_minutes', minutes);
    }

    if (minutes < 24 * 60) {
        return transChoice(
            'dj.dashboard.upcoming.in_hours',
            Math.floor(minutes / 60),
        );
    }

    const days = daysUntil(startsAt, timezone);

    return days === 1
        ? trans('dj.dashboard.upcoming.tomorrow')
        : transChoice('dj.dashboard.upcoming.in_days', days);
});

const lastPlayed = computed(() => {
    if (props.top.state !== 'nothing') {
        return null;
    }

    const last = props.top.last;

    return last === null
        ? null
        : trans('dj.dashboard.nothing.last_played', {
              place:
                  [last.venue, last.location].filter(Boolean).join(', ') ||
                  last.name,
              date: formatDate(last.starts_at, last.timezone),
          });
});
</script>

<template>
    <UPageCard variant="subtle" :ui="{ container: 'gap-4' }">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2
                class="text-muted flex items-center gap-2 text-sm font-medium uppercase"
            >
                <UIcon
                    v-if="top.state === 'live'"
                    name="i-lucide-radio"
                    class="text-success size-4"
                />
                {{ trans(`dj.dashboard.${top.state}.title`) }}
            </h2>
            <UBadge
                v-if="top.state === 'upcoming'"
                color="primary"
                variant="subtle"
                size="lg"
            >
                {{ countdown }}
            </UBadge>
        </div>

        <div v-if="gig" class="min-w-0">
            <p class="text-highlighted break-words text-xl font-semibold">
                {{ gig.name }}
            </p>
            <p class="text-muted text-sm">
                <template v-if="place">{{ place }} · </template>
                {{ formatDateTime(gig.starts_at, gig.timezone) }}
            </p>
        </div>

        <template v-if="top.state === 'live'">
            <dl v-if="top.played" class="grid grid-cols-[auto_1fr] gap-x-8">
                <div>
                    <dt class="text-muted text-sm">
                        {{ trans('dj.dashboard.live.tracks') }}
                    </dt>
                    <dd class="text-highlighted text-2xl font-semibold">
                        {{ top.played.count }}
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-muted text-sm">
                        {{ trans('dj.dashboard.live.latest') }}
                    </dt>
                    <dd v-if="top.played.latest" class="text-sm">
                        <span class="text-highlighted block truncate">{{
                            top.played.latest.title
                        }}</span>
                        <span class="text-muted block truncate">{{
                            top.played.latest.artist
                        }}</span>
                    </dd>
                    <dd v-else class="text-muted text-sm">
                        {{ trans('dj.dashboard.live.nothing') }}
                    </dd>
                </div>
            </dl>
            <p v-if="top.pending_requests !== null" class="text-sm">
                {{
                    transChoice(
                        'dj.dashboard.live.pending',
                        top.pending_requests,
                    )
                }}
            </p>
            <div
                v-if="top.booth_url || top.stats_url"
                class="flex flex-wrap gap-2"
            >
                <UButton
                    v-if="top.booth_url"
                    as="Link"
                    :href="top.booth_url"
                    icon="i-lucide-headphones"
                    :label="trans('dj.dashboard.live.booth')"
                />
                <UButton
                    v-if="top.stats_url"
                    as="Link"
                    :href="top.stats_url"
                    color="neutral"
                    variant="subtle"
                    icon="i-lucide-chart-line"
                    :label="trans('dj.dashboard.stats')"
                />
            </div>
        </template>

        <template v-else-if="top.state === 'upcoming'">
            <div class="flex flex-col items-start gap-2 text-sm">
                <p class="flex items-center gap-2">
                    <UIcon
                        :name="
                            top.requests_open
                                ? 'i-lucide-inbox'
                                : 'i-lucide-lock'
                        "
                        class="text-muted size-4"
                    />
                    {{
                        trans(
                            top.requests_open
                                ? 'dj.dashboard.upcoming.requests_open'
                                : 'dj.dashboard.upcoming.requests_closed',
                        )
                    }}
                </p>
                <ULink
                    v-for="setlist in top.setlists"
                    :key="setlist.url"
                    :to="setlist.url"
                    class="flex items-center gap-2"
                >
                    <UIcon name="i-lucide-list-music" class="size-4" />
                    {{ trans('dj.dashboard.upcoming.setlist') }}:
                    {{ setlist.name }} ({{
                        transChoice(
                            'dj.dashboard.upcoming.setlist_songs',
                            setlist.songs,
                        )
                    }})
                </ULink>
                <component
                    :is="top.last_there.url ? ULink : 'p'"
                    v-if="top.last_there"
                    :to="top.last_there.url ?? undefined"
                    class="flex items-center gap-2"
                >
                    <UIcon name="i-lucide-history" class="size-4" />
                    {{
                        trans('dj.dashboard.upcoming.last_time', {
                            venue: top.gig.venue ?? '',
                            date: formatDate(
                                top.last_there.starts_at,
                                top.last_there.timezone,
                            ),
                        })
                    }}
                </component>
            </div>
        </template>

        <template v-else-if="top.state === 'finished'">
            <p class="text-sm">
                <template v-if="!top.linked">
                    {{ trans('dj.dashboard.finished.unlinked') }}
                </template>
                <template v-else-if="top.recap?.tracks">
                    {{
                        transChoice(
                            'dj.dashboard.finished.recap',
                            top.recap.tracks,
                            { length: setLength(top.recap.minutes) },
                        )
                    }}
                </template>
                <template v-else-if="top.recap">
                    {{ trans('dj.dashboard.finished.nothing_counted') }}
                </template>
                <template v-else>
                    {{ trans('dj.dashboard.finished.linked') }}
                </template>
            </p>
            <div v-if="top.history_url || top.stats_url">
                <UButton
                    v-if="top.history_url"
                    as="Link"
                    :href="top.history_url"
                    icon="i-lucide-history"
                    :label="trans('dj.dashboard.finished.history')"
                />
                <UButton
                    v-if="top.stats_url"
                    as="Link"
                    :href="top.stats_url"
                    color="neutral"
                    variant="subtle"
                    icon="i-lucide-chart-line"
                    :label="trans('dj.dashboard.stats')"
                />
            </div>
        </template>

        <template v-else>
            <p class="text-highlighted text-xl font-semibold">
                {{ trans('dj.dashboard.nothing.description') }}
            </p>
            <p v-if="lastPlayed" class="text-muted text-sm">
                {{ lastPlayed }}
            </p>
            <div v-if="top.create_url">
                <UButton
                    as="Link"
                    :href="top.create_url"
                    icon="i-lucide-plus"
                    :label="trans('dj.dashboard.nothing.add')"
                />
            </div>
        </template>
    </UPageCard>
</template>

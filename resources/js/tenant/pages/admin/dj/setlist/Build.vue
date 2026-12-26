<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import {
    build as buildSet,
    shortlist as buildShortlist,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistBuilderController';
import { index } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistController';
import BuiltSetCard from '@/tenant/components/dj/BuiltSetCard.vue';
import { chosenCopies } from '@/tenant/components/dj/chosenCopies';
import { clock } from '@/tenant/components/dj/clock';
import { copyWhenReady } from '@/tenant/components/dj/copyWhenReady';
import SearchPicker from '@/tenant/components/dj/SearchPicker.vue';
import type { PickedRecord } from '@/tenant/components/dj/SearchPicker.vue';
import SetlistMixingRulesFields from '@/tenant/components/dj/SetlistMixingRulesFields.vue';
import SetlistPromptCard from '@/tenant/components/dj/SetlistPromptCard.vue';
import SetlistSaveModal from '@/tenant/components/dj/SetlistSaveModal.vue';
import { useSetlistPrompt } from '@/tenant/components/dj/useSetlistPrompt';
import { useShortlistPrompt } from '@/tenant/components/dj/useShortlistPrompt';
import type {
    BuilderSetlistData,
    BuiltSetData,
    MixingRulesData,
    PlaylistLibraryData,
    SelectItem,
    SetlistShortlistData,
    SongTagOptionsData,
} from '@/types';

const props = defineProps<{
    /** The setlist it's built from, if any. */
    setlist: BuilderSetlistData | null;
    mixingRules: MixingRulesData;
    keyRules: SelectItem[];
    preferences: SelectItem[];
    tagMatches: SelectItem[];
    tagCategories: SongTagOptionsData[];
    playlistLibraries: PlaylistLibraryData[];
    gigs: SelectItem[];
    /** How long each gig is, by ID. */
    gigMinutes: Record<number, number>;
    defaults: { minutes: number; max_artist_run: number };
    limits: { min_minutes: number; max_minutes: number; max_songs: number };
}>();

const { trans } = useTrans();
const toast = useToast();

const label = (key: string) => trans(`dj.setlists.builder.${key}`);

/** A select can't have a blank value, so no limit on an artist's songs in a row is 0. */
const NO_LIMIT = 0;

const minutesFor = (gigId: number | null) =>
    (gigId === null ? undefined : props.gigMinutes[gigId]) ??
    props.defaults.minutes;

// What to build from
const choices = reactive({
    tags: [] as number[],
    tagMatch: 'any',
    energy: [] as number[],
    bpmMin: null as number | null,
    bpmMax: null as number | null,
    playlists: [] as number[],
    artists: [] as PickedRecord[],
    excludedGigs: [] as number[],
    preference: 'fresh',
    mustPlay: (props.setlist?.items ?? [])
        .filter((item) => item.type === 'must_play' && item.song_id !== null)
        .map((item): PickedRecord => ({
            id: item.song_id!,
            label: item.title,
            detail: item.artist,
        }))
        // A song can be on a setlist twice
        .filter(
            (song, place, songs) =>
                songs.findIndex(({ id }) => id === song.id) === place,
        ),
    start: [] as PickedRecord[],
    end: [] as PickedRecord[],
    gigId: props.setlist?.gig_id ?? null,
    lengthBy: 'time' as 'time' | 'songs',
    minutes: minutesFor(props.setlist?.gig_id ?? null) as number | null,
    songCount: 25 as number | null,
    maxArtistRun: props.defaults.max_artist_run,
    mixingRules: { ...props.mixingRules },
});

watch(
    () => choices.gigId,
    (gigId) => {
        choices.minutes = minutesFor(gigId);
    },
);

// A set of only certain artists needs them back to back, unless a limit has been chosen
watch(
    () => choices.artists.length > 0,
    (hasArtists) => {
        if (
            hasArtists &&
            choices.maxArtistRun === props.defaults.max_artist_run
        ) {
            choices.maxArtistRun = NO_LIMIT;
        } else if (!hasArtists && choices.maxArtistRun === NO_LIMIT) {
            choices.maxArtistRun = props.defaults.max_artist_run;
        }
    },
);

const payload = computed(() => ({
    setlist_id: props.setlist?.id ?? null,
    tags: choices.tags,
    tag_match: choices.tagMatch,
    energy: choices.energy,
    bpm_min: choices.bpmMin,
    bpm_max: choices.bpmMax,
    playlists: choices.playlists,
    artists: choices.artists.map(({ id }) => id),
    exclude_gigs: choices.excludedGigs,
    preference: choices.preference,
    must_play: choices.mustPlay.map(({ id }) => id),
    start_song_id: choices.start[0]?.id ?? null,
    end_song_id: choices.end[0]?.id ?? null,
    minutes: choices.lengthBy === 'time' ? choices.minutes : null,
    song_count: choices.lengthBy === 'songs' ? choices.songCount : null,
    max_artist_run:
        choices.maxArtistRun === NO_LIMIT ? null : choices.maxArtistRun,
    mixing_rules: choices.mixingRules,
}));

// The last set built, with what it was built from
const builder = useHttp();
const result = ref<{
    set: BuiltSetData;
    choices: string;
    mixingRules: MixingRulesData;
} | null>(null);
const kept = ref<number[]>([]);
const resultCard = useTemplateRef<HTMLElement>('resultCard');

const isOutdated = computed(
    () =>
        result.value !== null &&
        result.value.choices !== JSON.stringify(payload.value),
);

const errors = computed(
    () => builder.errors as Record<string, string | undefined>,
);

/** The problem with a field, or with one of the things chosen in it. */
const errorOf = (field: string) =>
    errors.value[field] ??
    Object.entries(errors.value).find(([key]) =>
        key.startsWith(`${field}.`),
    )?.[1];

const mixingErrors = computed(() =>
    Object.fromEntries(
        Object.entries(errors.value)
            .filter(([key]) => key.startsWith('mixing_rules.'))
            .map(([key, message]) => [key.slice(13), message]),
    ),
);

const mixingSummary = computed(() => {
    const rules = choices.mixingRules;

    return trans('dj.setlists.builder.mixing_summary', {
        keys:
            props.keyRules.find((rule) => rule.value === rules.key_rule)
                ?.label ?? '',
        bpm: rules.max_bpm_change,
        play:
            rules.play_seconds === null
                ? trans('dj.setlists.mixing.play_percent_value', {
                      percent: rules.play_percent,
                  })
                : trans('dj.setlists.mixing.play_seconds_value', {
                      time: clock(rules.play_seconds),
                  }),
    });
});

/** Builds from the library, or from only the songs in an AI's reply, in the order asked for. */
async function build(replyOrder: 'builder' | 'reply' | null = null) {
    const builtFrom = JSON.stringify(payload.value);

    try {
        const set = (await builder
            .transform(() => ({
                ...payload.value,
                ...(replyOrder === null
                    ? {
                          keep: kept.value,
                          copies: result.value
                              ? chosenCopies(result.value.set)
                              : {},
                      }
                    : { reply: reply.value, reply_order: replyOrder }),
            }))
            .post(buildSet.url())) as BuiltSetData | undefined;

        // Nothing comes back from a failed validation; the fields show what went wrong
        if (!set) {
            return;
        }

        result.value = {
            set,
            choices: builtFrom,
            mixingRules: JSON.parse(builtFrom).mixing_rules,
        };
        kept.value = kept.value.filter((id) =>
            set.songs.some((song) => song.id === id && !song.is_must_play),
        );
        await nextTick();
        resultCard.value?.scrollIntoView({ behavior: 'smooth' });
    } catch {
        if (!builder.hasErrors) {
            toast.add({ title: label('errors.failed'), color: 'error' });
        }
    }
}

/** Keeps every song from the AI's reply, and adds more from the library to fill the set. */
function fill() {
    kept.value = (result.value?.set.songs ?? [])
        .filter((song) => !song.is_must_play)
        .map((song) => song.id);
    build();
}

const saveOpen = ref(false);

// The choices in each field

/** Something to choose, or the heading above a group of them, which has no value. */
type GroupedItem = {
    type?: 'label';
    label: string;
    description?: string;
    value?: number;
};

const tagGroups = computed<GroupedItem[][]>(() =>
    props.tagCategories
        .map((category) => ({
            ...category,
            tags: category.tags.filter((tag) => !tag.is_hidden),
        }))
        .filter((category) => !category.is_single && category.tags.length)
        .map((category) => [
            { type: 'label' as const, label: category.label },
            ...category.tags.map((tag) => ({ value: tag.id, label: tag.name })),
        ]),
);

const energyItems = [1, 2, 3, 4, 5].map((level) => ({
    value: level,
    label: String(level),
}));

const playlistGroups = computed<GroupedItem[][]>(() =>
    props.playlistLibraries.map((library) => [
        ...(props.playlistLibraries.length > 1
            ? [{ type: 'label' as const, label: library.name }]
            : []),
        ...library.playlists.map((playlist) => ({
            value: playlist.id,
            label: playlist.name,
            description: playlist.folders.join(' › ') || undefined,
        })),
    ]),
);

const preferenceItems = computed(() =>
    props.preferences.map((preference) => ({
        ...preference,
        description: label(`preferences.${preference.value}`),
    })),
);

const lengthItems = computed(() => [
    { value: 'time', label: label('length.by_time') },
    { value: 'songs', label: label('length.by_songs') },
]);

const artistRunItems = computed(() => [
    ...[1, 2, 3, 4, 5, 10].map((count) => ({
        value: count,
        label: trans('dj.setlists.builder.up_to', { count }),
    })),
    { value: NO_LIMIT, label: label('no_limit') },
]);

const gigItems = computed(() => [
    { value: null, label: trans('dj.setlists.no_gig') },
    ...props.gigs,
]);

// The same choices, worded for the DJ's own AI
const wordPrompt = useSetlistPrompt();
const brief = ref('');
const reply = ref('');

const nameOf = (items: SelectItem[], id: number) =>
    items.find((item) => item.value === id)?.label ?? String(id);

/** For an AI connected over MCP, which finds the songs and builds the set itself. */
function connectedPrompt(): string {
    const tags = props.tagCategories.flatMap((category) => category.tags);
    const playlists = props.playlistLibraries.flatMap(
        (library) => library.playlists,
    );

    return wordPrompt({
        brief: brief.value,
        setlist: props.setlist,
        gig:
            choices.gigId === null
                ? null
                : {
                      id: choices.gigId,
                      name: nameOf(props.gigs, choices.gigId),
                  },
        minutes: payload.value.minutes,
        songCount: payload.value.song_count,
        mustPlay: choices.mustPlay,
        start: choices.start[0] ?? null,
        end: choices.end[0] ?? null,
        tags: tags
            .filter(({ id }) => choices.tags.includes(id))
            .map(({ name }) => name),
        tagMatch: choices.tagMatch,
        energy: [...choices.energy].sort(),
        bpmMin: choices.bpmMin,
        bpmMax: choices.bpmMax,
        artists: choices.artists.map((artist) => artist.label),
        playlists: playlists
            .filter(({ id }) => choices.playlists.includes(id))
            .map(({ name }) => name),
        excludedGigs: choices.excludedGigs.map((id) => ({
            id,
            name: nameOf(props.gigs, id),
        })),
        preference: choices.preference,
        maxArtistRun: payload.value.max_artist_run,
        mixingRules: choices.mixingRules,
    });
}

const shortlister = useHttp();
const wordShortlistPrompt = useShortlistPrompt();

/** For an AI that isn't connected, with songs to pick from. */
async function shortlistPrompt(): Promise<[string, number]> {
    const shortlist = (await shortlister
        .transform(() => payload.value)
        .post(buildShortlist.url())) as SetlistShortlistData | undefined;

    // Nothing comes back from a failed validation
    if (!shortlist) {
        throw new Error('invalid');
    }

    const chosen = new Set(payload.value.must_play);

    return [
        wordShortlistPrompt(
            {
                brief: brief.value,
                minutes: payload.value.minutes,
                mustPlay: choices.mustPlay,
                start: choices.start[0] ?? null,
                end: choices.end[0] ?? null,
                maybes: (props.setlist?.items ?? [])
                    .filter(
                        (item) =>
                            item.type === 'maybe' &&
                            item.song_id !== null &&
                            shortlist.list.includes(`#${item.song_id} `) &&
                            !chosen.has(item.song_id),
                    )
                    .map((item) => ({
                        id: item.song_id!,
                        label: item.title,
                        detail: item.artist,
                    })),
                maxArtistRun: payload.value.max_artist_run,
                mixingRules: choices.mixingRules,
            },
            shortlist,
        ),
        shortlist.count,
    ];
}

async function copyPrompt(mode: 'connected' | 'shortlist') {
    let copied = label('prompt.copied');

    try {
        if (mode === 'connected') {
            await navigator.clipboard.writeText(connectedPrompt());
        } else {
            const prompt = shortlistPrompt();
            await copyWhenReady(prompt.then(([text]) => text));
            const [, count] = await prompt;
            copied = trans('dj.setlists.builder.prompt.copied_shortlist', {
                count,
            });
        }
    } catch {
        toast.add({
            title:
                Object.values(
                    shortlister.errors as Record<string, string>,
                )[0] ?? label('errors.copy_failed'),
            color: 'error',
        });

        return;
    }

    toast.add({ title: copied, icon: 'i-lucide-check', color: 'success' });
}

const breadcrumbs = computed(() => [
    { label: trans('dj.setlists.title'), to: index.url() },
    ...(props.setlist
        ? [{ label: props.setlist.name, to: props.setlist.url }]
        : []),
    { label: label('title') },
]);
</script>

<template>
    <RecordLayout :title="label('title')" :breadcrumbs="breadcrumbs">
        <UPageCard
            :title="label('must.title')"
            :description="
                setlist
                    ? trans('dj.setlists.builder.must.setlist_help', {
                          name: setlist.name,
                      })
                    : label('must.help')
            "
            variant="subtle"
        >
            <UFormField
                :label="label('fields.must_play')"
                :error="errorOf('must_play')"
            >
                <SearchPicker
                    v-model="choices.mustPlay"
                    record="song"
                    :placeholder="label('add_must_play')"
                />
            </UFormField>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <UFormField
                    :label="label('fields.start_song_id')"
                    :error="errorOf('start_song_id')"
                >
                    <SearchPicker
                        v-model="choices.start"
                        record="song"
                        single
                        :placeholder="label('choose_song')"
                    />
                </UFormField>
                <UFormField
                    :label="label('fields.end_song_id')"
                    :error="errorOf('end_song_id')"
                >
                    <SearchPicker
                        v-model="choices.end"
                        record="song"
                        single
                        :placeholder="label('choose_song')"
                    />
                </UFormField>
            </div>
        </UPageCard>

        <UPageCard
            :title="label('songs.title')"
            :description="label('songs.help')"
            variant="subtle"
        >
            <UFormField :label="label('fields.tags')" :error="errorOf('tags')">
                <USelectMenu
                    v-model="choices.tags"
                    :items="tagGroups"
                    value-key="value"
                    multiple
                    class="w-full"
                    :placeholder="label('any')"
                    :search-input="{
                        placeholder: trans('dj.songs.tags.search'),
                    }"
                >
                    <template #empty>
                        {{ trans('dj.songs.tags.no_results') }}
                    </template>
                </USelectMenu>
                <div
                    v-if="choices.tags.length > 1"
                    class="border-primary mt-4 border-l-2 pl-4"
                >
                    <UFormField
                        :label="label('fields.tag_match')"
                        :help="label(`tag_match_help.${choices.tagMatch}`)"
                        :error="errorOf('tag_match')"
                    >
                        <USelect
                            v-model="choices.tagMatch"
                            :items="tagMatches"
                            class="w-full sm:w-60"
                        />
                    </UFormField>
                </div>
            </UFormField>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <UFormField
                    :label="label('fields.energy')"
                    :error="errorOf('energy')"
                >
                    <USelect
                        v-model="choices.energy"
                        :items="energyItems"
                        multiple
                        class="w-full"
                        :placeholder="label('any')"
                    />
                </UFormField>
                <UFormField
                    :label="label('fields.bpm_min')"
                    :error="errorOf('bpm_min')"
                >
                    <UInputNumber
                        v-model="choices.bpmMin"
                        :min="1"
                        :max="999"
                        class="w-full"
                        :placeholder="label('any')"
                    />
                </UFormField>
                <UFormField
                    :label="label('fields.bpm_max')"
                    :error="errorOf('bpm_max')"
                >
                    <UInputNumber
                        v-model="choices.bpmMax"
                        :min="1"
                        :max="999"
                        class="w-full"
                        :placeholder="label('any')"
                    />
                </UFormField>
            </div>

            <UFormField
                :label="label('fields.artists')"
                :help="label('artists_help')"
                :error="errorOf('artists')"
            >
                <SearchPicker
                    v-model="choices.artists"
                    record="artist"
                    :placeholder="label('add_artist')"
                />
            </UFormField>

            <UFormField
                v-if="playlistLibraries.length"
                :label="label('fields.playlists')"
                :error="errorOf('playlists')"
            >
                <USelectMenu
                    v-model="choices.playlists"
                    :items="playlistGroups"
                    value-key="value"
                    multiple
                    :filter-fields="['label', 'description']"
                    :ui="{ itemDescription: 'whitespace-normal' }"
                    class="w-full"
                    :placeholder="label('any')"
                    :search-input="{
                        placeholder: trans('dj.songs.filters.playlist_search'),
                    }"
                >
                    <template #empty>
                        {{ trans('dj.songs.filters.playlist_none') }}
                    </template>
                </USelectMenu>
            </UFormField>

            <UFormField
                v-if="gigs.length"
                :label="label('fields.exclude_gigs')"
                :error="errorOf('exclude_gigs')"
            >
                <USelectMenu
                    v-model="choices.excludedGigs"
                    :items="gigs"
                    value-key="value"
                    multiple
                    class="w-full"
                    :placeholder="label('none')"
                />
            </UFormField>

            <UFormField
                :label="label('fields.preference')"
                :help="label('preference_help')"
                :error="errorOf('preference')"
            >
                <URadioGroup
                    v-model="choices.preference"
                    :items="preferenceItems"
                />
            </UFormField>
        </UPageCard>

        <UPageCard :title="label('length.title')" variant="subtle">
            <UFormField :label="trans('dj.setlists.fields.gig')">
                <USelectMenu
                    v-model="choices.gigId"
                    :items="gigItems"
                    value-key="value"
                    class="w-full"
                />
            </UFormField>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
                <URadioGroup
                    v-model="choices.lengthBy"
                    :items="lengthItems"
                    orientation="horizontal"
                    :aria-label="label('length.title')"
                    class="sm:pb-1.5"
                />
                <UFormField
                    v-if="choices.lengthBy === 'time'"
                    :error="errorOf('minutes')"
                >
                    <UInputNumber
                        v-model="choices.minutes"
                        :min="limits.min_minutes"
                        :max="limits.max_minutes"
                        :step="5"
                        :step-snapping="false"
                        :aria-label="label('fields.minutes')"
                        class="w-40"
                    />
                </UFormField>
                <UFormField v-else :error="errorOf('song_count')">
                    <UInputNumber
                        v-model="choices.songCount"
                        :min="2"
                        :max="limits.max_songs"
                        :aria-label="label('fields.song_count')"
                        class="w-40"
                    />
                </UFormField>
            </div>
            <UFormField
                :label="label('fields.max_artist_run')"
                :error="errorOf('max_artist_run')"
            >
                <USelect
                    v-model="choices.maxArtistRun"
                    :items="artistRunItems"
                    class="w-full sm:w-60"
                />
            </UFormField>
        </UPageCard>

        <CollapsibleCard
            :title="trans('dj.setlists.mixing.title')"
            :summary="mixingSummary"
            :has-error="Object.keys(mixingErrors).length > 0"
            :default-open="false"
        >
            <SetlistMixingRulesFields
                :rules="choices.mixingRules"
                :key-rules="keyRules"
                :errors="mixingErrors"
            />
        </CollapsibleCard>

        <div class="flex justify-end">
            <UButton
                size="lg"
                icon="i-lucide-wand-sparkles"
                :loading="builder.processing"
                :label="label('build')"
                @click="build()"
            />
        </div>

        <div ref="resultCard" class="scroll-mt-4" aria-live="polite">
            <BuiltSetCard
                v-if="result"
                v-model:kept="kept"
                :set="result.set"
                :rates-keys="result.mixingRules.key_rule !== 'off'"
                :is-outdated="isOutdated"
                :building="builder.processing"
                @build="build()"
                @fill="fill"
                @save="saveOpen = true"
            />
            <p v-else class="text-muted text-center text-sm">
                {{ label('result.empty') }}
            </p>
        </div>

        <template #sidebar>
            <SetlistPromptCard
                v-model:brief="brief"
                v-model:reply="reply"
                :copying="shortlister.processing"
                :building="builder.processing"
                :reply-error="errorOf('reply')"
                @copy="copyPrompt"
                @build="build"
            />
        </template>

        <SetlistSaveModal
            v-if="result"
            v-model:open="saveOpen"
            :set="result.set"
            :mixing-rules="result.mixingRules"
            :setlist="setlist"
            :gig-id="choices.gigId"
            :gigs="gigs"
        />
    </RecordLayout>
</template>

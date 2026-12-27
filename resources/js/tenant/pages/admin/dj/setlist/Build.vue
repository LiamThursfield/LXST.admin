<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import {
    build as buildSet,
    shortlist as buildShortlist,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistBuilderController';
import { index } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistController';
import {
    NO_LIMIT,
    useArtistRunItems,
    useArtistRunLimit,
} from '@/tenant/components/dj/artistRun';
import BuiltSetCard from '@/tenant/components/dj/BuiltSetCard.vue';
import { chosenCopies } from '@/tenant/components/dj/chosenCopies';
import { clock } from '@/tenant/components/dj/clock';
import { copyWhenReady } from '@/tenant/components/dj/copyWhenReady';
import SearchPicker from '@/tenant/components/dj/SearchPicker.vue';
import type { PickedRecord } from '@/tenant/components/dj/SearchPicker.vue';
import SetlistMixingRulesFields from '@/tenant/components/dj/SetlistMixingRulesFields.vue';
import SetlistPoolFields from '@/tenant/components/dj/SetlistPoolFields.vue';
import SetlistPromptCard from '@/tenant/components/dj/SetlistPromptCard.vue';
import SetlistSaveModal from '@/tenant/components/dj/SetlistSaveModal.vue';
import SongBySongBuilder from '@/tenant/components/dj/SongBySongBuilder.vue';
import SuggestionFilterBar from '@/tenant/components/dj/SuggestionFilterBar.vue';
import {
    filterCount,
    wholeLibrary,
    withoutFilters,
} from '@/tenant/components/dj/suggestionFilters';
import { useSetlistPrompt } from '@/tenant/components/dj/useSetlistPrompt';
import { useShortlistPrompt } from '@/tenant/components/dj/useShortlistPrompt';
import { useSongBySong } from '@/tenant/components/dj/useSongBySong';
import type {
    BuilderSetlistData,
    BuiltSetData,
    MixingRulesData,
    PlaylistLibraryData,
    SelectItem,
    SetlistAiMode,
    SetlistBuilderType,
    SetlistShortlistData,
    SongTagOptionsData,
} from '@/types';

const props = defineProps<{
    /** The way of building in the link, if any, which skips choosing one. */
    type: SetlistBuilderType | null;
    types: Array<{ value: SetlistBuilderType; label: string }>;
    /** The setlist it's built from, if any. */
    setlist: BuilderSetlistData | null;
    mixingRules: MixingRulesData;
    keyRules: SelectItem[];
    preferences: SelectItem[];
    tagMatches: SelectItem[];
    tagCategories: SongTagOptionsData[];
    /** The most used tags, to filter suggestions by with one tap. */
    quickTags: Array<{ id: number; name: string }>;
    playlistLibraries: PlaylistLibraryData[];
    gigs: SelectItem[];
    /** How long each gig is, by ID. */
    gigMinutes: Record<number, number>;
    defaults: { minutes: number; max_artist_run: number; suggestions: number };
    /** How many songs can be suggested at a time. */
    suggestionCounts: number[];
    limits: { min_minutes: number; max_minutes: number; max_songs: number };
}>();

const { trans } = useTrans();
const toast = useToast();

const label = (key: string) => trans(`dj.setlists.builder.${key}`);

const minutesFor = (gigId: number | null) =>
    (gigId === null ? undefined : props.gigMinutes[gigId]) ??
    props.defaults.minutes;

// The way to build is chosen first, then its options, then it starts. Going back keeps every choice.
type Step = 'type' | 'options' | 'start';

const type = ref(props.type);
const step = ref<Step>(props.type === null ? 'type' : 'options');
const aiMode = ref<SetlistAiMode>('connected');
const stepPanel = useTemplateRef<HTMLElement>('stepPanel');

const typeIcons: Record<SetlistBuilderType, string> = {
    automatic: 'i-lucide-wand-sparkles',
    song_by_song: 'i-lucide-list-plus',
    ai: 'i-lucide-bot',
};

function chooseType(chosen: SetlistBuilderType) {
    if (type.value !== chosen) {
        errors.value = {};
    }

    type.value = chosen;
    step.value = 'options';
}

// Each step starts at the top, and is where the keyboard carries on from
watch(step, async () => {
    await nextTick();
    stepPanel.value?.focus({ preventScroll: true });
    stepPanel.value?.scrollIntoView();

    if (step.value === 'start' && type.value === 'song_by_song') {
        songBySong.refresh();
    }
});

// What to build from
const choices = reactive({
    pool: wholeLibrary(),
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
    suggestions: props.defaults.suggestions,
    mixingRules: { ...props.mixingRules },
});

watch(
    () => choices.gigId,
    (gigId) => {
        choices.minutes = minutesFor(gigId);
    },
);

useArtistRunLimit(
    () => choices,
    () => props.defaults.max_artist_run,
);

const payload = computed(() => ({
    setlist_id: props.setlist?.id ?? null,
    tags: choices.pool.tags,
    tag_match: choices.pool.tagMatch,
    energy: choices.pool.energy,
    bpm_min: choices.pool.bpmMin,
    bpm_max: choices.pool.bpmMax,
    duration_min: choices.pool.durationMin,
    duration_max: choices.pool.durationMax,
    playlists: choices.pool.playlists,
    artists: choices.pool.artists.map(({ id }) => id),
    exclude_gigs: choices.pool.excludedGigs,
    preference: choices.pool.preference,
    must_play: choices.mustPlay.map(({ id }) => id),
    start_song_id: choices.start[0]?.id ?? null,
    end_song_id: choices.end[0]?.id ?? null,
    minutes: choices.lengthBy === 'time' ? choices.minutes : null,
    song_count: choices.lengthBy === 'songs' ? choices.songCount : null,
    max_artist_run:
        choices.maxArtistRun === NO_LIMIT ? null : choices.maxArtistRun,
    mixing_rules: choices.mixingRules,
}));

/** A set, with what it was built from and the songs ticked to keep. */
type Result = {
    set: BuiltSetData;
    choices: string;
    mixingRules: MixingRulesData;
    kept: number[];
};

// The last set built each way, so trying another way doesn't lose it
const builder = useHttp();
const results = ref<Partial<Record<SetlistBuilderType, Result>>>({});
const result = computed(() =>
    type.value === null ? null : (results.value[type.value] ?? null),
);
const resultCard = useTemplateRef<HTMLElement>('resultCard');

const isOutdated = computed(
    () =>
        result.value !== null &&
        result.value.choices !== JSON.stringify(payload.value),
);

const stepItems = computed(() => [
    { value: 'type', title: label('steps.type') },
    {
        value: 'options',
        title: label('steps.options'),
        disabled: type.value === null,
    },
    {
        value: 'start',
        title: label(`steps.${type.value ?? 'start'}`),
        // An automatic set has nothing to show until it's built
        disabled:
            type.value === null ||
            (type.value === 'automatic' && result.value === null),
    },
]);

const errors = ref<Record<string, string | undefined>>({});

/** Shows what's wrong with the choices, where they were made. The reply is on the start step itself. */
function showErrors(found: Record<string, string | undefined>) {
    errors.value = { ...found };

    if (Object.keys(found).some((field) => field !== 'reply')) {
        step.value = 'options';
    }
}

/** The problem with a field, or with one of the things chosen in it. */
const errorOf = (field: string) =>
    errors.value[field] ??
    Object.entries(errors.value).find(([key]) =>
        key.startsWith(`${field}.`),
    )?.[1];

const hasPoolError = computed(() =>
    [
        'tags',
        'tag_match',
        'energy',
        'bpm_min',
        'bpm_max',
        'duration_min',
        'duration_max',
        'playlists',
        'artists',
        'exclude_gigs',
        'preference',
    ].some((field) => errorOf(field)),
);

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
    const builtBy = type.value;

    if (builtBy === null) {
        return;
    }

    try {
        const set = (await builder
            .transform(() => ({
                ...payload.value,
                ...(replyOrder === null
                    ? {
                          keep: result.value?.kept ?? [],
                          copies: result.value
                              ? chosenCopies(result.value.set)
                              : {},
                      }
                    : { reply: reply.value, reply_order: replyOrder }),
            }))
            .post(buildSet.url())) as BuiltSetData | undefined;

        // Nothing comes back from a failed validation; the fields show what went wrong
        if (!set) {
            showErrors(builder.errors);

            return;
        }

        errors.value = {};
        results.value[builtBy] = {
            set,
            choices: builtFrom,
            mixingRules: JSON.parse(builtFrom).mixing_rules,
            kept: (results.value[builtBy]?.kept ?? []).filter((id) =>
                set.songs.some((song) => song.id === id && !song.is_must_play),
            ),
        };

        // Another way may have been chosen while it was building
        if (type.value !== builtBy) {
            return;
        }

        step.value = 'start';
        await nextTick();

        // Below the AI's reply
        if (builtBy === 'ai') {
            resultCard.value?.scrollIntoView({ behavior: 'smooth' });
        }
    } catch {
        if (builder.hasErrors) {
            showErrors(builder.errors);
        } else {
            toast.add({ title: label('errors.failed'), color: 'error' });
        }
    }
}

/** Keeps every song from the AI's reply, and adds more from the library to fill the set. */
function fill() {
    if (result.value === null) {
        return;
    }

    result.value.kept = result.value.set.songs
        .filter((song) => !song.is_must_play)
        .map((song) => song.id);
    build();
}

// The set being built song by song. Every song is picked in turn, so it has no must plays of its own.
const songBySong = useSongBySong(
    () => ({
        ...payload.value,
        search: choices.pool.search.trim(),
        // Looking for an artist's songs lifts the usual limit on them, as choosing the artist does
        max_artist_run:
            choices.pool.search.trim() &&
            choices.maxArtistRun === props.defaults.max_artist_run
                ? null
                : payload.value.max_artist_run,
        must_play: [],
        start_song_id: null,
        end_song_id: null,
        suggestions: choices.suggestions,
    }),
    (found) => {
        const { song_ids: songError, ...others } = found;

        toast.add({
            title:
                songError ??
                Object.values(others)[0] ??
                label('song_by_song.failed'),
            color: 'error',
        });

        // The filters are beside the suggestions once there are any, so there's no need to go back
        if (step.value === 'start' && songBySong.set) {
            errors.value = others;
            areFiltersOpen.value ||= Object.keys(others).length > 0;
        } else {
            showErrors(others);
        }
    },
);

const areFiltersOpen = ref(false);
const isFiltered = computed(
    () => choices.pool.search.trim() !== '' || filterCount(choices.pool) > 0,
);

function clearFilters() {
    choices.pool = withoutFilters(choices.pool);
}

// Suggests again as the filters change
watchDebounced(
    () => [
        choices.pool,
        choices.maxArtistRun,
        choices.suggestions,
        choices.mixingRules,
    ],
    () => {
        if (step.value === 'start' && type.value === 'song_by_song') {
            errors.value = {};
            songBySong.refresh();
        }
    },
    { debounce: 300, deep: true },
);

const { isConfirmOpen, leave, stay } = useUnsavedChanges(
    () => songBySong.picked.length > 0,
);

const saveOpen = ref(false);

/** The set that would be saved. */
const finished = computed(() =>
    type.value === 'song_by_song'
        ? songBySong.mixingRules && {
              set: { songs: songBySong.picked },
              mixingRules: songBySong.mixingRules,
          }
        : result.value,
);

// The choices in each field

const aiModeItems = computed(() =>
    (['connected', 'shortlist', 'reply'] as const).map((value) => ({
        value,
        label: label(`prompt.modes.${value}`),
        description: label(`prompt.modes.${value}_help`),
    })),
);

const poolFields = computed(() => ({
    tagMatches: props.tagMatches,
    tagCategories: props.tagCategories,
    playlistLibraries: props.playlistLibraries,
    gigs: props.gigs,
    // Building again only means something when the app picks every song
    preferences:
        type.value === 'song_by_song'
            ? props.preferences
            : props.preferences.map((preference) => ({
                  ...preference,
                  description: label(`preferences.${preference.value}`),
              })),
    preferenceHelp: label(
        type.value === 'song_by_song'
            ? 'suggestion_preference_help'
            : 'preference_help',
    ),
    errorOf,
}));

const suggestionItems = computed(() =>
    props.suggestionCounts.map((value) => ({ value, label: String(value) })),
);

const lengthItems = computed(() => [
    { value: 'time', label: label('length.by_time') },
    { value: 'songs', label: label('length.by_songs') },
]);

const artistRunItems = useArtistRunItems();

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
            .filter(({ id }) => choices.pool.tags.includes(id))
            .map(({ name }) => name),
        tagMatch: choices.pool.tagMatch,
        energy: [...choices.pool.energy].sort(),
        bpmMin: choices.pool.bpmMin,
        bpmMax: choices.pool.bpmMax,
        durationMin: choices.pool.durationMin,
        durationMax: choices.pool.durationMax,
        artists: choices.pool.artists.map((artist) => artist.label),
        playlists: playlists
            .filter(({ id }) => choices.pool.playlists.includes(id))
            .map(({ name }) => name),
        excludedGigs: choices.pool.excludedGigs.map((id) => ({
            id,
            name: nameOf(props.gigs, id),
        })),
        preference: choices.pool.preference,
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

async function copyPrompt() {
    let copied = label('prompt.copied');

    try {
        if (aiMode.value === 'connected') {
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
        const found = shortlister.errors as Record<string, string>;

        toast.add({
            title: Object.values(found)[0] ?? label('errors.copy_failed'),
            color: 'error',
        });
        showErrors(found);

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
        <div
            ref="stepPanel"
            tabindex="-1"
            class="mx-auto flex w-full scroll-mt-6 flex-col gap-6 outline-none"
            :class="
                step === 'start' && type === 'song_by_song'
                    ? 'max-w-7xl'
                    : 'max-w-4xl'
            "
        >
            <UStepper
                :model-value="step"
                :items="stepItems"
                :linear="false"
                size="sm"
                @update:model-value="(value) => (step = value as Step)"
            />

            <section v-if="step === 'type'" class="flex flex-col gap-4">
                <h2 class="text-highlighted text-lg font-semibold">
                    {{ label('types.title') }}
                </h2>
                <div
                    class="grid grid-cols-[repeat(auto-fit,minmax(13rem,1fr))] gap-4"
                >
                    <button
                        v-for="item in types"
                        :key="item.value"
                        type="button"
                        class="bg-elevated/50 hover:bg-elevated focus-visible:outline-primary flex flex-col gap-2 rounded-lg p-4 text-left ring transition-colors focus-visible:outline-2 sm:p-6"
                        :class="
                            type === item.value
                                ? 'ring-primary ring-2'
                                : 'ring-default'
                        "
                        :aria-current="type === item.value || undefined"
                        @click="chooseType(item.value)"
                    >
                        <UIcon
                            :name="typeIcons[item.value]"
                            class="text-primary size-6"
                        />
                        <span class="text-highlighted font-semibold">
                            {{ item.label }}
                        </span>
                        <span class="text-muted text-sm">
                            {{
                                setlist && item.value === 'song_by_song'
                                    ? trans(
                                          'dj.setlists.builder.types.song_by_song_setlist',
                                          { name: setlist.name },
                                      )
                                    : label(`types.${item.value}`)
                            }}
                        </span>
                    </button>
                </div>
            </section>

            <template v-else-if="step === 'options'">
                <UPageCard
                    v-if="type === 'ai'"
                    :title="label('prompt.mode')"
                    variant="subtle"
                >
                    <URadioGroup
                        v-model="aiMode"
                        :items="aiModeItems"
                        :aria-label="label('prompt.mode')"
                    />
                </UPageCard>

                <UPageCard
                    v-if="type !== 'song_by_song'"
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

                <!-- A list that's already made is only added to if it's short -->
                <CollapsibleCard
                    v-if="type === 'ai' && aiMode === 'reply'"
                    :title="label('songs.title')"
                    :description="label('songs.fill_help')"
                    :summary="label('songs.fill_help')"
                    :has-error="hasPoolError"
                    :default-open="false"
                >
                    <SetlistPoolFields
                        v-model:choices="choices.pool"
                        v-bind="poolFields"
                    />
                </CollapsibleCard>
                <UPageCard
                    v-else
                    :title="label('songs.title')"
                    :description="label('songs.help')"
                    variant="subtle"
                    :ui="{ container: 'min-w-0' }"
                >
                    <SetlistPoolFields
                        v-model:choices="choices.pool"
                        v-bind="poolFields"
                    />
                    <UFormField
                        v-if="type === 'song_by_song'"
                        :label="label('fields.suggestions')"
                        :error="errorOf('suggestions')"
                    >
                        <USelect
                            v-model="choices.suggestions"
                            :items="suggestionItems"
                            class="w-full sm:w-60"
                        />
                    </UFormField>
                </UPageCard>

                <UPageCard
                    :title="label('length.title')"
                    :description="
                        setlist && type === 'song_by_song'
                            ? trans('dj.setlists.builder.length.setlist_help', {
                                  name: setlist.name,
                              })
                            : undefined
                    "
                    variant="subtle"
                >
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

                <div class="flex flex-wrap items-center justify-between gap-4">
                    <UButton
                        color="neutral"
                        variant="outline"
                        size="lg"
                        icon="i-lucide-arrow-left"
                        :label="trans('common.actions.back')"
                        @click="step = 'type'"
                    />
                    <UButton
                        v-if="type === 'automatic'"
                        size="lg"
                        icon="i-lucide-wand-sparkles"
                        :loading="builder.processing"
                        :label="label('build')"
                        @click="build()"
                    />
                    <UButton
                        v-else
                        size="lg"
                        trailing-icon="i-lucide-arrow-right"
                        :label="label('next')"
                        @click="step = 'start'"
                    />
                </div>
            </template>

            <template v-else>
                <SetlistPromptCard
                    v-if="type === 'ai'"
                    v-model:brief="brief"
                    v-model:reply="reply"
                    :mode="aiMode"
                    :copying="shortlister.processing"
                    :building="builder.processing"
                    :reply-error="errorOf('reply')"
                    @copy="copyPrompt"
                    @build="build"
                />

                <template v-if="type === 'song_by_song'">
                    <SongBySongBuilder
                        v-if="songBySong.set"
                        v-model:filters-open="areFiltersOpen"
                        :set="songBySong.set"
                        :setlist="setlist?.name ?? null"
                        :suggestions="songBySong.suggestions"
                        :mixing-count="songBySong.mixingCount"
                        :rates-keys="songBySong.mixingRules?.key_rule !== 'off'"
                        :loading="songBySong.isLoading"
                        :minutes="payload.minutes"
                        :song-count="payload.song_count"
                        :max-songs="limits.max_songs"
                        @add="songBySong.add"
                        @remove="songBySong.remove"
                        :is-filtered="isFiltered"
                        @shuffle="songBySong.shuffle"
                        @clear="clearFilters"
                        @save="saveOpen = true"
                    >
                        <template #filters>
                            <SuggestionFilterBar
                                v-model:choices="choices.pool"
                                :quick-tags="quickTags"
                                :tag-categories="tagCategories"
                                @open="areFiltersOpen = true"
                            />
                        </template>
                        <template #filter-fields>
                            <SetlistPoolFields
                                v-model:choices="choices.pool"
                                v-bind="poolFields"
                            />
                            <UFormField
                                :label="label('fields.suggestions')"
                                :error="errorOf('suggestions')"
                            >
                                <USelect
                                    v-model="choices.suggestions"
                                    :items="suggestionItems"
                                    class="w-full"
                                />
                            </UFormField>
                            <UFormField
                                :label="label('fields.max_artist_run')"
                                :error="errorOf('max_artist_run')"
                            >
                                <USelect
                                    v-model="choices.maxArtistRun"
                                    :items="artistRunItems"
                                    class="w-full"
                                />
                            </UFormField>

                            <USeparator />

                            <h3 class="text-highlighted font-semibold">
                                {{ trans('dj.setlists.mixing.title') }}
                            </h3>
                            <SetlistMixingRulesFields
                                :rules="choices.mixingRules"
                                :key-rules="keyRules"
                                :errors="mixingErrors"
                            />
                        </template>
                    </SongBySongBuilder>
                    <UAlert
                        v-else-if="songBySong.hasFailed"
                        color="error"
                        variant="subtle"
                        icon="i-lucide-triangle-alert"
                        :description="label('song_by_song.failed')"
                        :actions="[
                            {
                                label: label('song_by_song.retry'),
                                color: 'error',
                                variant: 'outline',
                                onClick: () => songBySong.refresh(),
                            },
                        ]"
                    />
                    <USkeleton v-else class="h-96 w-full" />
                </template>

                <!-- Always there, so a new set is read out; the margin closes the gap it leaves when empty -->
                <div
                    v-else
                    ref="resultCard"
                    class="scroll-mt-4 empty:-mt-6"
                    aria-live="polite"
                >
                    <BuiltSetCard
                        v-if="result"
                        v-model:kept="result.kept"
                        :set="result.set"
                        :rates-keys="result.mixingRules.key_rule !== 'off'"
                        :is-outdated="isOutdated"
                        :building="builder.processing"
                        @build="build()"
                        @fill="fill"
                        @save="saveOpen = true"
                    />
                </div>

                <div>
                    <UButton
                        color="neutral"
                        variant="outline"
                        size="lg"
                        icon="i-lucide-arrow-left"
                        :label="label('change_options')"
                        @click="step = 'options'"
                    />
                </div>
            </template>
        </div>

        <SetlistSaveModal
            v-if="finished"
            v-model:open="saveOpen"
            :set="finished.set"
            :mixing-rules="finished.mixingRules"
            :setlist="setlist"
            :is-addition="setlist !== null && type === 'song_by_song'"
            :gig-id="choices.gigId"
            :gigs="gigs"
        />

        <UModal
            v-model:open="isConfirmOpen"
            :title="trans('common.editor.leave_title')"
            :description="
                setlist
                    ? trans('dj.setlists.builder.song_by_song.leave_setlist', {
                          name: setlist.name,
                      })
                    : label('song_by_song.leave')
            "
        >
            <template #body>
                <div class="flex justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="subtle"
                        :label="trans('common.editor.stay')"
                        @click="stay"
                    />
                    <UButton
                        color="error"
                        :label="trans('common.editor.leave')"
                        @click="leave"
                    />
                </div>
            </template>
        </UModal>
    </RecordLayout>
</template>

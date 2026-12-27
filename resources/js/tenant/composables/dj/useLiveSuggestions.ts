import { useHttp } from '@inertiajs/vue3';
import nextSongs from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/LiveSuggestionController';
import { NO_LIMIT } from '@/tenant/components/dj/artistRun';
import type { PickedRecord } from '@/tenant/components/dj/SearchPicker.vue';
import { wholeLibrary } from '@/tenant/components/dj/suggestionFilters';
import type {
    LiveSuggestionOptions,
    LiveSuggestionSetup,
    LiveSuggestionsData,
    MixingRulesData,
    PlayingSongData,
} from '@/types';

/** The most suggestions remembered, so shuffling doesn't bring them straight back. */
const MOST_SEEN = 1000;

/** The options as a gig starts: the whole library, and its setlist's mixing rules. */
const startingOptions = (
    setup: LiveSuggestionSetup,
): LiveSuggestionOptions => ({
    pool: wholeLibrary(),
    maxArtistRun: setup.max_artist_run,
    suggestions: setup.suggestions,
    mixingRules: null,
});

/**
 * What to play next during a gig. It follows what's playing, or a song chosen instead until the next
 * one plays. It suggests again as the options change, and remembers them on this device for the gig.
 */
export function useLiveSuggestions(
    gigId: number,
    playing: () => PlayingSongData | null,
    setup: () => LiveSuggestionSetup,
) {
    const http = useHttp();

    // Only the last gig's are kept, so they don't pile up
    const stored = useLocalStorage<{
        gigId: number;
        options: LiveSuggestionOptions;
    } | null>('dj.live-suggestions', null, {
        serializer: { read: JSON.parse, write: JSON.stringify },
    });

    /** Those remembered, with any added since filled in. */
    function firstOptions(): LiveSuggestionOptions {
        const starting = startingOptions(setup());

        if (stored.value?.gigId !== gigId) {
            return starting;
        }

        const remembered = JSON.parse(JSON.stringify(stored.value.options));

        return {
            ...starting,
            ...remembered,
            pool: { ...starting.pool, ...remembered.pool },
        };
    }

    const options = ref(firstOptions());
    const answer = ref<LiveSuggestionsData | null>(null);
    const chosen = ref<PickedRecord | null>(null);
    const mixingRules = ref<MixingRulesData>(setup().mixing_rules);
    const errors = ref<Record<string, string>>({});
    const isLoading = ref(false);
    const hasFailed = ref(false);

    let seen: number[] = [];
    let seenFor = '';
    /** What to load once the suggestions being loaded are in. */
    let next: { after: PickedRecord | null } | null = null;
    /** Something else started playing while suggestions were loading. */
    let hasMovedOn = false;

    const payload = computed(() => {
        const { pool, maxArtistRun, suggestions, mixingRules } = options.value;
        const search = pool.search.trim();
        // Looking for an artist's songs lifts the usual limit on them, as choosing the artist does
        const isLimited =
            maxArtistRun !== NO_LIMIT &&
            !(search && maxArtistRun === setup().max_artist_run);

        return {
            search,
            tags: pool.tags,
            tag_match: pool.tagMatch,
            energy: pool.energy,
            bpm_min: pool.bpmMin,
            bpm_max: pool.bpmMax,
            duration_min: pool.durationMin,
            duration_max: pool.durationMax,
            playlists: pool.playlists,
            artists: pool.artists.map(({ id }) => id),
            exclude_gigs: pool.excludedGigs,
            preference: pool.preference,
            max_artist_run: isLimited ? maxArtistRun : null,
            suggestions,
            mixing_rules: mixingRules ?? setup().mixing_rules,
        };
    });

    /** What was suggested before stays if it doesn't work. */
    async function load(after = chosen.value): Promise<void> {
        if (isLoading.value) {
            next = { after };

            return;
        }

        const using = JSON.stringify(options.value);
        const sending = JSON.stringify(payload.value);
        const sent = JSON.parse(sending);
        const suggestingFor = `${after ? `song:${after.id}` : `play:${playing()?.play_id}`} ${sending}`;

        if (suggestingFor !== seenFor) {
            seen = [];
            seenFor = suggestingFor;
        }

        isLoading.value = true;
        hasFailed.value = false;
        errors.value = {};

        try {
            const found = (await http
                .transform(() => ({
                    ...sent,
                    after_song_id: after?.id ?? null,
                    seen,
                }))
                .post(nextSongs.url(gigId))) as LiveSuggestionsData | undefined;

            // Nothing comes back from a failed validation
            if (!found) {
                throw new Error('invalid');
            }

            const suggested = found.suggestions.map(({ id }) => id);

            answer.value = found;
            chosen.value = after;
            mixingRules.value = sent.mixing_rules;
            // Only options that work are remembered
            stored.value = { gigId, options: JSON.parse(using) };
            seen = [
                ...seen.filter((id) => !suggested.includes(id)),
                ...suggested,
            ].slice(-MOST_SEEN);
        } catch {
            hasFailed.value = true;
            errors.value = { ...(http.errors as Record<string, string>) };
        } finally {
            isLoading.value = false;
            loadNext();
        }
    }

    const isBehind = () =>
        (playing()?.play_id ?? null) !== (answer.value?.play_id ?? null);

    /** Catches up with whatever changed while suggestions were loading. */
    function loadNext() {
        const waiting = next;
        const shouldFollow = hasMovedOn && isBehind();

        next = null;
        hasMovedOn = false;

        if (shouldFollow) {
            load(null);
        } else if (waiting) {
            load(waiting.after);
        }
    }

    // Suggests again once the set's moved on, going back to following it
    watch(
        () => playing()?.play_id,
        () => {
            if (isLoading.value) {
                hasMovedOn = true;
            } else if (isBehind()) {
                load(null);
            }
        },
    );

    watchDebounced(
        () => JSON.stringify(payload.value),
        () => load(),
        { debounce: 300 },
    );

    onMounted(() => load());

    return reactive({
        options,
        answer,
        chosen,
        mixingRules,
        errors,
        isLoading,
        hasFailed,
        shuffle: () => load(),
        follow: (song: PickedRecord | null) => load(song),
    });
}

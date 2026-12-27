import { useHttp } from '@inertiajs/vue3';
import nextSongs from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/LiveSuggestionController';
import { NO_LIMIT } from '@/tenant/components/dj/artistRun';
import type { PickedRecord } from '@/tenant/components/dj/SearchPicker.vue';
import type {
    LiveSuggestionOptions,
    LiveSuggestionSetup,
    LiveSuggestionsData,
    MixingRulesData,
    PlayingSongData,
    SetlistPoolChoices,
} from '@/types';

/** The most suggestions remembered, so shuffling doesn't bring them straight back. */
const MOST_SEEN = 1000;

/** The options as a gig starts: the whole library, and its setlist's mixing rules. */
export function startingOptions(
    setup: LiveSuggestionSetup,
): LiveSuggestionOptions {
    return {
        mode: 'quick',
        pool: {
            tags: [],
            tagMatch: 'any',
            energy: [],
            bpmMin: null,
            bpmMax: null,
            playlists: [],
            artists: [],
            excludedGigs: [],
            preference: 'fresh',
        },
        maxArtistRun: setup.max_artist_run,
        suggestions: setup.suggestions,
        mixingRules: null,
    };
}

/**
 * What to play next during a gig. It follows what's playing, or a song chosen instead until the next
 * one plays. The options are remembered on this device for the gig.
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
    const options = computed(() =>
        stored.value?.gigId === gigId
            ? stored.value.options
            : startingOptions(setup()),
    );

    const answer = ref<LiveSuggestionsData | null>(null);
    const chosen = ref<PickedRecord | null>(null);
    const mixingRules = ref<MixingRulesData>(setup().mixing_rules);
    const errors = ref<Record<string, string>>({});
    const isLoading = ref(false);
    const hasFailed = ref(false);

    let seen: number[] = [];
    let seenAfter = '';
    /** Something else started playing while suggestions were loading. */
    let loadAfter = false;

    /** What the options come to: the ones only in the full list don't count in quick mode. */
    function payload(from: LiveSuggestionOptions) {
        const pool: SetlistPoolChoices = from.pool;
        const isFull = from.mode === 'full';
        const maxArtistRun = isFull
            ? from.maxArtistRun
            : setup().max_artist_run;

        return {
            tags: pool.tags,
            tag_match: pool.tagMatch,
            energy: pool.energy,
            bpm_min: pool.bpmMin,
            bpm_max: pool.bpmMax,
            playlists: isFull ? pool.playlists : [],
            artists: isFull ? pool.artists.map(({ id }) => id) : [],
            exclude_gigs: isFull ? pool.excludedGigs : [],
            preference: pool.preference,
            max_artist_run: maxArtistRun === NO_LIMIT ? null : maxArtistRun,
            suggestions: from.suggestions,
            mixing_rules:
                (isFull ? from.mixingRules : null) ?? setup().mixing_rules,
        };
    }

    /** Whether it worked. What was suggested before stays if not. */
    async function load(
        after = chosen.value,
        using = options.value,
    ): Promise<boolean> {
        if (isLoading.value) {
            loadAfter = true;

            return false;
        }

        const sent = JSON.parse(JSON.stringify(payload(using)));
        const follows = after
            ? `song:${after.id}`
            : `play:${playing()?.play_id}`;

        if (follows !== seenAfter) {
            seen = [];
            seenAfter = follows;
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
            seen = [
                ...seen.filter((id) => !suggested.includes(id)),
                ...suggested,
            ].slice(-MOST_SEEN);

            return true;
        } catch {
            hasFailed.value = true;
            errors.value = { ...(http.errors as Record<string, string>) };

            return false;
        } finally {
            isLoading.value = false;

            if (loadAfter) {
                loadAfter = false;
                followPlaying();
            }
        }
    }

    /** Suggests with new options, remembering them if they're valid. */
    async function change(to: LiveSuggestionOptions): Promise<boolean> {
        const hasWorked = await load(chosen.value, to);

        if (hasWorked) {
            stored.value = { gigId, options: to };
        }

        return hasWorked;
    }

    /** Suggests again if the set's moved on, going back to following it. */
    function followPlaying() {
        if ((playing()?.play_id ?? null) !== (answer.value?.play_id ?? null)) {
            load(null);
        }
    }

    watch(() => playing()?.play_id, followPlaying);

    onMounted(() => load());

    return reactive({
        options,
        answer,
        chosen,
        mixingRules,
        errors,
        isLoading,
        hasFailed,
        change,
        shuffle: () => load(),
        follow: (song: PickedRecord | null) => load(song),
    });
}

import { useHttp } from '@inertiajs/vue3';
import { next } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistBuilderController';
import type {
    MixingRulesData,
    NextSongsData,
    SetSoFarData,
    SongSuggestionData,
} from '@/types';

/** The most suggestions remembered, so shuffling doesn't bring them straight back. */
const MOST_SEEN = 1000;

/**
 * A set being built song by song: the songs so far, and suggestions for the next one. Each change is
 * sent to the server, which works out the mixes, the times and what to suggest.
 */
export function useSongBySong(
    options: () => { mixing_rules: MixingRulesData },
    onFailed: (errors: Record<string, string>) => void,
) {
    const http = useHttp();

    const set = ref<SetSoFarData | null>(null);
    const suggestions = ref<SongSuggestionData[]>([]);
    const mixingCount = ref(0);
    /** The rules the set was last worked out by. */
    const mixingRules = ref<MixingRulesData | null>(null);

    const isLoading = ref(false);
    const hasFailed = ref(false);

    let loadedWith = '';
    /** The options changed while suggestions were loading. */
    let refreshAfter = false;
    let seen: number[] = [];

    /** The songs picked, leaving out those already on the setlist it carries on. */
    const picked = computed(() =>
        (set.value?.songs ?? []).flatMap((song) =>
            song.item_id === null && song.id !== null
                ? [{ ...song, id: song.id, title: song.title ?? '' }]
                : [],
        ),
    );
    const songIds = computed(() => picked.value.map(({ id }) => id));

    /** Whether it worked. The set stays as it was if not. */
    async function load(ids: number[]): Promise<boolean> {
        if (isLoading.value) {
            return false;
        }

        const sent = JSON.stringify(options());
        // Other songs only come first when it's the same suggestions being shuffled, not filtered
        const seenHere =
            ids.at(-1) === songIds.value.at(-1) && sent === loadedWith
                ? seen
                : [];
        isLoading.value = true;
        hasFailed.value = false;

        try {
            const answer = (await http
                .transform(() => ({
                    ...JSON.parse(sent),
                    song_ids: ids,
                    seen: seenHere,
                }))
                .post(next.url())) as NextSongsData | undefined;

            // Nothing comes back from a failed validation
            if (!answer) {
                throw new Error('invalid');
            }

            const suggested = answer.suggestions.map(({ id }) => id);

            set.value = answer.set;
            suggestions.value = answer.suggestions;
            mixingCount.value = answer.mixing_count;
            mixingRules.value = JSON.parse(sent).mixing_rules;
            loadedWith = sent;
            seen = [
                ...seenHere.filter((id) => !suggested.includes(id)),
                ...suggested,
            ].slice(-MOST_SEEN);

            return true;
        } catch {
            hasFailed.value = true;
            onFailed({ ...(http.errors as Record<string, string>) });

            return false;
        } finally {
            isLoading.value = false;

            if (refreshAfter) {
                refreshAfter = false;
                refresh();
            }
        }
    }

    /** Suggests again if the options have changed, or nothing has been suggested yet. */
    function refresh() {
        if (isLoading.value) {
            refreshAfter = true;
        } else if (loadedWith !== JSON.stringify(options())) {
            load(songIds.value);
        }
    }

    return reactive({
        set,
        suggestions,
        mixingCount,
        mixingRules,
        picked,
        isLoading,
        hasFailed,
        refresh,
        shuffle: () => load(songIds.value),
        add: (id: number) => load([...songIds.value, id]),
        remove: (id: number) =>
            load(songIds.value.filter((songId) => songId !== id)),
    });
}

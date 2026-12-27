/** A select can't have a blank value, so no limit on an artist's songs in a row is 0. */
export const NO_LIMIT = 0;

/** How many songs in a row the same artist can have, to choose from. */
export function useArtistRunItems() {
    const { trans } = useTrans();

    return computed(() => [
        ...[1, 2, 3, 4, 5, 10].map((count) => ({
            value: count,
            label: trans('dj.setlists.builder.up_to', { count }),
        })),
        { value: NO_LIMIT, label: trans('dj.setlists.builder.no_limit') },
    ]);
}

/**
 * Songs by only certain artists need them back to back, unless a limit has been chosen
 */
export function useArtistRunLimit(
    choices: () => { pool: { artists: unknown[] }; maxArtistRun: number },
    usual: () => number,
) {
    watch(
        () => choices().pool.artists.length > 0,
        (hasArtists) => {
            if (hasArtists && choices().maxArtistRun === usual()) {
                choices().maxArtistRun = NO_LIMIT;
            } else if (!hasArtists && choices().maxArtistRun === NO_LIMIT) {
                choices().maxArtistRun = usual();
            }
        },
    );
}

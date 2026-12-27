import type { SetlistPoolChoices } from '@/types';

/** Songs from the whole library. */
export const wholeLibrary = (): SetlistPoolChoices => ({
    search: '',
    tags: [],
    tagMatch: 'any',
    energy: [],
    bpmMin: null,
    bpmMax: null,
    durationMin: null,
    durationMax: null,
    playlists: [],
    artists: [],
    excludedGigs: [],
    preference: 'fresh',
});

/** How many filters are set, apart from the search, which is always on show. */
export function filterCount(pool: SetlistPoolChoices): number {
    return [
        pool.tags.length,
        pool.energy.length,
        pool.bpmMin !== null || pool.bpmMax !== null,
        pool.durationMin !== null || pool.durationMax !== null,
        pool.playlists.length,
        pool.artists.length,
        pool.excludedGigs.length,
    ].filter(Boolean).length;
}

/** The same choices with nothing narrowing them down. What's favoured stays, as it leaves nothing out. */
export const withoutFilters = (
    pool: SetlistPoolChoices,
): SetlistPoolChoices => ({ ...wholeLibrary(), preference: pool.preference });

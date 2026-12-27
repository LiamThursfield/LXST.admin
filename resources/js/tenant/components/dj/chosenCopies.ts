import type { BuiltSetData } from '@/types';

/** The copies an AI chose for a set's songs, as library track IDs by song ID. */
export const chosenCopies = (
    set: Pick<BuiltSetData, 'songs'>,
): Record<number, number> =>
    Object.fromEntries(
        set.songs.flatMap(({ id, copy }) => (copy ? [[id, copy.id]] : [])),
    );

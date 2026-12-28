import type { GigPlayData, RequestQueueItemData } from '@/types';

/** A song played at a gig, whether it was reported or marked as played in the request queue. */
export type PlayedSong = Omit<GigPlayData, 'play_id'> & { key_id: string };

/** Without accents, punctuation or capitals, so "beyonce" finds "Beyoncé" and "asap" finds "A$AP". */
const plain = (text: string) =>
    text
        .normalize('NFD')
        .replaceAll('$', 's')
        .replace(/[^\p{L}\p{N}\s]/gu, '')
        .toLowerCase();

const nameOf = (song: { title: string; artist: string | null }) =>
    plain(`${song.title} ${song.artist ?? ''}`);

/**
 * Everything played, latest first, with any requests marked as played that weren't reported. Those
 * without a time come last.
 */
export function songsPlayed(
    plays: GigPlayData[],
    requests: RequestQueueItemData[],
): PlayedSong[] {
    const ids = new Set(plays.map(({ id }) => id));
    const names = new Set(plays.map(nameOf));

    const unreported = requests.filter(
        (request) =>
            !(request.song_id !== null && ids.has(request.song_id)) &&
            !names.has(nameOf(request)),
    );

    const time = (song: PlayedSong) =>
        song.played_at ? Date.parse(song.played_at) : -Infinity;

    return [
        ...plays.map(({ play_id, ...song }) => ({
            ...song,
            key_id: `play-${play_id}`,
        })),
        ...unreported.map((request) => ({
            key_id: `request-${request.id}`,
            id: request.song_id,
            title: request.title,
            artist: request.artist,
            bpm: request.bpm,
            key: request.key,
            played_at: request.played_at,
        })),
    ].sort((a, b) => (time(a) === time(b) ? 0 : time(b) - time(a)));
}

/** The songs with every word searched for in their title or artist, or null when there are none to look for. */
export function searchPlayed(
    songs: PlayedSong[],
    search: string,
): PlayedSong[] | null {
    const words = plain(search).split(/\s+/).filter(Boolean);

    if (!words.length) {
        return null;
    }

    return songs.filter((song) => {
        const name = nameOf(song);

        return words.every((word) => name.includes(word));
    });
}

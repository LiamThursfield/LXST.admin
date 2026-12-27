import type { MixingRulesData } from '@/types';
import type { PickedRecord } from './SearchPicker.vue';

/** What to build a set from, with names as well as IDs, so a prompt makes sense to a person too. */
export type SetlistPromptChoices = {
    brief: string;
    setlist: { id: number; name: string } | null;
    gig: { id: number; name: string } | null;
    minutes: number | null;
    songCount: number | null;
    mustPlay: PickedRecord[];
    start: PickedRecord | null;
    end: PickedRecord | null;
    tags: string[];
    tagMatch: string;
    energy: number[];
    bpmMin: number | null;
    bpmMax: number | null;
    /** In minutes. */
    durationMin: number | null;
    durationMax: number | null;
    artists: string[];
    playlists: string[];
    excludedGigs: Array<{ id: number; name: string }>;
    preference: string;
    maxArtistRun: number | null;
    mixingRules: MixingRulesData;
};

/**
 * Words the builder's choices as a prompt for an AI connected over MCP, which builds the set with
 * the same tools
 */
export function useSetlistPrompt() {
    const { trans } = useTrans();

    const line = (key: string, values: Record<string, string | number> = {}) =>
        trans(`dj.setlists.builder.prompt.lines.${key}`, values);

    const song = ({ id, label, detail }: PickedRecord) =>
        detail
            ? line('song', { title: label, artist: detail, id })
            : line('song_no_artist', { title: label, id });

    function range(min: number | null, max: number | null): string {
        if (min !== null && max !== null) {
            return `${min}–${max}`;
        }

        return min !== null
            ? line('range_min', { min })
            : line('range_max', { max: max ?? 0 });
    }

    return (choices: SetlistPromptChoices): string => {
        const { setlist, gig, minutes, songCount, bpmMin, bpmMax } = choices;
        const { durationMin, durationMax } = choices;
        const details = [
            choices.brief.trim() &&
                line('brief', { brief: choices.brief.trim() }),
            gig && line('gig', { gig: gig.name, id: gig.id }),
            minutes !== null
                ? line('minutes', { minutes })
                : line('song_count', { count: songCount ?? 0 }),
            setlist && line('setlist', { name: setlist.name, id: setlist.id }),
            choices.mustPlay.length &&
                line('must_play', {
                    songs: choices.mustPlay.map(song).join('; '),
                }),
            choices.start && line('start', { song: song(choices.start) }),
            choices.end && line('end', { song: song(choices.end) }),
            choices.tags.length &&
                line(`tags_${choices.tagMatch}`, {
                    tags: choices.tags.join(', '),
                }),
            choices.energy.length &&
                line('energy', { levels: choices.energy.join(', ') }),
            (bpmMin !== null || bpmMax !== null) &&
                line('bpm', { range: range(bpmMin, bpmMax) }),
            (durationMin !== null || durationMax !== null) &&
                line('duration', { range: range(durationMin, durationMax) }),
            choices.artists.length &&
                line('artists', { artists: choices.artists.join('; ') }),
            choices.playlists.length &&
                line('playlists', { playlists: choices.playlists.join('; ') }),
            choices.excludedGigs.length &&
                line('exclude_gigs', {
                    gigs: choices.excludedGigs
                        .map(({ id, name }) => `${name} (${id})`)
                        .join('; '),
                }),
            line(`preference_${choices.preference}`),
            choices.maxArtistRun === null
                ? line('no_artist_limit')
                : line('artist_run', { count: choices.maxArtistRun }),
            line('mixing_rules', {
                rules: JSON.stringify(choices.mixingRules),
            }),
        ].filter(Boolean);

        return [
            line('intro'),
            details.map((detail) => `- ${detail}`).join('\n'),
            line('outro'),
        ].join('\n\n');
    };
}

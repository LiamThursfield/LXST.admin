import type { MixingRulesData, SetlistShortlistData } from '@/types';
import type { PickedRecord } from './SearchPicker.vue';

/** What the set is for. Names of gigs and setlists are left out, as they can name people. */
export type ShortlistPromptChoices = {
    brief: string;
    minutes: number | null;
    mustPlay: PickedRecord[];
    start: PickedRecord | null;
    end: PickedRecord | null;
    maybes: PickedRecord[];
    maxArtistRun: number | null;
    mixingRules: MixingRulesData;
};

/**
 * Words the builder's choices as a prompt for an AI that can't see the library, with the songs it
 * can pick from
 */
export function useShortlistPrompt() {
    const { trans } = useTrans();

    const line = (key: string, values: Record<string, string | number> = {}) =>
        trans(`dj.setlists.builder.prompt.shortlist.${key}`, values);
    const shared = (
        key: string,
        values: Record<string, string | number> = {},
    ) => trans(`dj.setlists.builder.prompt.lines.${key}`, values);

    const song = ({ id, label }: PickedRecord) =>
        line('song', { id, title: label });
    const songs = (picked: PickedRecord[]) => picked.map(song).join('; ');

    return (
        choices: ShortlistPromptChoices,
        shortlist: SetlistShortlistData,
    ): string => {
        const { minutes, start, end, mixingRules: rules } = choices;
        const count = shortlist.songs_needed;
        const details = [
            choices.brief.trim() &&
                shared('brief', { brief: choices.brief.trim() }),
            minutes !== null
                ? line('minutes', { minutes, count })
                : line('song_count', { count }),
            choices.mustPlay.length &&
                shared('must_play', { songs: songs(choices.mustPlay) }),
            start && shared('start', { song: song(start) }),
            end && shared('end', { song: song(end) }),
            choices.maybes.length &&
                line('maybes', { songs: songs(choices.maybes) }),
            choices.maxArtistRun === null
                ? shared('no_artist_limit')
                : shared('artist_run', { count: choices.maxArtistRun }),
            line('bpm', { percent: rules.max_bpm_change }),
            rules.allow_half_time && line('half_time'),
            rules.key_rule !== 'off' && line('keys'),
        ].filter(Boolean);

        return [
            line('intro'),
            details.map((detail) => `- ${detail}`).join('\n'),
            // Only when a song has copies, which are indented under it
            ...(/^ +#/m.test(shortlist.list) ? [line('copies')] : []),
            `${line('reply')}\n\n\`\`\`\n${line('example')}\n\`\`\``,
            `${line('list')}\n\n${shortlist.list}`,
        ].join('\n\n');
    };
}

<?php

namespace App\Services\Dj\Mixing;

use App\Data\Dj\ReadReply;
use App\Data\Dj\SetBrief;
use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryTrack;
use App\Models\Dj\SongTagAssignment;
use App\Services\Dj\Matching\TrackNormaliser;
use App\Services\Dj\SongCopies;
use App\Services\Dj\Tags\SongTagger;

/**
 * Songs written out for an AI that can't see the library to pick from, and its reply read back. Each
 * song has its number, e.g. #123, which the reply is matched by, and each copy of a song that has
 * several has one too, e.g. #123/456.
 */
class Shortlist
{
    /** How many songs there are to pick from for each one the set needs */
    protected const int PER_SONG = 6;

    protected const int MIN_SONGS = 100;

    public function __construct(protected SongTagger $tagger, protected TrackNormaliser $normaliser, protected SongCopies $copies) {}

    /**
     * About how many songs the set needs
     */
    public function songsNeeded(SetBrief $brief): int
    {
        return $brief->minutes === null
            ? (int) $brief->songs
            : max(1, (int) round($brief->minutes * 60 / $brief->rules->playTime(null)));
    }

    /**
     * How many songs to pick from: enough for a real choice, without being too long for a chatbot
     */
    public function size(SetBrief $brief): int
    {
        return min(SongPicker::MAX_CANDIDATES, max(self::MIN_SONGS, self::PER_SONG * $this->songsNeeded($brief)));
    }

    /**
     * A line for each song: its number, title, artist, BPM, key, energy, tags and plays. Its copies go
     * under it when it has several.
     *
     * @param  list<CanonicalTrack>  $songs  With `tagAssignments.tag` and `libraryTracks` loaded
     */
    public function write(array $songs): string
    {
        return implode("\n", array_merge(...array_map(fn (CanonicalTrack $song) => [$this->line($song), ...$this->copyLines($song)], $songs)));
    }

    /**
     * The songs in a reply. When it has a code block with songs in it only that's read, as anything around
     * it may mention others. A number with a different song's title is left unread, as it's likely made up.
     */
    public function read(string $reply): ReadReply
    {
        $lines = preg_split('/\R/u', $this->listIn($reply)) ?: [];
        preg_match_all('/#(\d{1,9})\b/', implode("\n", $lines), $numbers);
        $songs = CanonicalTrack::query()->with('libraryTracks')->findMany(array_unique(array_map(intval(...), $numbers[1])))->keyBy('id');
        $songIds = [];
        $copies = [];
        $unread = [];

        foreach ($lines as $line) {
            // Each number, with the text up to the next one
            preg_match_all('/#(\d{1,9})(?:\/(\d{1,9}))?\b((?:(?!#\d).)*)/u', $line, $matches, PREG_SET_ORDER);
            $lineTitles = '';

            foreach ($matches as $index => [$text, $number, $copy, $rest]) {
                $song = $songs->get((int) $number);

                // Seen already, or part of the title before it, e.g. "#1 Crush"
                if (in_array((int) $number, $songIds, true) || str_contains($lineTitles, "#{$number}")) {
                    continue;
                }

                // A title with a number in it, e.g. "Halo (#1 Remix)", goes on past the next one
                if ($song !== null && preg_match('/#\d/', $song->title) === 1) {
                    $rest .= implode('', array_column(array_slice($matches, $index + 1), 0));
                }

                if ($song === null || ! $this->isTitled($song, $rest)) {
                    $unread[] = trim($text);

                    continue;
                }

                $songIds[] = $song->id;
                $copies += array_filter([$song->id => (int) $copy]);
                $lineTitles .= ' '.$song->title;
            }
        }

        return new ReadReply($songIds, $copies, array_values(array_unique($unread)));
    }

    protected function line(CanonicalTrack $song): string
    {
        $tags = $this->tagger->tagsFor($song);
        $energy = $tags->first(fn (SongTagAssignment $row) => $row->tag->category === SongTagCategory::Energy);
        $names = $tags->reject(fn (SongTagAssignment $row) => $row->tag->category === SongTagCategory::Energy)
            ->map(fn (SongTagAssignment $row) => $row->tag->name);

        /** @var string|null $energyText */
        $energyText = $energy === null ? null : __('dj.setlists.builder.prompt.shortlist.energy', ['level' => $energy->tag->name]);

        return implode(' | ', array_filter([
            "#{$song->id} {$song->title}",
            $song->artist?->name,
            (float) $song->bpm > 0 ? round((float) $song->bpm, 1).' BPM' : null,
            $song->key?->value,
            $energyText,
            $names->implode(', '),
            $this->played($this->copies->plays($song->libraryTracks)),
        ]));
    }

    /**
     * @return list<string>
     */
    protected function copyLines(CanonicalTrack $song): array
    {
        $copies = $this->copies->sorted($song->libraryTracks);
        /** @var string $file */
        $file = __('dj.setlists.builder.prompt.shortlist.file');

        return $copies->count() < 2 ? [] : array_values($copies->map(fn (LibraryTrack $track) => '  '.implode(' | ', array_filter([
            "#{$song->id}/{$track->id} {$track->title}",
            $track->service?->label() ?? $file,
            $track->formattedDuration(),
            $this->played($track->play_count),
        ])))->all());
    }

    protected function played(int $count): string
    {
        return trans_choice('dj.setlists.builder.prompt.shortlist.played', $count);
    }

    protected function listIn(string $reply): string
    {
        preg_match_all('/```[^\n]*\n(.*?)(?:```|\z)/su', $reply, $blocks);
        $list = implode("\n", array_filter($blocks[1], fn (string $block) => preg_match('/#\d/', $block) === 1));

        return $list === '' ? $reply : $list;
    }

    /**
     * Whether the text after a song's number is that song, or has no words to tell by
     */
    protected function isTitled(CanonicalTrack $song, string $text): bool
    {
        $text = TrackNormaliser::key($text);

        if (preg_match('/[a-z]{3}/', $text) !== 1) {
            return true;
        }

        // Without version tags too, as those are often left off
        $copyTitles = array_filter(array_map(TrackNormaliser::key(...), $song->libraryTracks->pluck('title')->all()));

        foreach ([TrackNormaliser::key($song->title), $this->normaliser->titleKey($song->title), ...$copyTitles] as $title) {
            if ($title === '' || str_contains(" {$text} ", " {$title} ")) {
                return true;
            }
        }

        return false;
    }
}

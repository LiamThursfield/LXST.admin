<?php

namespace App\Mcp\Prompts\Dj;

use App\Mcp\Prompts\McpPrompt;
use App\Mcp\Tools\Dj\ListSongsToTag;
use App\Mcp\Tools\Dj\ListSongTags;
use App\Mcp\Tools\Dj\RemoveSongTags;
use App\Mcp\Tools\Dj\TagSongs;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Prompts\Argument;

class TagLibrary extends McpPrompt
{
    protected string $name = 'tag_library';

    protected string $title = 'Tag the library';

    protected string $description = 'Works through songs with missing tags, adding genre, mood, moment, setting and energy to those the assistant knows.';

    public function arguments(): array
    {
        return [
            new Argument('notes', 'How you\'d like songs tagged, e.g. "I play beach clubs, so energy 5 is rare"'),
        ];
    }

    protected function tools(): array
    {
        return [ListSongTags::class, ListSongsToTag::class, TagSongs::class, RemoveSongTags::class];
    }

    public function handle(Request $request): Response
    {
        $notes = trim((string) ($request->validate(['notes' => ['nullable', 'string', 'max:2000']])['notes'] ?? ''));
        $guidance = $notes === '' ? '' : "\n\nMy notes on how to tag:\n\n{$notes}";

        return Response::text(<<<MARKDOWN
            Tag the songs in my library that are missing tags.{$guidance}

            1. Call list_song_tags for the tags you can use. Only use those: don't make up others.
            2. Call list_songs_to_tag with limit 20. Tag the ones you know with tag_songs, then show me what you chose in a table, and ask whether it fits how I'd tag them. Take off anything I disagree with using remove_song_tags, and follow my answer from then on.
            3. Then carry on in batches of 100 without asking each time, sending next_cursor back as cursor until it's null.
            4. If tag_songs returns unknown_tags, send those songs again with one of the closest tags if it fits, or leave it out.

            For each song:

            - Skip it if you don't recognise the recording. Don't guess from the title, artist name or BPM alone: no tag is better than a wrong one. Skipped songs don't come up again as you move on.
            - For a remix or edit, tag that version, not the original. If you only know the original, skip what the remix would change, such as genre and energy.
            - Fill only the categories it's missing. Its BPM, key, Rekordbox genres and playlists can help, but the genres may be wrong, and a playlist's name may say nothing about its songs.
            - Give one or two tags a category, and one energy level. Add general tags only when they clearly apply.

            Finish with a short summary: how many songs you tagged, how many you skipped and any tags you kept wishing were on the list.
            MARKDOWN);
    }
}

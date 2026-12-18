<?php

namespace App\Mcp\Prompts\Dj;

use App\Mcp\Prompts\McpPrompt;
use App\Mcp\Tools\Dj\AssignLibraryTracks;
use App\Mcp\Tools\Dj\DismissMatch;
use App\Mcp\Tools\Dj\GetSong;
use App\Mcp\Tools\Dj\ListMatchSuggestions;
use App\Mcp\Tools\Dj\MergeArtists;
use App\Mcp\Tools\Dj\MergeSongs;
use App\Mcp\Tools\Dj\SearchLibraryTracks;
use App\Mcp\Tools\Dj\SearchSongs;
use Laravel\Mcp\Response;

class TidySongs extends McpPrompt
{
    protected string $name = 'tidy_songs';

    protected string $title = 'Tidy up songs and artists';

    protected string $description = 'Works through the DJ\'s match suggestions and unmatched tracks, so each song and artist counts once.';

    protected function tools(): array
    {
        return [ListMatchSuggestions::class, GetSong::class, SearchSongs::class, DismissMatch::class, SearchLibraryTracks::class, AssignLibraryTracks::class];
    }

    public function handle(): Response
    {
        $merge = $this->canUse(MergeSongs::class) && $this->canUse(MergeArtists::class)
            ? 'For real duplicates, list them for me with the record you\'d keep, and once I agree merge them with merge_songs or merge_artists. Merging can\'t be undone.'
            : 'For real duplicates, list them for me with the record you\'d keep: I\'ll merge them in the admin, as this token can\'t.';

        return Response::text(<<<MARKDOWN
            Tidy up my songs and artists, so each counts once in my stats and song requests.

            1. Call list_match_suggestions. Check each pair with get_song or get_artist (library tracks, BPM, length) before deciding.
            2. {$merge}
            3. Dismiss pairs that are different songs (a remix, "Part 2", a different artist) with dismiss_match. Ask me about any you can't tell apart.
            4. Call search_library_tracks with unmatched true. For each, find the song with search_songs and count it as that song with assign_library_tracks, or as a new song if I don't have it. Leave intros, sound effects and edits you're unsure of for me.
            5. Finish with a short summary of what you changed and what's left for me.

            Work in small batches and show me each one before changing anything.
            MARKDOWN);
    }
}

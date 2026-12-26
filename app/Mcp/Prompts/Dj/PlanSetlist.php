<?php

namespace App\Mcp\Prompts\Dj;

use App\Mcp\Prompts\McpPrompt;
use App\Mcp\Tools\Dj\AddToSetlist;
use App\Mcp\Tools\Dj\BuildSetlist;
use App\Mcp\Tools\Dj\GetTopPlayed;
use App\Mcp\Tools\Dj\ListSetlists;
use App\Mcp\Tools\Dj\SearchSongs;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Prompts\Argument;

class PlanSetlist extends McpPrompt
{
    protected string $name = 'plan_setlist';

    protected string $title = 'Plan a setlist';

    protected string $description = 'Builds a private setlist from a brief, from songs in the DJ\'s library that mix well together.';

    public function arguments(): array
    {
        return [
            new Argument('brief', 'What the setlist is for, e.g. "60 minutes of sunset afro house, must have Water, end on something big"', required: true),
        ];
    }

    protected function tools(): array
    {
        return [ListSetlists::class, SearchSongs::class, BuildSetlist::class, AddToSetlist::class];
    }

    public function handle(Request $request): Response
    {
        $brief = $request->validate(['brief' => ['required', 'string', 'max:2000']])['brief'];
        $history = $this->canUse(GetTopPlayed::class)
            ? 'get_top_played over the last year shows what went down well: lean on it where it suits the brief.'
            : 'Go by what suits the brief.';

        return Response::text(<<<MARKDOWN
            Plan a setlist for this brief:

            {$brief}

            1. Check list_setlists for one I've already started for this, or a similar one to borrow from. Work out from the brief how long the set is (or how many songs), any songs it must have, start with or end with, and anything it rules out. If it's a set of only certain artists, send build_setlist their names as artists, rather than candidates. If the length is missing, ask me, one question at a time.
            2. Find the songs named in the brief with search_songs. Tell me about any that aren't in my library.
            3. Gather candidates with search_songs, by tags, energy and BPM that suit the brief: at least 3 for each song the set needs, about 25 songs an hour, best first. {$history} Leave out intros, sound effects and anything the brief rules out.
            4. When a song has copies, choose the one that suits the set by its version, length and play_count, and send it in build_setlist's copies.
            5. Try build_setlist without save_as. If it's short or has clashes, add candidates that bridge the gap in BPM or key, and try again. Only change the mixing rules if I've said how I mix, e.g. "harmonic only" or "a minute per song". An artist can have up to 2 songs in a row unless I say otherwise: "a run of four J. Cole songs" is max_same_artist_in_a_row 4, with enough of their songs as candidates, and "never back to back" is 1.
            6. Show me the running order with each song's BPM and key, how long the set is, and any transitions that need care. Change what I ask for.
            7. Once I'm happy, save it with save_as. Then use add_to_setlist for songs I don't have, as custom songs, and for anything ruled out, as do_not_play.

            The setlist stays private until I make it public in the admin.
            MARKDOWN);
    }
}

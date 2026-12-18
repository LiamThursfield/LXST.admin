<?php

namespace App\Mcp\Prompts\Dj;

use App\Mcp\Prompts\McpPrompt;
use App\Mcp\Tools\Dj\AddToSetlist;
use App\Mcp\Tools\Dj\CreateSetlist;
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

    protected string $description = 'Drafts a private setlist from a brief, using songs in the DJ\'s library.';

    public function arguments(): array
    {
        return [
            new Argument('brief', 'What the setlist is for, e.g. "wedding, 4 hours, mixed ages, first dance is Perfect by Ed Sheeran"', required: true),
        ];
    }

    protected function tools(): array
    {
        return [ListSetlists::class, CreateSetlist::class, SearchSongs::class, AddToSetlist::class];
    }

    public function handle(Request $request): Response
    {
        $brief = $request->validate(['brief' => ['required', 'string', 'max:2000']])['brief'];
        $history = $this->canUse(GetTopPlayed::class)
            ? 'Use get_top_played over the last year for songs that went down well, and lean on them.'
            : 'Pick songs that suit the brief.';

        return Response::text(<<<MARKDOWN
            Plan a setlist for this brief:

            {$brief}

            1. Check list_setlists for one I've already started for this, or a similar one to borrow from (duplicate_setlist copies one).
            2. {$history} Find each song with search_songs, so it's linked to my library. Add songs I don't have as custom songs, with the artist and title.
            3. Create the setlist with create_setlist and add songs with add_to_setlist: songs named in the brief as must_play, suggestions as maybe, and anything the brief rules out as do_not_play. Add a short note where it helps, e.g. "first dance".
            4. Show me the list grouped by type, and say which songs aren't in my library yet.

            The setlist stays private until I make it public in the admin.
            MARKDOWN);
    }
}

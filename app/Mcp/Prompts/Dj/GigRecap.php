<?php

namespace App\Mcp\Prompts\Dj;

use App\Mcp\Prompts\McpPrompt;
use App\Mcp\Tools\Dj\GetGig;
use App\Mcp\Tools\Dj\GetGigStats;
use App\Mcp\Tools\Dj\GetSetlist;
use App\Mcp\Tools\Dj\ListGigs;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Prompts\Argument;

class GigRecap extends McpPrompt
{
    protected string $name = 'gig_recap';

    protected string $title = 'Recap a gig';

    protected string $description = 'Summarises what the DJ played at a gig, and how it compared with the gig\'s setlist.';

    public function arguments(): array
    {
        return [
            new Argument('gig', 'The gig\'s name, venue or date; leave out for the latest gig'),
        ];
    }

    protected function tools(): array
    {
        return [ListGigs::class, GetGig::class, GetGigStats::class];
    }

    public function handle(Request $request): Response
    {
        $gig = $request->validate(['gig' => ['nullable', 'string', 'max:200']])['gig'] ?? null;
        $which = $gig !== null ? "my gig matching \"{$gig}\"" : 'my latest gig';
        $setlist = $this->canUse(GetSetlist::class)
            ? 'If the gig has a setlist, compare them with get_setlist: which must-plays I played, which I missed, and whether I played any do-not-plays.'
            : 'Skip comparing with the gig\'s setlist, as this token can\'t read setlists.';

        return Response::text(<<<MARKDOWN
            Recap {$which}.

            1. Find it with list_gigs. If more than one gig could match, ask me which.
            2. Get what I played with get_gig, and the numbers with get_gig_stats.
            3. {$setlist}
            4. Write a short recap: when and how long I played, the number of songs, the standout run of songs, the most played artists, and anything worth remembering for next time.

            If the gig has no plays linked, say so and suggest the match_gigs prompt.
            MARKDOWN);
    }
}

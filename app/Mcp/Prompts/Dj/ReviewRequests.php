<?php

namespace App\Mcp\Prompts\Dj;

use App\Mcp\Prompts\McpPrompt;
use App\Mcp\Tools\Dj\GetRequestStats;
use App\Mcp\Tools\Dj\ListGigRequests;
use App\Mcp\Tools\Dj\SetHiddenFromRequests;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Prompts\Argument;

class ReviewRequests extends McpPrompt
{
    protected string $name = 'review_requests';

    protected string $title = 'Review a gig\'s song requests';

    protected string $description = 'Looks back at what guests asked for at a gig: what went unplayed, songs to buy, and requests worth acting on, compared with past gigs.';

    public function arguments(): array
    {
        return [
            new Argument('gig_id', 'The gig\'s id; leave out for the live gig, or the latest one'),
        ];
    }

    protected function tools(): array
    {
        return [ListGigRequests::class, GetRequestStats::class];
    }

    public function handle(Request $request): Response
    {
        $gigId = $request->validate(['gig_id' => ['nullable', 'integer']])['gig_id'] ?? null;
        $which = $gigId !== null ? "gig_id {$gigId}" : 'no gig_id, for the live gig or the latest one';
        $hide = $this->canUse(SetHiddenFromRequests::class)
            ? 'Suggest songs worth hiding from request search (often declined, or on do-not-play lists), and hide them with set_hidden_from_requests only once I agree.'
            : 'Suggest songs worth hiding from request search (often declined, or on do-not-play lists), for me to hide in the admin.';

        return Response::text(<<<MARKDOWN
            Review the song requests from my gig: call list_gig_requests with {$which}.

            1. Summarise how requests went: how many, how many played, accepted, declined or left pending, and the most voted.
            2. List requests that were never played but had several votes or a message, in case I missed something good.
            3. List requested songs I don't have in my library, most asked first, as a shopping list.
            4. Call get_request_stats for the last six months, and say which of this gig's requests keep coming up at other gigs, and what's new.
            5. {$hide}

            Keep it short, and don't quote guests' messages in full unless I ask.
            MARKDOWN);
    }
}

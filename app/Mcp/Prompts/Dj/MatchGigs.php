<?php

namespace App\Mcp\Prompts\Dj;

use App\Mcp\Prompts\McpPrompt;
use App\Mcp\Tools\Dj\CreateGigFromSessions;
use App\Mcp\Tools\Dj\GetHistorySession;
use App\Mcp\Tools\Dj\LinkSessions;
use App\Mcp\Tools\Dj\ListHistorySessions;
use App\Mcp\Tools\Dj\SuggestGigLinks;
use App\Mcp\Tools\Dj\SuggestNewGigs;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Prompts\Argument;

class MatchGigs extends McpPrompt
{
    protected string $name = 'match_gigs';

    protected string $title = 'Match play history to gigs';

    protected string $description = 'Links the DJ\'s unlinked history sessions to their gigs, making gigs for sets that have none, and asks about anything unclear.';

    public function arguments(): array
    {
        return [
            new Argument('since', 'Only sessions from this date on (YYYY-MM-DD), e.g. since the last tidy-up'),
        ];
    }

    protected function tools(): array
    {
        return [ListHistorySessions::class, GetHistorySession::class, SuggestGigLinks::class, SuggestNewGigs::class, LinkSessions::class, CreateGigFromSessions::class];
    }

    public function handle(Request $request): Response
    {
        $since = $request->validate(['since' => ['nullable', 'date_format:Y-m-d']])['since'] ?? null;
        $range = $since !== null ? "played on or after {$since}" : 'whenever they were played';

        return Response::text(<<<MARKDOWN
            Match my unlinked play history to my gigs, for sessions {$range}.

            1. Call suggest_gig_links for sessions played during gigs I already have. Link the clear ones with link_sessions.
            2. Call suggest_new_gigs for groups of sessions with no gig. Before creating any, show me each group (date, times, how many plays, a few track titles) and ask me what the gig was, so you can name it after the venue or event. Then create them with create_gig_from_sessions.
            3. List what's still unlinked with list_history_sessions (linked "unlinked"). Check unclear ones with get_history_session: a short session at home in the afternoon is probably practice, not a gig.
            4. Finish with a short summary: sessions linked, gigs created, and anything you left for me to decide.

            Don't guess a gig's name or venue, and ask before linking a session you're not sure about.
            MARKDOWN);
    }
}

<?php

namespace App\Mcp\Servers;

use App\Mcp\Prompts\Dj\GigRecap;
use App\Mcp\Prompts\Dj\MatchGigs;
use App\Mcp\Prompts\Dj\PlanSetlist;
use App\Mcp\Prompts\Dj\ReviewRequests;
use App\Mcp\Prompts\Dj\TagLibrary;
use App\Mcp\Prompts\Dj\TidySongs;
use App\Mcp\Prompts\McpPrompt;
use App\Mcp\Tools\Dj\AddManualPlay;
use App\Mcp\Tools\Dj\AddToSetlist;
use App\Mcp\Tools\Dj\AssignLibraryArtists;
use App\Mcp\Tools\Dj\AssignLibraryTracks;
use App\Mcp\Tools\Dj\BuildSetlist;
use App\Mcp\Tools\Dj\CheckSetlist;
use App\Mcp\Tools\Dj\CleanUpSongs;
use App\Mcp\Tools\Dj\CreateGig;
use App\Mcp\Tools\Dj\CreateGigFromSessions;
use App\Mcp\Tools\Dj\CreateSetlist;
use App\Mcp\Tools\Dj\DismissMatch;
use App\Mcp\Tools\Dj\DuplicateSetlist;
use App\Mcp\Tools\Dj\GetArtist;
use App\Mcp\Tools\Dj\GetGig;
use App\Mcp\Tools\Dj\GetGigStats;
use App\Mcp\Tools\Dj\GetHistorySession;
use App\Mcp\Tools\Dj\GetRequestStats;
use App\Mcp\Tools\Dj\GetSetlist;
use App\Mcp\Tools\Dj\GetSong;
use App\Mcp\Tools\Dj\GetTopPlayed;
use App\Mcp\Tools\Dj\LinkSessions;
use App\Mcp\Tools\Dj\ListGigRequests;
use App\Mcp\Tools\Dj\ListGigs;
use App\Mcp\Tools\Dj\ListHistorySessions;
use App\Mcp\Tools\Dj\ListMatchSuggestions;
use App\Mcp\Tools\Dj\ListSetlists;
use App\Mcp\Tools\Dj\ListSongsToTag;
use App\Mcp\Tools\Dj\ListSongTags;
use App\Mcp\Tools\Dj\MergeArtists;
use App\Mcp\Tools\Dj\MergeSongs;
use App\Mcp\Tools\Dj\RematchLibrary;
use App\Mcp\Tools\Dj\RemoveFromSetlist;
use App\Mcp\Tools\Dj\RemoveManualPlay;
use App\Mcp\Tools\Dj\RemoveSongTags;
use App\Mcp\Tools\Dj\ReorderSetlist;
use App\Mcp\Tools\Dj\SearchArtists;
use App\Mcp\Tools\Dj\SearchLibraryArtists;
use App\Mcp\Tools\Dj\SearchLibraryTracks;
use App\Mcp\Tools\Dj\SearchSongs;
use App\Mcp\Tools\Dj\SetHiddenFromRequests;
use App\Mcp\Tools\Dj\SetSessionsInStats;
use App\Mcp\Tools\Dj\SetVerified;
use App\Mcp\Tools\Dj\SplitLibraryTrack;
use App\Mcp\Tools\Dj\SuggestGigLinks;
use App\Mcp\Tools\Dj\SuggestNewGigs;
use App\Mcp\Tools\Dj\TagSongs;
use App\Mcp\Tools\Dj\UnlinkSessions;
use App\Mcp\Tools\Dj\UpdateArtist;
use App\Mcp\Tools\Dj\UpdateGig;
use App\Mcp\Tools\Dj\UpdateSetlist;
use App\Mcp\Tools\Dj\UpdateSetlistItem;
use App\Mcp\Tools\Dj\UpdateSong;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The tenant's DJ MCP server (`POST /api/mcp/dj` on the tenant's domain), for an AI assistant to
 * tidy up a DJ's play history and their songs and artists, tag songs, and plan setlists, with a tenant API token. Tools are listed the same way as on the
 * content server (see McpTool). See docs/api/mcp.md.
 */
#[Name('LXST.admin DJ')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
    Manages a DJ's data in LXST.admin: matching the sets they played to their gigs, tidying up the songs and artists their libraries' tracks are counted as, tagging songs, and planning setlists.

    Play history and gigs:

    - A history session is one Rekordbox history playlist: the tracks played between opening and closing Rekordbox. Imports bring them in; live sessions come from the now-playing tool. A gig's played tracks are the plays of the sessions linked to it.
    - Rekordbox starts a new session whenever it's relaunched, so one gig is often several sessions. suggest_new_gigs groups unlinked sessions close together; suggest_gig_links finds unlinked sessions played during an existing gig. Start with those, then list_history_sessions with linked "unlinked" for anything left.
    - Not every session is a gig: practice at home stays unlinked, and set_sessions_in_stats can leave it out of stats (which also stops it being suggested). Check a session's plays with get_history_session when unsure, and ask the user about sessions you can't place.
    - A gig can run past midnight, and times are in UTC; each gig has its own timezone, and the DJ's default timezone is given with the sessions. Name a new gig after its venue or event when the user tells you; otherwise it's named after its date. update_gig fills in a gig's venue, location and notes, renames it, or changes its times.
    - create_gig adds a gig that isn't from history, e.g. an upcoming show, with its times on its own clock (YYYY-MM-DDTHH:MM). It returns other gigs at the same time, as the gig may already exist: check list_gigs first when adding several.
    - Gigs made with create_gig or in the admin are listed on the DJ's website; gigs made from history aren't, as not every set is a public gig. update_gig sets what the website shows: is_listed, tags (e.g. genres; a new gig starts with the default tag set's), a public description, an image, a link button (e.g. Tickets) and labels shown in place of its times (e.g. Late). Notes stay private.
    - Linking, unlinking and creating gigs change what a gig shows straight away. Nothing is deleted: a session linked to the wrong gig can be unlinked or linked again.
    - get_gig shows what a gig played; add_manual_play adds songs played on other gear, and remove_manual_play takes back only those. get_gig_stats and get_top_played (the most played songs and artists between two days) help plan from what went down well.

    Songs and artists:

    - A DJ's libraries (e.g. a laptop and a backup USB) each have their own tracks and artists. Each library track is counted as one song, and each library artist as one artist, so a song played from either library counts once. Matching does this automatically by title and name, ignoring case, punctuation, featured artists and version tags like "(Clean)" or "(Intro)".
    - list_match_suggestions finds songs and artists with very alike names that weren't matched: often typos or spellings, but also different songs (a remix, "Part 2"). Check a pair with get_song or get_artist (their library tracks, BPM and length) before acting. Merge real duplicates with merge_songs or merge_artists, keeping the verified record or the better-named one. Dismiss pairs that aren't the same with dismiss_match. Ask the user about pairs you can't tell apart.
    - Merging can't be undone, so it has its own ability, with rematch_library (the automatic rules, run again) and clean_up_songs (deleting songs and artists nothing is counted as any more; it lists them first, and only deletes with confirm once the user agrees). A library track matched to the wrong song can be given its own with split_library_track.
    - search_library_tracks finds tracks as each library has them, including unmatched ones (counted as no song). assign_library_tracks counts tracks as an existing or a new song, and assign_library_artists does the same for library artists.
    - set_verified marks records a person has checked, so matching never changes them; set_hidden_from_requests keeps songs or artists out of song request search, e.g. intros and sound effects.
    - update_song and update_artist correct names and details. Saving verifies the record, so matching never changes it back; only change what you're sure of, such as casing or "feat." formatting.
    - Changes show straight away in stats and in song request search.

    Song tags:

    - A song can have several tags in each category (genre, mood, moment, setting, and general for anything else) and one energy level, from 1 to 5. They come from the DJ, Rekordbox and AI, and count together. The DJ's own choices always win.
    - list_songs_to_tag gives songs with a category missing, and tag_songs tags up to 100 at a time, using only the names on list_song_tags. The tags count straight away, marked as from AI.
    - Only tag recordings you recognise: skip the rest rather than guess from the title. remove_song_tags takes back tags added by AI, and nothing else.
    - search_songs finds songs by tag, energy, BPM, length and key, e.g. for a setlist.

    Setlists:

    - A setlist is a planned list of songs for a gig, e.g. a wedding's: each song is a must_play, a maybe or a do_not_play, with an optional note. Songs come from the library (search_songs) or are custom (an artist, and maybe a title) when the DJ doesn't have them yet.
    - Setlists made here are private. A person makes one public in the admin, for the gig's guests to see; songs added to a public setlist show to them straight away.
    - Guests with a guest pass can add songs too. Only a person can remove those, so change their type instead if they shouldn't be played.
    - build_setlist picks and orders songs into a set that mixes well, from the songs that must be in it and plenty of candidates (search_songs), for a length in minutes or a number of songs. It only knows BPM, key and length, so the candidates are where the vibe comes from. For a set of one artist, send artists instead; to allow a run of an artist's songs, send max_same_artist_in_a_row. Try it without save_as first, then save the one the DJ likes.
    - Some songs have several copies in the library, e.g. an intro edit as a file and the original on TIDAL. search_songs lists them with how often each is played: choose the one that suits the set with copies in build_setlist, or library_track_id elsewhere. It's the one exported to Rekordbox; without a choice, the most played is.
    - duplicate_setlist copies a setlist as a starting point, e.g. for a repeat booking.
    - A setlist's songs are in running order. check_setlist rates how well each mixes into the next by BPM and key, under the setlist's mixing rules, which update_setlist changes. reorder_setlist changes the order.

    Song requests:

    - Guests request songs on a gig's page and upvote others' requests; the DJ accepts, declines or marks them played in the admin. list_gig_requests shows one gig's requests (by default the live gig, or the latest), and get_request_stats the most requested, not-in-library and most declined songs across gigs. Both are read-only; requesters' names aren't shown.

    - Prompts (match_gigs, tidy_songs, tag_library, plan_setlist, gig_recap, review_requests) walk through common jobs step by step.
    - Every call is logged for the site's owners to review.
    MARKDOWN)]
class TenantDjServer extends Server
{
    /** Lists every tool on one page, so clients that don't follow cursors still see them all */
    public int $defaultPaginationLength = 100;

    /** The most a client can ask for, which also caps the default */
    public int $maxPaginationLength = 100;

    /**
     * Tools the token, site or user can't use are left out of the list (see McpTool::shouldRegister())
     *
     * @var array<int, class-string<Server\Tool>>
     */
    protected array $tools = [
        ListGigs::class,
        GetGig::class,
        GetGigStats::class,
        GetTopPlayed::class,
        ListHistorySessions::class,
        GetHistorySession::class,
        SuggestNewGigs::class,
        SuggestGigLinks::class,
        LinkSessions::class,
        UnlinkSessions::class,
        CreateGigFromSessions::class,
        CreateGig::class,
        UpdateGig::class,
        SetSessionsInStats::class,
        AddManualPlay::class,
        RemoveManualPlay::class,
        ListSetlists::class,
        GetSetlist::class,
        CheckSetlist::class,
        BuildSetlist::class,
        CreateSetlist::class,
        UpdateSetlist::class,
        DuplicateSetlist::class,
        AddToSetlist::class,
        UpdateSetlistItem::class,
        RemoveFromSetlist::class,
        ReorderSetlist::class,
        ListGigRequests::class,
        GetRequestStats::class,
        ListMatchSuggestions::class,
        SearchSongs::class,
        GetSong::class,
        SearchArtists::class,
        GetArtist::class,
        DismissMatch::class,
        SplitLibraryTrack::class,
        UpdateSong::class,
        UpdateArtist::class,
        SearchLibraryTracks::class,
        SearchLibraryArtists::class,
        AssignLibraryTracks::class,
        AssignLibraryArtists::class,
        ListSongTags::class,
        ListSongsToTag::class,
        TagSongs::class,
        RemoveSongTags::class,
        SetVerified::class,
        SetHiddenFromRequests::class,
        MergeSongs::class,
        MergeArtists::class,
        RematchLibrary::class,
        CleanUpSongs::class,
    ];

    /**
     * Prompts for common jobs, each listed only when the token can use the tools it needs (see McpPrompt)
     *
     * @var array<int, class-string<McpPrompt>>
     */
    protected array $prompts = [
        MatchGigs::class,
        TidySongs::class,
        TagLibrary::class,
        PlanSetlist::class,
        GigRecap::class,
        ReviewRequests::class,
    ];
}

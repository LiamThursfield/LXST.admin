<?php

/*
| Messages the MCP server (`/api/mcp`) sends back to AI assistants, and the MCP activity log
*/

return [
    'errors' => [
        'not_allowed' => 'This API token can\'t use this tool.',
        'rate_limited' => 'This API token has made too many changes in the last minute. Wait a minute and try again.',
        'not_found' => 'No :type matches that.',
        'unknown_tag' => 'No song tag is called ":name". The closest are: :closest.',
        'unknown_tag_no_match' => 'No song tag is called ":name", or anything like it.',
        'live_page' => 'This page is live, so editing it needs the mcp:cms:publish ability. Ask a person to make the change in the admin, or to unpublish the page first.',
        'live_descendants' => 'Changing this page\'s slug or parent would change the URLs of live pages under it, which needs the mcp:cms:publish ability.',
        'removes_fields' => 'Removing fields isn\'t possible through MCP, as it deletes their content. Keep these fields in the list: :fields. A person can remove them in the admin.',
        'removes_sections' => 'Removing sections isn\'t possible through MCP. Keep these sections in the list: :sections. A person can remove them in the admin.',
        'id_or_slug' => 'Give either the id or the slug.',
        'guest_setlist_item' => 'A guest added this song with a guest pass, so only a person can remove it in the admin. Change its type instead, e.g. to do_not_play.',
        'imported_play' => 'This play was imported from Rekordbox, so it comes back on the next import. Only plays added by hand can be removed; unlink the session instead.',
    ],

    'build_setlist' => [
        'no_songs' => 'Give some songs to build the set from: candidates, artists, must_play, or a start or end song.',
        'unknown_copies' => 'These songs have no such copy: :ids. Use a library_track_id from the song\'s copies in search_songs.',
        'unknown_songs' => 'No songs have these ids: :ids. Find songs with search_songs.',
        'short' => 'The candidates ran out before the set was full. Add more that suit the brief.',
        'long' => 'The songs that must be played take longer than the set, so nothing else was added.',
        'unknown_artist' => 'No songs in the library are by ":name". Check the name with search_songs.',
        'artist_run' => 'An artist plays :count times in a row, more than asked for, as nothing else fitted better. Add candidates by other artists.',
    ],

    'activity' => [
        'title' => 'MCP activity',
        'description' => 'Every tool call AI assistants have made with this site\'s API tokens, including refused ones. Kept for :days days.',
        'empty' => 'No MCP activity yet.',
        'search' => 'Search tools...',
        'all_tokens' => 'All tokens',
        'all_outcomes' => 'All outcomes',
        'revoked_token' => ':name (revoked)',
        'unknown_token' => 'Unknown token',
        'details' => 'Details',
        'changes' => 'Changes',
        'arguments' => 'Arguments',
        'columns' => [
            'time' => 'When',
            'token' => 'Token',
            'tool' => 'Tool',
            'outcome' => 'Outcome',
        ],
    ],
];

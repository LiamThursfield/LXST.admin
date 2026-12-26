# MCP server: let an AI assistant manage a site's content

Each site has an [MCP](https://modelcontextprotocol.io) server. An AI assistant such as Claude Code can use it to read and build the site's templates, pages, menus and CRM forms, instead of someone clicking through the admin. It runs on the site's own domain and needs one of the site's API tokens.

Sites with the DJ module have a second server for the DJ's play history (see [DJ server](#dj-server)).

## Endpoint

```
POST https://{tenant-domain}/api/mcp
Authorization: Bearer {token}
```

The endpoint uses the Streamable HTTP transport, and it's stateless: every request is a single JSON-RPC message. It only exists on tenant domains, never on the central domain. Browser requests from other origins are refused.

## Connecting Claude Code

1. In the site's admin, go to **Site settings › API tokens** and create a token. Give it only the abilities it needs (see below). When you tick an MCP ability, the expiry date is pre-filled 90 days ahead. You can change it, or clear it for a token that never expires. Copy the token: it's only shown once.
2. Put the token in an environment variable, not in a file you commit:

   ```bash
   export LXST_MCP_TOKEN='lxst_…'
   ```

3. Add the server to the project's `.mcp.json`. Claude Code fills in `${LXST_MCP_TOKEN}` when it connects, so the token isn't written into the file:

   ```json
   {
       "mcpServers": {
           "lxst": {
               "type": "http",
               "url": "https://lxst.lxst.digital/api/mcp",
               "headers": {
                   "Authorization": "Bearer ${LXST_MCP_TOKEN}"
               }
           }
       }
   }
   ```

   Or add it for just yourself, with the token in your own Claude Code config:

   ```bash
   claude mcp add --transport http --scope user lxst https://lxst.lxst.digital/api/mcp --header "Authorization: Bearer $LXST_MCP_TOKEN"
   ```

4. Run `/mcp` in Claude Code to check it's connected. Only the tools the token can use are listed.

Locally, after `php artisan tenants:refresh {tenant} --seed`, the admin user has a token named **Claude Code (local)** (`McpSeeder::TOKEN`). It can read and draft content and change templates, menus and forms, but it can't publish. It's a local test token only.

## Abilities

A token needs at least one `mcp:*` ability to connect at all. Each tool needs one ability, and the token's user also needs the admin permission for it. A tool the token can't use isn't listed, and calling it fails as an unknown tool.

| Ability | Tools | The token's user also needs |
| --- | --- | --- |
| `mcp:cms:read` | `get_site_settings`, `list_layouts`, `get_layout`, `list_field_types`, `list_templates`, `get_template`, `list_pages`, `get_page`, `list_menus`, `get_menu` | View content (pages, and listing layouts) or view structure (a layout's content, templates, menus) |
| `mcp:cms:content` | `create_page`, `update_page` (drafts only) | Manage content |
| `mcp:cms:structure` | `create_layout`, `update_layout`, `create_template`, `update_template`, `create_menu`, `update_menu` | Manage structure |
| `mcp:cms:publish` | `publish_page`, `unpublish_page`, and editing pages that are live | Manage content |
| `mcp:crm:forms` | `list_forms`, `get_form`, `create_form`, `update_form` | View / manage forms |
| `mcp:dj:history` (DJ server) | `list_gigs`, `get_gig`, `get_gig_stats`, `get_top_played`, `list_history_sessions`, `get_history_session`, `suggest_new_gigs`, `suggest_gig_links`, `link_sessions`, `unlink_sessions`, `create_gig_from_sessions`, `create_gig`, `update_gig`, `set_sessions_in_stats`, `add_manual_play`, `remove_manual_play` | View gigs (the list, get and suggest tools), and view stats too for `get_gig_stats` and `get_top_played` / manage gigs (the rest; creating a gig too) |
| `mcp:dj:matching` (DJ server) | `list_match_suggestions`, `search_songs`, `get_song`, `search_artists`, `get_artist`, `search_library_tracks`, `search_library_artists`, `dismiss_match`, `split_library_track`, `assign_library_tracks`, `assign_library_artists`, `update_song`, `update_artist`, `set_verified`, `set_hidden_from_requests` | View the library (the list, search and get tools) / manage the library (the rest) |
| `mcp:dj:merge` (DJ server) | `merge_songs`, `merge_artists`, `rematch_library`, `clean_up_songs` (can't be undone) | Manage the library |
| `mcp:dj:tags` (DJ server) | `list_song_tags`, `list_songs_to_tag`, `tag_songs`, `remove_song_tags` | View the library (the list tools) / manage the library (the rest) |
| `mcp:dj:setlists` (DJ server) | `list_setlists`, `get_setlist`, `check_setlist`, `build_setlist`, `create_setlist`, `update_setlist`, `duplicate_setlist`, `add_to_setlist`, `update_setlist_item`, `remove_from_setlist`, `reorder_setlist` | View gigs (the list, get and check tools) / manage setlists (the rest) |
| `mcp:dj:requests` (DJ server) | `list_gig_requests`, `get_request_stats` (read-only) | Manage requests |

- MCP abilities must be ticked on the token one by one. A token made in code with every ability (`*`) doesn't get them.
- A module's tools only exist when the site has that module (CMS, CRM or DJ).
- As with every API token, it stops working when its user can no longer manage API tokens.

**Recommended:** give the assistant's token `mcp:cms:read` and `mcp:cms:content`. Add `mcp:cms:structure` and `mcp:crm:forms` only while you're building the site's layouts, templates, menus and forms. Leave out `mcp:cms:publish`, so a person reviews drafts and publishes them in the admin. On the DJ server, add `mcp:dj:merge` only while someone is watching the assistant tidy up songs and artists.

## DJ server

```
POST https://{tenant-domain}/api/mcp/dj
Authorization: Bearer {token}
```

It works like the content server: the same tokens, rate limits, errors and audit log. Add it to Claude Code as a second server, with a token that has any of the `mcp:dj:*` abilities:

```bash
claude mcp add --transport http --scope user lxst-dj https://lxst.lxst.digital/api/mcp/dj --header "Authorization: Bearer $LXST_MCP_TOKEN"
```

### Play history and gigs

These tools match imported play history to gigs, as on the admin's **DJ › History** page:

- `suggest_new_gigs` groups unlinked sessions close together (Rekordbox starts a new session whenever it's relaunched), and `create_gig_from_sessions` makes a gig from them, running from the first play to the last in the DJ's default timezone.
- `suggest_gig_links` finds unlinked sessions played during an existing gig, for `link_sessions`. `unlink_sessions` undoes a link.
- `create_gig` adds a gig that isn't from history, e.g. an upcoming show, as the admin's gig form does: times on the gig's own clock (`YYYY-MM-DDTHH:MM`), in the DJ's default timezone unless one is given. It's listed on the website unless `is_listed` is false, starts with the default tag set's tags unless `tags` are given, and follows the DJ settings' request settings. Its result lists other gigs at the same time, in case it already exists.
- `update_gig` changes a gig's name, venue, location, notes, timezone, times, or what the website shows (`is_listed`, `tags`, `description`, `image_file_id`, `link_label`, `link_url`, `start_time_label`, `end_time_label`), e.g. after creating it from sessions. Only what's sent changes. Changing only the timezone keeps the gig's times. Request settings stay in the admin, as they change what guests can do on its request page.
- `list_gigs` says whether each gig is listed on the website, and `get_gig` gives its website details.
- `set_sessions_in_stats` leaves practice and other sessions that weren't gigs out of stats and suggestions.
- `add_manual_play` adds a song to what a gig played, e.g. for a gig played on other gear. `remove_manual_play` removes only plays added by hand: imported ones come back on the next import.
- `get_gig` shows a gig's details, setlists, sessions and what it played. `get_gig_stats` gives its stats page's figures, and `get_top_played` the most played songs and artists between two days, as in the annual drop. Both need the view stats permission.
- `list_gigs`, `list_history_sessions` and `get_history_session` (a session's plays) are for anything the suggestions don't cover. Their `from` and `to` days are in the DJ's default timezone; times come back in UTC.

Nothing is deleted: a session linked to the wrong gig can be unlinked or linked again.

### Songs and artists

Each library track is counted as a song, and each library artist as an artist, so the same song in two libraries counts once. Matching does this automatically, and these tools tidy up what it misses, as on the admin's **DJ › Matching** page:

- `list_match_suggestions` lists pairs of songs (by the same artist) or artists with very alike names: typos and spellings, but also different songs like a remix. `get_song` (with its library tracks, BPM and length) and `get_artist` (with each library's spelling) help tell them apart, and `search_songs` and `search_artists` find duplicates the suggestions miss.
- `merge_songs` and `merge_artists` merge a duplicate into the record that's kept, and delete it. They need `mcp:dj:merge`, as a merge can't be undone: only splitting each library track off again gets a song back.
- `dismiss_match` stops a pair that isn't the same from being suggested again.
- `search_library_tracks` and `search_library_artists` show tracks and artists as each library has them, and which song or artist each is counted as. With `unmatched`, they list the ones counted as nothing yet. `assign_library_tracks` and `assign_library_artists` count them as an existing or a new song or artist, as the admin's bulk "assign" does. A song or artist left with nothing is deleted, unless it was verified.
- `set_verified` marks songs or artists as checked, so matching never changes them, or undoes that. `set_hidden_from_requests` keeps songs or artists (with all their songs) out of song request search, e.g. intros and sound effects.
- `rematch_library` runs the automatic rules again over everything imported, and `clean_up_songs` deletes songs that aren't in any library's latest import, on a setlist, requested, played or tagged by hand, along with artists left with no songs (verified ones are kept). Like merging, they need `mcp:dj:merge`. `clean_up_songs` only lists what it would delete unless it's sent `confirm: true`, so the assistant can check with the user first.
- `split_library_track` gives a library track matched to the wrong song a verified song of its own.
- `update_song` and `update_artist` correct names and details. Saving verifies the record, so matching never changes it back.

Changes refresh the DJ API's cached responses, so stats and song request search show them straight away.

### Song tags

Songs are tagged by genre, mood, moment, setting, general and energy (1 to 5), as on the admin's **DJ › Song tags** page. Our server never calls an AI itself: the DJ's own assistant tags songs with these tools.

- `list_song_tags` is the list to choose from. The DJ changes it in the admin, and hidden tags are left out.
- `list_songs_to_tag` lists songs with no tag in at least one category, 100 at a time, with their artist, year, BPM, key, current tags, the genres Rekordbox has for them and the names of the playlists they're in. General is optional, so it only counts when it's asked for with `categories`. `next_cursor` moves past songs left untagged, so one the assistant skips doesn't come up again in the same run.
- `tag_songs` tags up to 100 songs a call. Names match ignoring case, punctuation and spaces. One that isn't on the list is refused and comes back in `unknown_tags` with the closest that are, while the rest are saved.
- Tags count straight away, marked as from AI. They never change what the DJ has done by hand: a tag taken off stays off, and nothing is added to a category tagged by hand. Those come back in `kept_by_dj`.
- `remove_song_tags` takes off tags added by AI, except ones the DJ has accepted. It can't touch tags from the DJ or Rekordbox.
- `search_songs` (`mcp:dj:matching`) gives each song's BPM, key, energy and tags, and filters by them: every one of the `tags`, and any of the `energy` levels and `keys`. Its `search` takes words from the title, the artist or both in any order, ignores punctuation, and tries close spellings when nothing matches well; the best matches come first.

A library of 3,600 songs takes at least 36 calls to `tag_songs`, which count towards the limit on changes (see [Rate limits](#rate-limits)).

### Setlists

A setlist is a planned list of songs for a gig, as on the admin's **DJ › Setlists** page: each song is a must play, a maybe or a do not play, with an optional note. Songs come from the library (`search_songs`, with `mcp:dj:matching`), or are custom (an artist and maybe a title) when the DJ doesn't have them yet.

- `build_setlist` picks and orders songs into a set, from the songs it must have (optionally the first and last) and up to 400 candidates, best first, for a number of minutes or songs.
  - It looks for the order that mixes best by BPM and key, under the same mixing rules as `check_setlist`, with the must plays wherever they fit best. The same request always gives the same set. It knows nothing about vibe: that comes from the candidates the assistant finds.
  - `max_same_artist_in_a_row` is how many songs in a row can be by the same artist: 2 unless changed, or `null` for no limit. Collaborations count, so "J. Cole, Miguel" is a J. Cole song too. It's only broken when nothing else fits, and the reply says so.
  - `artists` makes a set from only certain artists, e.g. `["J. Cole"]`, without listing candidates: it uses all their songs still in a library, with collaborations, most played first. There's no limit on songs in a row unless one is sent. Songs hidden from requests are left out.
  - Without `save_as` nothing is saved. With it, the set becomes a new private setlist, with the must plays as must play and the rest as maybe.
  - Songs played at past gigs are picked like any others. `exclude_gig_ids` leaves out what those gigs played, and `exclude_song_ids` leaves out any others.
- Some songs have several copies in the DJ's libraries, e.g. an intro edit as a file and the original on TIDAL. `search_songs` lists a song's `copies` when there's a choice, with each one's play count, and `build_setlist` (`copies`), `add_to_setlist` and `update_setlist_item` (`library_track_id`) say which to use. A person exports the setlist to Rekordbox from its page in the admin, with those copies, or the most played where none is chosen.
- `add_to_setlist` adds one song, or up to 200 in order with `songs`: all of them, or none if any is wrong.
- `create_setlist`, `build_setlist` and `duplicate_setlist` always make private setlists. Making one public, for the gig's guests to see, is for a person in the admin, and `update_setlist` can't change it.
- On a public setlist, songs added, changed or reordered show to guests straight away.
- `check_setlist` rates how well each song mixes into the next in the running order, as on the setlist's page, by BPM and key: good, ok, clash, or unknown when a BPM or key isn't known. Songs marked do not play are left out. It goes by the setlist's mixing rules, which `update_setlist` changes: the key rule (off, harmonic or fuzzy) and whether it's required, how far a song can be key shifted, the biggest BPM change, and whether half and double time count. They also say how much of each song is played (65% unless changed, or the same number of seconds for every song), which is what a set's length is worked out from.
- `remove_from_setlist` can't remove songs guests added with a guest pass: a person removes those in the admin, or the assistant changes their type with `update_setlist_item`. Setlists themselves can't be deleted.

### Song requests

Guests request songs on a gig's page, as on the admin's **DJ › Requests** page. The request tools only read them: accepting, declining and opening or closing requests stay in the admin.

- `list_gig_requests` shows one gig's requests by status, with votes, the guest's message, whether the song is in the library and its types on the gig's setlists. Without `gig_id`, it's the gig pinned as live, or else the latest gig that has started.
- `get_request_stats` covers every gig starting between two days: the most requested songs, requested songs not in the library, and the most declined.
- Requesters' names are left out: the tools are for what was asked for, not who asked.

### Prompts

The DJ server also offers prompts: step-by-step instructions for common jobs, which clients such as Claude Code show as slash commands (e.g. `/mcp__lxst-dj__match_gigs`). A prompt is only listed when the token can use every tool it needs, and it mentions optional tools (merging, top played, setlists) only when the token can use them. Prompts change nothing themselves: the assistant still calls the tools, and checks with the user before anything unclear or permanent.

| Prompt | Arguments | Needs |
| --- | --- | --- |
| `match_gigs` | `since` (optional date) | `mcp:dj:history` |
| `tidy_songs` | none | `mcp:dj:matching` (merges with `mcp:dj:merge` too) |
| `tag_library` | `notes` (optional, how to tag) | `mcp:dj:tags` |
| `plan_setlist` | `brief` (required) | `mcp:dj:setlists` and `mcp:dj:matching` |
| `gig_recap` | `gig` (optional name, venue or date) | `mcp:dj:history` (compares with the setlist with `mcp:dj:setlists` too) |
| `review_requests` | `gig_id` (optional) | `mcp:dj:requests` (hides songs from request search with `mcp:dj:matching` too) |

The local MCP token (above) has `mcp:dj:history`, `mcp:dj:matching`, `mcp:dj:tags`, `mcp:dj:setlists` and `mcp:dj:requests`, but not `mcp:dj:merge`, on sites with the DJ module.

## What the tools can and can't do

- **Same rules as the admin.** Every change runs the admin's own validation and permission checks as the token's user, and is saved the same way. Validation errors come back as a tool error listing each field's problem, and nothing is saved.
- **Pages are drafts.** `create_page` always makes a draft, and publishing fields sent with it are ignored. `update_page` can't change a page that's live, or rename or move a draft that has live pages under it, without `mcp:cms:publish`.
- **Layouts, templates, menus and forms go live straight away.** They have no draft state, which is why they have their own abilities. A layout's content shows on every page that uses it.
- **Nothing can be deleted.** There are no delete tools, apart from merging and cleaning up DJ songs and artists (`mcp:dj:merge`), which delete duplicates and unused records, taking off song tags added by AI, and taking back songs added to a setlist or plays added to a gig by hand. `update_template` and `update_form` refuse to drop existing fields, as that would delete their content or answers. A person can remove fields in the admin.
- **Updates are partial.** Only what you send changes. Page and layout content, and page metadata, are merged field by field. A list you send (template fields, sections, menu items, form fields) replaces the whole list. Existing fields and sections are matched by `id`, or by slug or name when there's no id.
- **Rich text can be sent as HTML.** It's sanitised to what the editor allows and stored as the editor's JSON plus HTML, like content saved in the admin.
- Submissions, contacts, files and settings other than the public site settings aren't available.

`list_field_types` describes each field type's settings and the shape of its value in page content. The server's instructions, sent when a client connects, sum up the rules above for the assistant.

## Audit log

Every tool call is logged, including reads, refused calls and validation failures. Each entry records:

- the token (its name is kept even after it's revoked) and the token's user
- the tool and the target (e.g. `page #12`)
- the outcome: `success`, `denied`, `invalid`, `rate_limited` or `error`
- the arguments, with long values shortened
- the before and after value of each attribute that changed
- the IP address and user agent

Whoever can manage API tokens sees the log in **Site settings › API tokens › MCP activity**, filtered by token and outcome. Entries are deleted after 180 days (`API_MCP_AUDIT_RETENTION_DAYS`) by the daily `api:prune-mcp-audit-logs` command.

## Rate limits

- Every request counts towards the token's limit (`api.tokens.rate_limit_per_minute`, 120 a minute by default). Over it, the server responds `429` with `Retry-After`.
- Tools that change something have their own limit per token: 30 a minute by default (`API_MCP_WRITES_PER_MINUTE`). Over it, the tool returns an error and nothing is saved. Wait a minute and try again.

## Errors

| Status | When |
| --- | --- |
| `401` | No token, or an invalid, expired or revoked one, or its user can no longer manage API tokens. Comes with a `WWW-Authenticate` header |
| `403` | A token without any `mcp:*` ability, or a browser request from another origin |
| `404` | The central domain, which has no MCP server |
| `429` | Over the token's rate limit |

Inside a successful response, a tool that fails returns `isError: true` with a message: validation errors, a change that needs another ability, a record that doesn't exist, or the write limit. Unexpected errors are logged on the server and come back as a generic message.

## Security notes

- Keep tokens out of committed files, screenshots and shell history. Anyone with a token can do everything its abilities allow until it expires or is revoked. Revoke a token in **Site settings › API tokens** as soon as it might have leaked.
- An AI assistant acts on what it reads. If it's manipulated (prompt injection), it can make any change its token allows. Drafts-only pages, no deletes and the audit log limit the damage. Keeping `mcp:cms:structure` and `mcp:crm:forms` off day-to-day tokens closes the rest.

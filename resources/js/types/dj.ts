import type { CaptchaWidgetData, SelectItem } from './ui';

/** A DJ library, as returned by `LibraryResource`. */
export type LibraryData = {
    id: number;
    name: string;
    source: string;
    source_label: string;
    tracks_count: number;
    /** Tracks the latest import no longer had; kept for history. */
    missing_tracks_count: number;
    artists_count: number;
    history_sessions_count: number;
    /** Hides the songs only in it from song request search. */
    is_hidden_from_requests: boolean;
    last_imported_at: string | null;
    can_import: boolean;
    can_update: boolean;
    actions?: any[];
};

/** An import's status (see backend `ImportStatus`). */
export type LibraryImportStatus =
    'pending' | 'processing' | 'completed' | 'failed';

/** A library import, as returned by `LibraryImportResource`. */
export type LibraryImportData = {
    id: number;
    library: string;
    source_label: string;
    status: LibraryImportStatus;
    status_label: string;
    is_running: boolean;
    /** 0 to 100. */
    progress: number;
    original_filename: string;
    counts: Record<string, number> | null;
    error: string | null;
    user: string | null;
    created_at: string;
    finished_at: string | null;
};

/** A track's musical key, in each notation. */
export type MusicalKeyData = {
    value: string;
    camelot: string;
    open_key: string;
    standard: string;
    label: string;
};

/** A library track, as returned by `LibraryTrackResource`. */
export type LibraryTrackData = {
    id: number;
    title: string;
    artist: { id: number; name: string } | null;
    library: string;
    genre: string | null;
    bpm: number | null;
    /** e.g. 3:45 */
    duration: string | null;
    key: MusicalKeyData | null;
    play_count: number;
    rating: number | null;
    date_added: string | null;
    service: string | null;
    is_missing: boolean;
    /** Its song is hidden from song requests, itself or with its artist. */
    is_hidden_from_requests: boolean;
    url: string;
};

/** A library track with its canonical record and history, as returned by `LibraryTrackDetailResource`. */
export type LibraryTrackDetailData = LibraryTrackData & {
    album: string | null;
    label: string | null;
    year: number | null;
    comments: string | null;
    location: string | null;
    service_track_id: string | null;
    source_track_id: string;
    missing_since: string | null;
    tags: Array<{ name: string; category: string | null }>;
    canonical: {
        id: number;
        title: string;
        artist: string | null;
        bpm: number | null;
        duration: string | null;
        key: MusicalKeyData | null;
        is_verified: boolean;
        is_hidden_from_requests: boolean;
        is_artist_hidden_from_requests: boolean;
    } | null;
    other_sources: Array<{
        id: number;
        title: string;
        library: string;
        source: string;
        is_missing: boolean;
        url: string;
    }>;
    history_plays_count: number;
    history_plays: Array<{ session: string; played_at: string | null }>;
};

/** Where a song's tag came from (see backend `SongTagSource`). */
export type SongTagSource = 'manual' | 'rekordbox' | 'ai';

/** A category of song tags, with a song's tags in it (see backend `SongController`). */
export type SongTagCategoryData = {
    value: string;
    label: string;
    /** The song has one at most, e.g. an energy level. */
    is_single: boolean;
    tags: Array<{
        id: number;
        name: string;
        source: SongTagSource;
        source_label: string;
        /** From AI, and nobody has checked it. */
        needs_review: boolean;
        /** The playlists linked to it that the song is in, if it's from Rekordbox. */
        playlists: string[];
    }>;
    /** The tags to choose from; empty for those who can't change them. */
    options: Array<{ id: number; name: string }>;
};

/** A category of song tags, with every tag in it, to filter by or add to songs (see backend `SongController`). */
export type SongTagOptionsData = {
    value: string;
    label: string;
    is_single: boolean;
    tags: Array<{ id: number; name: string; is_hidden: boolean }>;
};

/** A playlist, and the tags its songs get, if any (see backend `SongTagController`). */
export type PlaylistTagsData = {
    id: number;
    name: string;
    /** The folders it's in, outermost first. */
    folders: string[];
    library: string;
    songs_count: number;
    songs_url: string;
    tag_ids: number[];
};

/** A library's playlists, to filter songs by (see backend `SongController`). */
export type PlaylistLibraryData = {
    id: number;
    name: string;
    playlists: Array<{
        id: number;
        name: string;
        /** The folders it's in, outermost first. */
        folders: string[];
    }>;
};

/** One of a song's tags, as listed when browsing (see backend `SongResource`). */
export type SongListTagData = {
    id: number;
    name: string;
    category: string;
    source: SongTagSource;
    source_label: string;
    /** From AI, and nobody has checked it. */
    needs_review: boolean;
};

/** A tag in the list songs can have (see backend `SongTagController`). */
export type SongTagData = {
    id: number;
    name: string;
    is_hidden: boolean;
    songs_count: number;
    /** The song list, showing those with it. */
    songs_url: string;
};

/** A category of the song tag list. */
export type SongTagListData = {
    value: string;
    label: string;
    /** Its tags can't be changed, e.g. the energy levels. */
    is_fixed: boolean;
    tags: SongTagData[];
};

/** A My Tag or genre name in the libraries, and the song tags it means (see backend `RekordboxNames`). */
export type RekordboxNameData = {
    key: string;
    name: string;
    status: 'unmatched' | 'matched' | 'ignored';
    songs_count: number;
    /** Someone has said what it means, rather than it matching a tag's name. */
    is_saved: boolean;
    tag_ids: number[];
};

/** A library artist, as returned by `LibraryArtistResource`. */
export type LibraryArtistData = {
    id: number;
    name: string;
    library: string;
    tracks_count: number;
    tracks_url: string;
    /** Its canonical artist is hidden from song requests. */
    is_hidden_from_requests: boolean;
    /** The artist counted once across libraries. */
    canonical_url: string | null;
};

/** One side of a suggested duplicate pair on the matching page. */
export type MatchCandidate = {
    id: number;
    name: string;
    detail: string | null;
    sources_count: number;
    is_verified: boolean;
    url: string;
};

/** A suggested pair of canonical records that might be the same. */
export type MatchSuggestion = {
    similarity: number;
    first: MatchCandidate;
    second: MatchCandidate;
};

/** A merge or split, as returned by `CanonicalMergeResource`. */
export type CanonicalMergeData = {
    id: number;
    record: 'artist' | 'track';
    record_label: string;
    action: 'merge' | 'split';
    action_label: string;
    source_name: string;
    target_name: string;
    moved_count: number;
    /** Null when the re-match did it. */
    user: string | null;
    created_at: string;
};

/** A canonical track ("song"), as returned by `SongResource`. */
export type SongData = {
    id: number;
    title: string;
    artist: { id: number; name: string } | null;
    bpm: number | null;
    duration: string | null;
    key: MusicalKeyData | null;
    is_verified: boolean;
    is_hidden_from_requests: boolean;
    is_artist_hidden_from_requests: boolean;
    library_tracks_count: number;
    libraries_count: number;
    tags: SongListTagData[];
    url: string;
};

/** A canonical artist, as returned by `CanonicalArtistResource`. */
export type CanonicalArtistData = {
    id: number;
    name: string;
    is_verified: boolean;
    is_hidden_from_requests: boolean;
    tracks_count: number;
    library_artists_count: number;
    url: string;
};

/** A gig's request settings (see backend `GigRequestSettings`); null means "use the default". */
export type GigRequestSettingsData = {
    requests_mode?: 'open' | 'closed' | 'scheduled' | null;
    requests_open_minutes_before?: number | null;
    max_requests_per_visitor?: number | null;
    max_pending_requests?: number | null;
    allow_custom_requests?: boolean | null;
    show_public_list?: boolean | null;
    allow_upvotes?: boolean | null;
    show_pass_labels?: boolean | null;
    require_captcha?: boolean | null;
    show_tracklist?: boolean | null;
    tracklist_per_page?: number | null;
    tracklist_delay_minutes?: number | null;
};

/** The DJ settings' request defaults, as the gig form shows them. */
export type RequestDefaults = {
    requests_mode: 'open' | 'closed' | 'scheduled';
    requests_mode_label: string;
    requests_open_minutes_before: number;
    max_requests_per_visitor: number;
    max_pending_requests: number;
    allow_custom_requests: boolean;
    show_public_list: boolean;
    allow_upvotes: boolean;
    show_pass_labels: boolean;
    require_captcha: boolean;
    show_tracklist: boolean;
    tracklist_per_page: number;
    tracklist_delay_minutes: number;
    /** Shown on websites in place of a gig's times, unless the gig has its own. */
    start_time_label: string | null;
    end_time_label: string | null;
};

/** A named set of gig tags, as returned by `TagSetResource`. */
export type TagSetData = {
    id: number;
    name: string;
    tags: string[];
    /** New gigs start with its tags. */
    is_default: boolean;
    actions?: any[];
};

/** A tag set a gig's tags can be added from. */
export type TagSetOption = {
    name: string;
    tags: string[];
};

/** A gig, as returned by `GigResource`. */
export type GigData = {
    id: number;
    /** Random, for request links and the public API. */
    public_id: string;
    name: string;
    venue: string | null;
    location: string | null;
    timezone: string;
    starts_at: string;
    ends_at: string;
    /** On the gig's own clock, for datetime-local inputs. */
    starts_at_local: string;
    ends_at_local: string;
    notes: string | null;
    /** Shown in the website's list of gigs. */
    is_listed: boolean;
    tags: string[];
    description: string | null;
    image_file_id: number | null;
    link_label: string | null;
    link_url: string | null;
    /** Shown in place of the time, e.g. "Late"; null uses the DJ settings default. */
    start_time_label: string | null;
    end_time_label: string | null;
    is_pinned: boolean;
    is_current: boolean;
    is_on_now: boolean;
    is_past: boolean;
    requests_open: boolean;
    request_url: string | null;
    request_settings: GigRequestSettingsData;
    effective_request_settings: Required<GigRequestSettingsData>;
    can_update: boolean;
    actions?: any[];
};

/** A setlist song's type (see backend `SetlistSongType`). */
export type SetlistSongType = 'must_play' | 'maybe' | 'do_not_play';

/** A setlist, as returned by `SetlistResource`. */
export type SetlistData = {
    id: number;
    name: string;
    description: string | null;
    visibility: 'private' | 'public';
    visibility_label: string;
    gig: {
        id: number;
        name: string;
        starts_at: string;
        timezone: string;
        url: string;
    } | null;
    counts: Record<SetlistSongType, number>;
    url: string;
    actions?: any[];
};

/** A song on a setlist, as returned by `SetlistItemResource`. */
/** One of a song's copies in the libraries, e.g. an intro edit (see backend `SongCopies`). */
export type SongCopyData = {
    id: number;
    title: string;
    /** The streaming service it plays from, or null for a file. */
    service: string | null;
    duration: string | null;
    /** Rekordbox's own count. */
    play_count: number;
    library: string;
};

/** A setlist as a playlist for one library (see backend `RekordboxPlaylist`). */
export type RekordboxExportData = {
    library_id: number;
    library: string;
    count: number;
    /** Songs that can't go in it. */
    left_out: string[];
};

/** What a playlist of the song list's songs would have for a library. */
export type SongRekordboxExportData = {
    library_id: number;
    library: string;
    songs_count: number;
    /** Every copy of the songs. */
    tracks_count: number;
    left_out_count: number;
};

export type SetlistItemData = {
    id: number;
    title: string;
    artist: string | null;
    is_custom: boolean;
    song_url: string | null;
    bpm: number | null;
    key: MusicalKeyData | null;
    duration: string | null;
    /** Only when there are several, the most played first. */
    copies: SongCopyData[];
    /** The copy chosen, or null to use the most played. */
    library_track_id: number | null;
    type: SetlistSongType | null;
    note: string | null;
    added_by: string | null;
    created_at: string;
};

/** How a setlist's songs should mix into each other (see backend `MixingRules`). */
export type MixingRulesData = {
    key_rule: 'off' | 'harmonic' | 'fuzzy';
    /** Whether keys that don't match are a clash, rather than OK. */
    key_required: boolean;
    /** How many semitones a song can be moved to match, 0 to 2. */
    key_shift: number;
    /** A percentage. */
    max_bpm_change: number;
    allow_half_time: boolean;
    /** How much of each song is played, as a percentage. */
    play_percent: number;
    /** The same time for every song instead, or null to go by the percentage. */
    play_seconds: number | null;
};

/** How well one song mixes into the next (see backend `TransitionRating`). */
export type TransitionRating = 'good' | 'ok' | 'clash' | 'unknown';

/** How one song mixes into the next (see backend `Mix`). */
export type MixData = {
    rating: TransitionRating;
    /** A percentage, after counting half or double time; null when a BPM isn't known. */
    bpm_change: number | null;
    tempo: 'same' | 'half' | 'double' | null;
    /** Null when a key isn't known, or keys aren't looked at. */
    key_match: 'same' | 'compatible' | 'shifted' | 'clash' | null;
    /** How many semitones to move the next song by. */
    key_shift: number;
};

/** One song on a setlist mixing into the next (see backend `Transition`). */
export type TransitionData = MixData & {
    from_item_id: number;
    to_item_id: number;
};

/** How a set is built (see backend `SetlistBuilderType`). */
export type SetlistBuilderType = 'automatic' | 'song_by_song' | 'ai';

/** Whether the DJ's own AI finds songs itself, is given some to pick from, or already has a list. */
export type SetlistAiMode = 'connected' | 'shortlist' | 'reply';

/** Which songs to pick a set from. */
export type SetlistPoolChoices = {
    /** Part of a title or artist. Only for song suggestions. */
    search: string;
    tags: number[];
    tagMatch: string;
    energy: number[];
    bpmMin: number | null;
    bpmMax: number | null;
    /** In minutes. */
    durationMin: number | null;
    durationMax: number | null;
    playlists: number[];
    artists: Array<{ id: number; label: string; detail: string | null }>;
    excludedGigs: number[];
    preference: string;
};

/** The setlist a set is built from (see backend `SetlistBuilderController`). */
export type BuilderSetlistData = {
    id: number;
    name: string;
    gig_id: number | null;
    url: string;
    items: Array<{
        id: number;
        /** Null for a song typed in by hand. */
        song_id: number | null;
        title: string;
        artist: string | null;
        type: SetlistSongType | null;
    }>;
};

/** A song in a set's running order. */
export type SetSongData = {
    title: string | null;
    artist: string | null;
    bpm: number | null;
    key: MusicalKeyData | null;
    is_must_play: boolean;
    /** The copy an AI chose, if any. */
    copy?: SongCopyData | null;
    /** Seconds into the set. */
    starts_at: number;
};

/** A built set that isn't saved yet (see backend `SetlistBuilderController`). */
export type BuiltSetData = {
    songs: Array<SetSongData & { id: number; title: string }>;
    /** Each song into the next, so one fewer than the songs. */
    mixes: MixData[];
    /** In seconds. */
    length: number;
    /** How many songs fitted what it was picked from. */
    matching_count: number;
    /** Made from the songs in an AI's reply, rather than the library. */
    is_from_reply: boolean;
    /** There weren't enough songs to fill it. */
    is_short: boolean;
    warnings: string[];
};

/** A song that could go next in a set (see backend `NextSongs`). */
export type SongSuggestionData = {
    id: number;
    title: string;
    artist: string | null;
    bpm: number | null;
    key: MusicalKeyData | null;
    tags: SongListTagData[];
    /** How the last song mixes into it; null when it would be the first. */
    mix: MixData | null;
};

/** A set being built song by song, after a setlist's own songs if it carries one on. */
export type SetSoFarData = {
    songs: Array<
        SetSongData & {
            /** Null for a song that isn't in the library. */
            id: number | null;
            /** Its place on the setlist, or null for a song that was just picked. */
            item_id: number | null;
        }
    >;
    /** Each song into the next, so one fewer than the songs. */
    mixes: MixData[];
    /** In seconds. */
    length: number;
    /** It isn't as long as was asked for yet. */
    is_short: boolean;
};

/** What a set being built song by song could play next (see backend `SetlistBuilderController`). */
export type NextSongsData = {
    set: SetSoFarData;
    suggestions: SongSuggestionData[];
    /** How many songs mix well with the last one, whether they're suggested or not. */
    mixing_count: number;
};

/** Songs for an AI that can't see the library to pick from (see backend `SetlistBuilderController`). */
export type SetlistShortlistData = {
    /** A line for each song, starting with its number, e.g. #123. */
    list: string;
    count: number;
    /** About how many the set needs. */
    songs_needed: number;
};

/** A play history session, as returned by `HistorySessionResource`. */
export type HistorySessionData = {
    id: number;
    name: string;
    source: 'import' | 'manual' | 'cli';
    library: string | null;
    started_at: string | null;
    ended_at: string | null;
    plays_count: number;
    include_in_stats: boolean;
    /** A live session an imported one covers, whose plays aren't listed or counted. */
    is_superseded: boolean;
    gig: { id: number; name: string; url: string } | null;
    url: string;
};

/** A play, as returned by `PlayedTrackResource`. */
export type PlayedTrackData = {
    id: number;
    title: string | null;
    artist: string | null;
    played_at: string | null;
    session: string;
    is_manual: boolean;
    song_url: string | null;
    track_url: string | null;
};

/** A guest pass, as returned by `GuestPassResource`. */
export type GuestPassData = {
    id: number;
    label: string;
    password: string;
    can_add: boolean;
    status: 'active' | 'expired' | 'revoked';
    /** The last day it works, on the DJ's clock. */
    expires_on: string | null;
    last_used_at: string | null;
    items_count: number;
};

/** Where a song request is in the DJ's queue (see backend `RequestStatus`). */
export type RequestStatus = 'pending' | 'accepted' | 'declined' | 'played';

/** A song request in the DJ's queue, as returned by `RequestQueueItemResource`. */
export type RequestQueueItemData = {
    id: number;
    title: string;
    artist: string | null;
    in_library: boolean;
    song_id: number | null;
    song_url: string | null;
    bpm: number | null;
    key: MusicalKeyData | null;
    status: RequestStatus;
    votes: number;
    requester_name: string | null;
    message: string | null;
    /** The guest pass that asked, with the guest's name. */
    pass: string | null;
    setlist_types: SetlistSongType[];
    was_do_not_play: boolean;
    requested_at: string;
    played_at: string | null;
};

/** The gig a request queue is for. */
export type RequestQueueGig = {
    id: number;
    name: string;
    timezone: string;
    starts_at: string;
    ends_at: string;
    requests_open: boolean;
    /** The gig's own override, or null to follow DJ settings. */
    requests_mode: 'open' | 'closed' | 'scheduled' | null;
    default_requests_mode: string;
    edit_url: string;
};

/** A song a gig played (see backend `RequestQueueController`). */
export type GigPlayData = {
    play_id: number;
    /** Null for a song that isn't in the library. */
    id: number | null;
    title: string;
    artist: string | null;
    bpm: number | null;
    key: MusicalKeyData | null;
    /** Null for one added by hand without a time. */
    played_at: string | null;
};

/** The latest song a gig played. */
export type PlayingSongData = GigPlayData & {
    /** Whether it started recently enough to still be playing. */
    is_on_now: boolean;
};

/** What live suggestions start with and can be narrowed down by. */
export type LiveSuggestionSetup = {
    /** The gig's setlist's, or the defaults. */
    mixing_rules: MixingRulesData;
    key_rules: SelectItem[];
    preferences: Array<SelectItem & { description?: string }>;
    tag_matches: SelectItem[];
    tag_categories: SongTagOptionsData[];
    /** The most used, for filtering with one tap. */
    quick_tags: Array<{ id: number; name: string }>;
    playlist_libraries: PlaylistLibraryData[];
    max_artist_run: number;
    suggestions: number;
    suggestion_counts: number[];
};

/** The options chosen for live suggestions, as remembered on the device. */
export type LiveSuggestionOptions = {
    pool: SetlistPoolChoices;
    maxArtistRun: number;
    suggestions: number;
    /** Null to go by the gig's setlist. */
    mixingRules: MixingRulesData | null;
};

/** What to play next during a gig (see backend `LiveSuggestionController`). */
export type LiveSuggestionsData = {
    /** The play these were suggested during, or null before any. */
    play_id: number | null;
    /** The song they follow, or null when they're songs to start with. */
    after: {
        id: number | null;
        title: string;
        artist: string | null;
        bpm: number | null;
        key: MusicalKeyData | null;
    } | null;
    /** False when too little is known about the latest song, or another was chosen. */
    is_after_latest: boolean;
    suggestions: Array<
        SongSuggestionData & { setlist_type: 'must_play' | 'maybe' | null }
    >;
    mixing_count: number;
};

/** A gig's requests by status. */
export type RequestQueueData = Record<RequestStatus, RequestQueueItemData[]>;

/** A gig's public details, as returned by the public API's `PublicGigResource`. */
export type PublicGigData = {
    id: string;
    name: string;
    venue: string | null;
    location: string | null;
    starts_at: string;
    ends_at: string;
    timezone: string;
    is_on_now: boolean;
    /** Shown in place of the time, e.g. "Late"; null shows the time. */
    start_time_label: string | null;
    end_time_label: string | null;
    tags: string[];
    description: string | null;
    image_url: string | null;
    link: { label: string | null; url: string } | null;
    requests: {
        open: boolean;
        mode: 'open' | 'closed' | 'scheduled';
        opens_at: string | null;
        closes_at: string | null;
        list_id: string | null;
        requires_pass: boolean;
        allow_custom_requests: boolean;
        max_requests_per_visitor: number;
        show_public_list: boolean;
        allow_upvotes: boolean;
        spam_protection: {
            honeypot_field: string;
            token_field: string;
            token: string;
            /** Only needed for the visitor's first request on the gig. */
            captcha: CaptchaWidgetData | null;
        };
    };
    tracklist: {
        enabled: boolean;
        now_playing: PublicTrackData | null;
    };
};

/** A track on a gig's public tracklist (`PublicTrackResource`). */
export type PublicTrackData = {
    id: number;
    title: string;
    artist: string | null;
    played_at: string | null;
};

/** A request on a gig's public list, as returned by the public API. */
export type PublicRequestData = {
    id: number;
    title: string;
    artist: string | null;
    is_custom: boolean;
    status: RequestStatus;
    votes: number;
    requester_name: string | null;
    pass: string | null;
    played_at: string | null;
    voted?: boolean;
};

/** A library song from the public API's search. */
export type PublicSongData = {
    id: number;
    title: string;
    artist: string | null;
    duration?: string | null;
};

/** A setlist, as a guest with a pass sees it (`GuestSetlistResource`). */
export type GuestSetlistData = {
    id: string;
    name: string;
    description: string | null;
    gig: {
        name: string;
        venue: string | null;
        starts_at: string;
        timezone: string;
    } | null;
    pass: { label: string; can_add: boolean };
    types: SelectItem[];
    items: Array<{
        id: number;
        title: string;
        artist: string | null;
        is_custom: boolean;
        type: SetlistSongType | null;
        type_label: string | null;
        note: string | null;
        added_by: string | null;
        is_mine: boolean;
    }>;
};

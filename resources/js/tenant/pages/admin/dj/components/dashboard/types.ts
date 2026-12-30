export type DashboardGig = {
    name: string;
    venue: string | null;
    location: string | null;
    timezone: string;
    starts_at: string;
};

/** The top card: links and numbers the user can't see are null */
export type DashboardTop =
    | {
          state: 'live';
          gig: DashboardGig;
          played: {
              count: number;
              latest: { title: string; artist: string | null } | null;
          } | null;
          pending_requests: number | null;
          booth_url: string | null;
          stats_url: string | null;
      }
    | {
          state: 'upcoming';
          gig: DashboardGig;
          requests_open: boolean;
          setlists: Array<{ name: string; songs: number; url: string }>;
          last_there: {
              starts_at: string;
              timezone: string;
              url: string | null;
          } | null;
      }
    | {
          state: 'finished';
          gig: DashboardGig;
          linked: boolean;
          recap: { tracks: number; minutes: number | null } | null;
          history_url: string | null;
          stats_url: string | null;
      }
    | {
          state: 'nothing';
          create_url: string | null;
          last: DashboardGig | null;
      };

export type ToSortRow = {
    key: 'without_history' | 'unlinked';
    count: number;
    capped: boolean;
    url: string;
};

export type Tagging = { tagged: number; total: number; url: string };

export type LastGig = {
    name: string;
    venue: string | null;
    timezone: string;
    starts_at: string;
    tracks: number;
    minutes: number | null;
    bpm: number | null;
    repeated: number | null;
    stats_url: string;
};

export type VenueRepeats = {
    venue: string;
    sets: number;
    songs: Array<{ title: string; artist: string | null }>;
    more: number;
};

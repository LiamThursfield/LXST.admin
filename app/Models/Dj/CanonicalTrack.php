<?php

namespace App\Models\Dj;

use App\Enums\Dj\MusicalKey;
use App\Enums\Dj\SongTagCategory;
use App\Models\Dj\Concerns\HasDuration;
use Carbon\CarbonImmutable;
use Database\Factories\Dj\CanonicalTrackFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The real-world song behind library tracks, so the same song counts once across libraries
 * and re-imports
 *
 * @property int $id
 * @property int|null $canonical_artist_id
 * @property string $title
 * @property string|null $match_key The title, normalised for matching (see TrackNormaliser)
 * @property string|null $bpm
 * @property int|null $duration In seconds
 * @property MusicalKey|null $key
 * @property CarbonImmutable|null $verified_at When someone confirmed the details, so matching won't change them
 * @property CarbonImmutable|null $hidden_from_requests_at When it was hidden from song request search
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read CanonicalArtist|null $artist
 * @property-read Collection<int, SongTagAssignment> $tagAssignments
 */
class CanonicalTrack extends Model
{
    /** @use HasFactory<CanonicalTrackFactory> */
    use HasDuration, HasFactory;

    protected $table = 'dj_canonical_tracks';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'canonical_artist_id',
        'title',
        'match_key',
        'bpm',
        'duration',
        'key',
        'verified_at',
        'hidden_from_requests_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bpm' => 'decimal:2',
            'duration' => 'integer',
            'key' => MusicalKey::class,
            'verified_at' => 'datetime',
            'hidden_from_requests_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CanonicalArtist, $this>
     */
    public function artist(): BelongsTo
    {
        return $this->belongsTo(CanonicalArtist::class, 'canonical_artist_id');
    }

    /**
     * @return HasMany<LibraryTrack, $this>
     */
    public function libraryTracks(): HasMany
    {
        return $this->hasMany(LibraryTrack::class);
    }

    /**
     * The song on setlists and in gigs' requests
     *
     * @return HasMany<SongListItem, $this>
     */
    public function listItems(): HasMany
    {
        return $this->hasMany(SongListItem::class);
    }

    /**
     * Plays of the song itself, rather than of a library track: added by hand, or reported live
     *
     * @return HasMany<HistoryPlay, $this>
     */
    public function plays(): HasMany
    {
        return $this->hasMany(HistoryPlay::class);
    }

    /**
     * What each source says about the song's tags. SongTagger works out its tags from them.
     *
     * @return HasMany<SongTagAssignment, $this>
     */
    public function tagAssignments(): HasMany
    {
        return $this->hasMany(SongTagAssignment::class);
    }

    /**
     * Whether anything still points at the song, so deleting it would lose something: a library
     * track, a setlist song or request, or a play. Its tags don't count, as they move with its last track.
     */
    public function isInUse(): bool
    {
        return $this->libraryTracks()->exists() || $this->listItems()->exists() || $this->plays()->exists();
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function isHiddenFromRequests(): bool
    {
        return $this->hidden_from_requests_at !== null;
    }

    /**
     * Whether it's hidden from requests, itself or with its artist
     */
    public function isHiddenFromRequestsWithArtist(): bool
    {
        return $this->isHiddenFromRequests() || ($this->artist?->isHiddenFromRequests() ?? false);
    }

    /**
     * Songs hidden from requests, themselves or with their artist (or, with false, the others)
     *
     * @param  Builder<CanonicalTrack>  $query
     */
    public function scopeHiddenFromRequests(Builder $query, bool $hidden = true): void
    {
        if ($hidden) {
            $query->where(fn (Builder $query) => $query
                ->whereNotNull('hidden_from_requests_at')
                ->orWhereHas('artist', fn (Builder $artist) => $artist->whereNotNull('hidden_from_requests_at')));

            return;
        }

        $query->whereNull('hidden_from_requests_at')
            ->whereDoesntHave('artist', fn (Builder $artist) => $artist->whereNotNull('hidden_from_requests_at'));
    }

    /**
     * Songs with any of the tags. Only those shown on them count (see SongTagAssignment::scopeCounted()).
     *
     * @param  Builder<CanonicalTrack>  $query
     * @param  list<int>  $tagIds
     */
    public function scopeTaggedWith(Builder $query, array $tagIds): void
    {
        $query->whereIn('dj_canonical_tracks.id', SongTagAssignment::query()
            ->counted()
            ->whereIn('song_tag_id', $tagIds)
            ->select('canonical_track_id'));
    }

    /**
     * Songs in a library's playlist
     *
     * @param  Builder<CanonicalTrack>  $query
     */
    public function scopeInPlaylist(Builder $query, int $playlistId): void
    {
        $query->whereIn('dj_canonical_tracks.id', LibraryTrack::query()
            ->join('dj_library_playlist_track', 'dj_library_playlist_track.library_track_id', '=', 'dj_library_tracks.id')
            ->where('library_playlist_id', $playlistId)
            ->whereNotNull('canonical_track_id')
            ->select('canonical_track_id'));
    }

    /**
     * Songs at any of the energy levels
     *
     * @param  Builder<CanonicalTrack>  $query
     * @param  list<int>  $levels
     */
    public function scopeAtEnergy(Builder $query, array $levels): void
    {
        $query->whereIn('dj_canonical_tracks.id', SongTagAssignment::query()
            ->counted()
            ->whereIn('song_tag_id', SongTag::query()->where('category', SongTagCategory::Energy)->whereIn('position', $levels)->select('id'))
            ->select('canonical_track_id'));
    }

    /**
     * Songs with no tag in at least one of the categories
     *
     * @param  Builder<CanonicalTrack>  $query
     * @param  list<SongTagCategory>  $categories
     */
    public function scopeMissingTagsIn(Builder $query, array $categories): void
    {
        $query->whereNotIn('dj_canonical_tracks.id', SongTagAssignment::query()
            ->counted()
            ->join('dj_song_tags', 'dj_song_tags.id', '=', 'dj_canonical_track_song_tag.song_tag_id')
            ->whereIn('dj_song_tags.category', $categories)
            ->groupBy('canonical_track_id')
            ->havingRaw('count(distinct dj_song_tags.category) = ?', [count($categories)])
            ->select('canonical_track_id'));
    }

    /**
     * Songs visitors can request: not hidden, themselves or with their artist, and still in a
     * library that isn't hidden, so orphans and songs the latest import dropped are left out
     *
     * @param  Builder<CanonicalTrack>  $query
     */
    public function scopeRequestable(Builder $query): void
    {
        $query->hiddenFromRequests(false)
            ->whereHas('libraryTracks', fn (Builder $tracks) => $tracks
                ->present()
                ->whereHas('library', fn (Builder $library) => $library->whereNull('hidden_from_requests_at')));
    }
}

<?php

namespace App\Models\Dj;

use Carbon\CarbonImmutable;
use Database\Factories\Dj\LibraryPlaylistFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A Rekordbox playlist in one library, as its latest import had it
 *
 * @property int $id
 * @property int $library_id
 * @property string $source_playlist_id The playlist's ID in the source, unique per library
 * @property string $name
 * @property list<string> $folders The names of the folders it's in, outermost first
 * @property int $position Its place among the library's playlists
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Library $library
 * @property-read Collection<int, SongTag> $songTags
 */
class LibraryPlaylist extends Model
{
    /** @use HasFactory<LibraryPlaylistFactory> */
    use HasFactory;

    protected $table = 'dj_library_playlists';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'library_id',
        'source_playlist_id',
        'name',
        'folders',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'folders' => 'array',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Library, $this>
     */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /**
     * Its tracks in order. One can be in it more than once.
     *
     * @return BelongsToMany<LibraryTrack, $this>
     */
    public function tracks(): BelongsToMany
    {
        return $this->belongsToMany(LibraryTrack::class, 'dj_library_playlist_track')
            ->withPivot('position')
            ->orderByPivot('position');
    }

    /**
     * The tags its songs get, if the DJ has linked it to any
     *
     * @return BelongsToMany<SongTag, $this>
     */
    public function songTags(): BelongsToMany
    {
        return $this->belongsToMany(SongTag::class, 'dj_library_playlist_song_tag');
    }

    /**
     * As Rekordbox lists them
     *
     * @param  Builder<LibraryPlaylist>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('library_id')->orderBy('position');
    }
}

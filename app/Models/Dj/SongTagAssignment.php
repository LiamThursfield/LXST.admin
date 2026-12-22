<?php

namespace App\Models\Dj;

use App\Enums\Dj\SongTagSource;
use Carbon\CarbonImmutable;
use Database\Factories\Dj\SongTagAssignmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one source says about a tag on a song. A song's tags are worked out from all of them, so
 * read and change them through SongTagger.
 *
 * @property int $id
 * @property int $canonical_track_id
 * @property int $song_tag_id
 * @property SongTagSource $source
 * @property bool $is_removed Taken off by hand, so no other source's row for the tag counts
 * @property CarbonImmutable|null $reviewed_at When someone checked an AI tag
 * @property int|null $user_id Who added or removed it by hand
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read CanonicalTrack $song
 * @property-read SongTag $tag
 */
class SongTagAssignment extends Model
{
    /** @use HasFactory<SongTagAssignmentFactory> */
    use HasFactory;

    protected $table = 'dj_canonical_track_song_tag';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'canonical_track_id',
        'song_tag_id',
        'source',
        'is_removed',
        'reviewed_at',
        'user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => SongTagSource::class,
            'is_removed' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CanonicalTrack, $this>
     */
    public function song(): BelongsTo
    {
        return $this->belongsTo(CanonicalTrack::class, 'canonical_track_id');
    }

    /**
     * @return BelongsTo<SongTag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(SongTag::class, 'song_tag_id');
    }

    /**
     * Tags someone added by hand, not ones they removed
     *
     * @param  Builder<SongTagAssignment>  $query
     */
    public function scopeAddedByHand(Builder $query): void
    {
        $query->where('source', SongTagSource::Manual)->where('is_removed', false);
    }

    public function isAddedByHand(): bool
    {
        return $this->source === SongTagSource::Manual && ! $this->is_removed;
    }
}

<?php

namespace App\Models\Dj;

use App\Enums\Dj\SongTagCategory;
use App\Enums\Dj\SongTagSource;
use Carbon\CarbonImmutable;
use Database\Factories\Dj\SongTagAssignmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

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

    /**
     * The index on song, tag and source. The queries that compare a song's rows name it, as just after
     * many are added (e.g. by AI) MySQL can choose to read the whole table for each one instead.
     */
    protected const string SONG_INDEX = 'dj_track_song_tag_source_unique';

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

    /**
     * The rows that count as their songs' tags: one for each tag a song has, the same ones as
     * SongTagger::tagsFor() gives. For finding and counting songs by tag.
     *
     * @param  Builder<SongTagAssignment>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $table = $this->getTable();
        $singleCategories = array_filter(SongTagCategory::cases(), fn (SongTagCategory $category) => $category->isSingle());

        $query
            ->where("{$table}.is_removed", false)
            ->whereNotExists(fn (QueryBuilder $removed) => $this->removalsOf($removed, $table))
            // A higher source's row for the same tag, or for the same category if a song has only one of it
            ->whereNotExists(fn (QueryBuilder $higher) => $higher
                ->from("{$table} as higher")
                ->forceIndex(self::SONG_INDEX)
                ->join('dj_song_tags as higher_tag', 'higher_tag.id', '=', 'higher.song_tag_id')
                ->whereColumn('higher.canonical_track_id', "{$table}.canonical_track_id")
                ->where('higher.is_removed', false)
                ->where(function (QueryBuilder $sources) use ($table): void {
                    foreach (SongTagSource::cases() as $source) {
                        $sources->orWhere(fn (QueryBuilder $pair) => $pair
                            ->where("{$table}.source", $source)
                            ->whereIn('higher.source', $source->higher()));
                    }
                })
                ->where(fn (QueryBuilder $same) => $same
                    ->whereColumn('higher.song_tag_id', "{$table}.song_tag_id")
                    ->orWhere(fn (QueryBuilder $single) => $single
                        ->whereIn('higher_tag.category', $singleCategories)
                        ->whereExists(fn (QueryBuilder $tag) => $tag
                            ->from('dj_song_tags as own_tag')
                            ->whereColumn('own_tag.id', "{$table}.song_tag_id")
                            ->whereColumn('own_tag.category', 'higher_tag.category'))))
                ->whereNotExists(fn (QueryBuilder $removed) => $this->removalsOf($removed, 'higher')));
    }

    /**
     * AI tags nobody has accepted or rejected, whether or not another source's row hides them
     *
     * @param  Builder<SongTagAssignment>  $query
     */
    public function scopeUnreviewed(Builder $query): void
    {
        $query
            ->where("{$this->getTable()}.source", SongTagSource::Ai)
            ->whereNull("{$this->getTable()}.reviewed_at")
            ->whereNotExists(fn (QueryBuilder $removed) => $this->removalsOf($removed, $this->getTable()));
    }

    /**
     * AI tags showing on songs that nobody has accepted or rejected
     *
     * @param  Builder<SongTagAssignment>  $query
     */
    public function scopeAwaitingReview(Builder $query): void
    {
        $query->counted()->where("{$this->getTable()}.source", SongTagSource::Ai)->whereNull("{$this->getTable()}.reviewed_at");
    }

    /**
     * Rows taking the given table's (or alias's) tag off its song
     */
    protected function removalsOf(QueryBuilder $query, string $table): QueryBuilder
    {
        return $query
            ->from("{$this->getTable()} as removed")
            ->forceIndex(self::SONG_INDEX)
            ->whereColumn('removed.canonical_track_id', "{$table}.canonical_track_id")
            ->whereColumn('removed.song_tag_id', "{$table}.song_tag_id")
            ->where('removed.is_removed', true);
    }

    /**
     * Whether it's an AI tag nobody has checked. Of the rows for the tags a song shows.
     */
    public function isAwaitingReview(): bool
    {
        return $this->source === SongTagSource::Ai && $this->reviewed_at === null;
    }

    public function isAddedByHand(): bool
    {
        return $this->source === SongTagSource::Manual && ! $this->is_removed;
    }
}

<?php

namespace App\Services\Dj\Tags;

use App\Models\Dj\SongTagAssignment;
use App\Models\Settings\DjSettings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Checking AI's tags. Accepting one keeps it as an AI tag that AI can no longer change. Rejecting one
 * takes it off by hand, so it never comes back. Undoing them is as if AI had never added them, so it
 * can tag the songs again.
 */
class AiTagReview
{
    protected const int CHUNK = 1000;

    public function __construct(
        protected SongTagger $tagger,
        protected DjSettings $settings,
    ) {}

    /**
     * Accepts the AI tags showing on songs. One that another source hides (e.g. an energy level from
     * Rekordbox) hasn't been seen, so it's left unchecked.
     *
     * @param  list<int>  $songIds
     * @param  list<int>|null  $tagIds  Only these tags
     * @return int How many songs had any to accept
     */
    public function accept(array $songIds, ?array $tagIds = null): int
    {
        $rows = $this->awaiting($songIds, $tagIds)->get(['id', 'canonical_track_id']);

        SongTagAssignment::query()->whereKey($rows->modelKeys())->update(['reviewed_at' => now()]);

        return $rows->unique('canonical_track_id')->count();
    }

    /**
     * Rejects the AI tags showing on songs that haven't been accepted
     *
     * @param  list<int>  $songIds
     * @return int How many songs had any to reject
     */
    public function reject(array $songIds, ?User $user = null): int
    {
        return DB::transaction(function () use ($songIds, $user): int {
            $rows = $this->awaiting($songIds)->with(['song', 'tag'])->get();

            foreach ($rows as $row) {
                $this->tagger->removeByHand($row->song, $row->tag, $user);
            }

            return $rows->unique('canonical_track_id')->count();
        });
    }

    /**
     * Undoes every AI tag nobody has accepted or rejected
     *
     * @param  list<int>|null  $songIds  Only on these songs
     * @param  string|null  $since  Only those added from this day on (Y-m-d), as the DJ's timezone has it
     * @return int How many tags were taken off
     */
    public function undo(?array $songIds = null, ?string $since = null): int
    {
        $ids = SongTagAssignment::query()
            ->unreviewed()
            ->when($songIds !== null, fn (Builder $rows) => $rows->whereIn('canonical_track_id', $songIds ?? []))
            ->when($since !== null, fn (Builder $rows) => $rows
                ->where('created_at', '>=', CarbonImmutable::parse((string) $since, $this->settings->default_timezone)->startOfDay()->utc()))
            ->pluck('id');

        DB::transaction(fn () => $ids->chunk(self::CHUNK)
            ->each(fn ($chunk) => SongTagAssignment::query()->whereKey($chunk->all())->delete()));

        return $ids->count();
    }

    /**
     * The days AI added tags that can still be undone, latest first, each with how many were added
     * from then on
     *
     * @return list<array{date: string, tags_count: int}>
     */
    public function days(): array
    {
        // AI tags many songs at once, so there are far fewer times than tags
        $times = SongTagAssignment::query()
            ->unreviewed()
            ->toBase()
            ->selectRaw('created_at, count(*) as tags_count')
            ->groupBy('created_at')
            ->orderByDesc('created_at')
            ->get();

        $days = [];
        $total = 0;

        foreach ($times as $time) {
            $total += (int) $time->tags_count;
            $days[CarbonImmutable::parse((string) $time->created_at, 'UTC')->setTimezone($this->settings->default_timezone)->toDateString()] = $total;
        }

        return array_map(fn (string $date, int $count) => ['date' => $date, 'tags_count' => $count], array_keys($days), array_values($days));
    }

    /**
     * How many songs show AI tags to check
     */
    public function songsCount(): int
    {
        return SongTagAssignment::query()->awaitingReview()->distinct()->count('canonical_track_id');
    }

    /**
     * @param  list<int>  $songIds
     * @param  list<int>|null  $tagIds
     * @return Builder<SongTagAssignment>
     */
    protected function awaiting(array $songIds, ?array $tagIds = null): Builder
    {
        return SongTagAssignment::query()
            ->awaitingReview()
            ->whereIn('canonical_track_id', $songIds)
            ->when($tagIds !== null, fn (Builder $rows) => $rows->whereIn('song_tag_id', $tagIds ?? []))
            ->orderBy('id');
    }
}

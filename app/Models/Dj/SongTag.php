<?php

namespace App\Models\Dj;

use App\Enums\Dj\SongTagCategory;
use Carbon\CarbonImmutable;
use Database\Factories\Dj\SongTagFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A tag songs are described with, e.g. the genre "Afro House". Every site starts with a list (see
 * the tenant migrations). Not to be confused with a TagSet, which holds tags for gigs, or a
 * LibraryTag, a Rekordbox My Tag in one library.
 *
 * @property int $id
 * @property SongTagCategory $category
 * @property string $name
 * @property string $match_key The name, normalised (see keyFor()), unique in its category
 * @property int $position Its place in its category; an energy tag's is its level
 * @property bool $is_hidden No longer offered, but kept on the songs that have it
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class SongTag extends Model
{
    /** @use HasFactory<SongTagFactory> */
    use HasFactory;

    protected $table = 'dj_song_tags';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'category',
        'name',
        'match_key',
        'position',
        'is_hidden',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => SongTagCategory::class,
            'position' => 'integer',
            'is_hidden' => 'boolean',
        ];
    }

    /**
     * @return HasMany<SongTagAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(SongTagAssignment::class);
    }

    /**
     * The key two names share when they're the same tag, ignoring case, punctuation and spaces,
     * e.g. "Afro House", "Afrohouse" and "afro-house" are all "afrohouse"
     */
    public static function keyFor(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($name)));
    }

    /**
     * In the order they're listed within a category
     *
     * @param  Builder<SongTag>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('name');
    }
}

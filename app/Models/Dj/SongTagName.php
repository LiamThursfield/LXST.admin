<?php

namespace App\Models\Dj;

use Carbon\CarbonImmutable;
use Database\Factories\Dj\SongTagNameFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * What a My Tag or genre name from Rekordbox means, e.g. "RnB" is the tag R&B, or that it's ignored.
 * Names without one mean the song tags of the same name (see RekordboxNames).
 *
 * @property int $id
 * @property string $name
 * @property string $match_key The name, normalised (see SongTag::keyFor()), unique
 * @property bool $is_ignored
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, SongTag> $tags
 */
class SongTagName extends Model
{
    /** @use HasFactory<SongTagNameFactory> */
    use HasFactory;

    protected $table = 'dj_song_tag_names';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'match_key',
        'is_ignored',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_ignored' => 'boolean',
        ];
    }

    /**
     * The tags songs with the name get. None if it's ignored.
     *
     * @return BelongsToMany<SongTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(SongTag::class, 'dj_song_tag_name_song_tag');
    }
}

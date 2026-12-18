<?php

namespace App\Models\Dj;

use Carbon\CarbonImmutable;
use Database\Factories\Dj\TagSetFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A named set of gig tags (e.g. "Club night": Afro House, R&B, Hip-Hop), added to a gig in one go.
 * At most one is the default, whose tags fill in a new gig's.
 *
 * @property int $id
 * @property string $name
 * @property list<string> $tags
 * @property bool $is_default
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class TagSet extends Model
{
    /** @use HasFactory<TagSetFactory> */
    use HasFactory;

    protected $table = 'dj_tag_sets';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'tags',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'is_default' => 'boolean',
        ];
    }

    /**
     * Sets in the order they're offered: the default first, then by name
     *
     * @param  Builder<TagSet>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderByDesc('is_default')->orderBy('name');
    }

    /**
     * The default set's tags, which fill in a new gig's; none without a default
     *
     * @return list<string>
     */
    public static function defaultTags(): array
    {
        return self::query()->where('is_default', true)->first()->tags ?? [];
    }

    /**
     * Saves the set, and when it's the default, makes it the only one
     *
     * @param  array{name: string, tags: list<string>, is_default: bool}  $attributes
     */
    public function saveWith(array $attributes): void
    {
        DB::transaction(function () use ($attributes) {
            if ($attributes['is_default']) {
                self::query()->where('is_default', true)->whereKeyNot($this->id)->update(['is_default' => false]);
            }

            $this->fill($attributes)->save();
        });
    }
}

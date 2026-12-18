<?php

namespace App\Models\Dj;

use App\Data\Dj\EffectiveRequestSettings;
use App\Data\Dj\GigRequestSettings;
use App\Enums\Dj\RequestsMode;
use App\Enums\Dj\SongListKind;
use App\Models\FileManager\File;
use App\Models\Settings\DjSettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\Dj\GigFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A gig: the backbone for requests, setlists and stats. Times are stored in UTC and shown in the
 * gig's own timezone.
 *
 * @property int $id
 * @property string $public_id Random, for request links and the public API
 * @property string $name
 * @property string|null $venue
 * @property string|null $location
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $timezone
 * @property string|null $notes
 * @property bool $is_pinned Pinned as live: the current gig, whatever the time
 * @property bool $is_listed Shown in the website's list of gigs
 * @property list<string>|null $tags e.g. genres
 * @property string|null $description
 * @property int|null $image_file_id
 * @property string|null $link_label e.g. "Tickets"
 * @property string|null $link_url
 * @property string|null $start_time_label Shown in place of the start time; blank uses the DJ settings default
 * @property string|null $end_time_label Shown in place of the end time, e.g. "Late"; blank uses the DJ settings default
 * @property GigRequestSettings|null $request_settings Only the settings this gig overrides
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Gig extends Model
{
    /** @use HasFactory<GigFactory> */
    use HasFactory, HasUlids;

    protected $table = 'dj_gigs';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'venue',
        'location',
        'starts_at',
        'ends_at',
        'timezone',
        'notes',
        'is_pinned',
        'request_settings',
        'is_listed',
        'tags',
        'description',
        'image_file_id',
        'link_label',
        'link_url',
        'start_time_label',
        'end_time_label',
    ];

    /**
     * Only the public ID is a ULID; the primary key stays an integer
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_pinned' => 'boolean',
            'request_settings' => GigRequestSettings::class,
            'is_listed' => 'boolean',
            'tags' => 'array',
        ];
    }

    /**
     * Gigs on at the given moment
     *
     * @param  Builder<Gig>  $query
     */
    public function scopeOnAt(Builder $query, CarbonInterface $at): void
    {
        $query->where('starts_at', '<=', $at)->where('ends_at', '>', $at);
    }

    /**
     * Other gigs whose times overlap this one's
     *
     * @param  Builder<Gig>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $startsAt, CarbonInterface $endsAt, ?int $exceptId = null): void
    {
        $query->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId));
    }

    /**
     * The latest gigs as select options, labelled with their date on their own clock
     *
     * @return list<array{value: int, label: string}>
     */
    public static function selectItems(int $limit = 200): array
    {
        return array_values(self::query()->latest('starts_at')->limit($limit)->get()
            ->map(fn (Gig $gig) => [
                'value' => $gig->id,
                'label' => $gig->name.' · '.$gig->starts_at->setTimezone($gig->timezone)->format('j M Y'),
            ])
            ->all());
    }

    /**
     * The gig's image, from the file manager
     *
     * @return BelongsTo<File, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    /**
     * What the website shows in place of the start time: the gig's own label, otherwise the DJ
     * settings default, otherwise nothing (show the time)
     */
    public function startTimeLabel(): ?string
    {
        return $this->start_time_label ?? app(DjSettings::class)->default_start_time_label;
    }

    /**
     * What the website shows in place of the end time, e.g. "Late", as startTimeLabel() does
     */
    public function endTimeLabel(): ?string
    {
        return $this->end_time_label ?? app(DjSettings::class)->default_end_time_label;
    }

    /**
     * The play history sessions linked to this gig, whose plays are what was played
     *
     * @return HasMany<HistorySession, $this>
     */
    public function historySessions(): HasMany
    {
        return $this->hasMany(HistorySession::class);
    }

    /**
     * @return HasMany<SongList, $this>
     */
    public function songLists(): HasMany
    {
        return $this->hasMany(SongList::class);
    }

    /**
     * The gig's requests list, made when first needed (see SongLists::requestsListFor())
     *
     * @return HasOne<SongList, $this>
     */
    public function requestsList(): HasOne
    {
        return $this->hasOne(SongList::class)->where('kind', SongListKind::Requests);
    }

    public function requestSettings(): EffectiveRequestSettings
    {
        return ($this->request_settings ?? new GigRequestSettings)->effective(app(DjSettings::class));
    }

    /**
     * Whether visitors can make requests at the given moment
     */
    public function requestsOpenAt(CarbonInterface $at): bool
    {
        $settings = $this->requestSettings();

        return match ($settings->requests_mode) {
            RequestsMode::Open => true,
            RequestsMode::Closed => false,
            RequestsMode::Scheduled => $at->greaterThanOrEqualTo($this->starts_at->subMinutes($settings->requests_open_minutes_before))
                && $at->lessThan($this->ends_at),
        };
    }

    public function isOnAt(CarbonInterface $at): bool
    {
        return $at->greaterThanOrEqualTo($this->starts_at) && $at->lessThan($this->ends_at);
    }

    /**
     * Where visitors request songs for this gig: the DJ's own request page if DJ settings give
     * one, otherwise the hosted page if it's on
     */
    public function requestUrl(): ?string
    {
        $settings = app(DjSettings::class);
        $url = $settings->request_page_url;

        if ($url === null || trim($url) === '') {
            // The hosted request page on the tenant's domain (#123), when it's on
            return $settings->hosted_page_enabled ? route('dj.request.gig', $this->public_id) : null;
        }

        return str_replace('{gig}', $this->public_id, $url);
    }
}

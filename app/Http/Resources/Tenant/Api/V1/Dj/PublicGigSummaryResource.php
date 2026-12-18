<?php

namespace App\Http\Resources\Tenant\Api\V1\Dj;

use App\Models\Dj\Gig;
use App\Services\FileManager\FileManagerStorage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a website shows about a gig in a list of gigs. Private fields (notes and the database ID)
 * are left out.
 */
class PublicGigSummaryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Gig $gig */
        $gig = $this->resource;

        return [
            'id' => $gig->public_id,
            'name' => $gig->name,
            'venue' => $gig->venue,
            'location' => $gig->location,
            'starts_at' => $gig->starts_at->toIso8601String(),
            'ends_at' => $gig->ends_at->toIso8601String(),
            'timezone' => $gig->timezone,
            'is_on_now' => $gig->isOnAt(CarbonImmutable::now()),
            ...self::websiteDetails($gig),
            // Where visitors request songs for this gig, when there's a request page
            'request_url' => $gig->requestUrl(),
        ];
    }

    /**
     * The gig's website details, also in the single gig's response
     *
     * @return array{start_time_label: string|null, end_time_label: string|null, tags: list<string>, description: string|null, image_url: string|null, link: array{label: string|null, url: string}|null}
     */
    public static function websiteDetails(Gig $gig): array
    {
        return [
            // Shown in place of the time, e.g. "Late": the gig's own, or the DJ settings default
            'start_time_label' => $gig->startTimeLabel(),
            'end_time_label' => $gig->endTimeLabel(),
            'tags' => $gig->tags ?? [],
            'description' => $gig->description,
            'image_url' => $gig->image === null ? null : app(FileManagerStorage::class)->url($gig->image),
            'link' => $gig->link_url === null ? null : ['label' => $gig->link_label, 'url' => $gig->link_url],
        ];
    }
}

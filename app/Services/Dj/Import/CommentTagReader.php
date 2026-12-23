<?php

namespace App\Services\Dj\Import;

use App\Enums\Dj\LibrarySource;
use App\Models\Dj\Library;
use App\Models\Dj\LibraryTag;
use App\Models\Dj\LibraryTrack;

/**
 * Gives XML libraries imported before their comments were read for My Tags the tags they'd have now.
 * The comments were kept, so nothing needs uploading again. Safe to run again.
 */
class CommentTagReader
{
    /**
     * @return int How many tracks have My Tags in their comments
     */
    public function read(Library $library): int
    {
        if ($library->source !== LibrarySource::RekordboxXml) {
            return 0;
        }

        $tagIds = [];
        $count = 0;

        $library->tracks()->where('comments', 'like', '%/*%')->eachById(function (LibraryTrack $track) use ($library, &$tagIds, &$count): void {
            $tags = RekordboxXml::myTags($track->comments);

            foreach ($tags as $id => $name) {
                $tagIds[$id] ??= LibraryTag::query()->firstOrCreate(
                    ['library_id' => $library->id, 'source_tag_id' => (string) $id],
                    ['name' => $name],
                )->id;
            }

            $track->tags()->sync(array_values(array_intersect_key($tagIds, $tags)));
            $count += $tags === [] ? 0 : 1;
        });

        return $count;
    }
}

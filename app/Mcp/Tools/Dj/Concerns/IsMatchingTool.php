<?php

namespace App\Mcp\Tools\Dj\Concerns;

use App\Enums\Api\ApiTokenAbility;
use App\Enums\Api\ContentScope;
use App\Enums\TenantModule;
use App\Mcp\Support\ToolRefused;
use App\Models\Dj\CanonicalArtist;
use App\Models\Dj\CanonicalTrack;
use App\Models\Dj\LibraryTrack;

/**
 * The DJ matching tools, for the canonical songs and artists every library's tracks are counted
 * as: their ability and module, the API they refresh, and how they find and show the records
 */
trait IsMatchingTool
{
    use ShowsSongTags;

    public function ability(): ApiTokenAbility
    {
        return ApiTokenAbility::McpDjMatching;
    }

    protected function module(): TenantModule
    {
        return TenantModule::Dj;
    }

    protected function contentScope(): ContentScope
    {
        return ContentScope::Dj;
    }

    protected function findSong(int $id): CanonicalTrack
    {
        return CanonicalTrack::query()->with('artist')->withCount('libraryTracks')->find($id)
            ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'song']));
    }

    protected function findArtist(int $id): CanonicalArtist
    {
        return CanonicalArtist::query()->withCount(['libraryArtists', 'tracks'])->find($id)
            ?? throw new ToolRefused(__('mcp.errors.not_found', ['type' => 'artist']));
    }

    /**
     * A song in a list. Expects `artist` loaded and `library_tracks_count` counted.
     *
     * @return array<string, mixed>
     */
    protected function songSummary(CanonicalTrack $song): array
    {
        return [
            'id' => $song->id,
            'title' => $song->title,
            'artist' => $song->artist === null ? null : ['id' => $song->artist->id, 'name' => $song->artist->name],
            'library_tracks_count' => (int) $song->getAttribute('library_tracks_count'),
            'is_verified' => $song->isVerified(),
            'url' => route('admin.dj.songs.show', $song),
        ];
    }

    /**
     * An artist in a list. Expects `library_artists_count` and `tracks_count` counted.
     *
     * @return array<string, mixed>
     */
    protected function artistSummary(CanonicalArtist $artist): array
    {
        return [
            'id' => $artist->id,
            'name' => $artist->name,
            'library_artists_count' => (int) $artist->getAttribute('library_artists_count'),
            'songs_count' => (int) $artist->getAttribute('tracks_count'),
            'is_verified' => $artist->isVerified(),
            'url' => route('admin.dj.canonical-artists.show', $artist),
        ];
    }

    /**
     * A song with its details and the library tracks counted as it, to tell whether two songs are
     * really the same and which tracks were matched wrongly
     *
     * @return array<string, mixed>
     */
    protected function songDetail(CanonicalTrack $song): array
    {
        $song->loadMissing('artist')->load(['libraryTracks' => fn ($tracks) => $tracks->with(['library', 'artist'])->orderBy('title')]);

        return [
            ...$this->songSummary($song->loadCount('libraryTracks')),
            ...$this->songSound($song),
            'duration' => $song->formattedDuration(),
            'library_tracks' => $song->libraryTracks->map(fn (LibraryTrack $track) => [
                'id' => $track->id,
                'title' => $track->title,
                'artist' => $track->artist?->name,
                'album' => $track->album,
                'library' => $track->library->name,
                'bpm' => $track->bpm === null ? null : (float) $track->bpm,
                'duration' => $track->formattedDuration(),
                // Null for a file
                'service' => $track->service?->label(),
                'play_count' => $track->play_count,
            ])->values()->all(),
        ];
    }
}

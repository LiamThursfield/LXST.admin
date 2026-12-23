<?php

namespace App\Enums\Api;

use App\Enums\Traits\HasLabels;

/**
 * What a tenant API token may do. Routes check one with the `auth.tenant-token:{ability}` middleware
 */
enum ApiTokenAbility: string
{
    use HasLabels;

    /** Syncing the DJ library, e.g. from the Rekordbox CLI tool */
    case DjSync = 'dj:sync';

    /** Pushing the DJ's now-playing tracks */
    case DjNowPlaying = 'dj:now-playing';

    /** MCP: reading site settings, layouts, templates, pages and menus */
    case McpCmsRead = 'mcp:cms:read';

    /** MCP: creating and editing draft pages */
    case McpCmsContent = 'mcp:cms:content';

    /** MCP: creating and editing templates and menus, which go live straight away */
    case McpCmsStructure = 'mcp:cms:structure';

    /** MCP: publishing and unpublishing pages, and editing pages that are live */
    case McpCmsPublish = 'mcp:cms:publish';

    /** MCP: reading, creating and editing CRM forms, which go live straight away */
    case McpCrmForms = 'mcp:crm:forms';

    /** MCP: reading DJ play history and gigs, and linking history sessions to gigs */
    case McpDjHistory = 'mcp:dj:history';

    /** MCP: reviewing song and artist matches: suggestions, assigning, dismissing, splitting, renaming, verifying and hiding */
    case McpDjMatching = 'mcp:dj:matching';

    /** MCP: merging songs and artists, re-matching and cleaning up unused ones, which can't be undone */
    case McpDjMerge = 'mcp:dj:merge';

    /** MCP: tagging songs from the DJ's list of tags, and taking off tags AI added */
    case McpDjTags = 'mcp:dj:tags';

    /** MCP: reading and editing setlists (private ones are created; public ones' songs change live) */
    case McpDjSetlists = 'mcp:dj:setlists';

    /** MCP: reading gigs' song requests and request stats, without changing them */
    case McpDjRequests = 'mcp:dj:requests';

    /**
     * The abilities for the MCP server (`/api/mcp`)
     *
     * @return list<self>
     */
    public static function mcp(): array
    {
        return array_values(array_filter(self::cases(), fn (self $ability) => $ability->isMcp()));
    }

    public function isMcp(): bool
    {
        return str_starts_with($this->value, 'mcp:');
    }
}

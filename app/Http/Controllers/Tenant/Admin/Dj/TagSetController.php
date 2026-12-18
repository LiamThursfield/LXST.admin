<?php

namespace App\Http\Controllers\Tenant\Admin\Dj;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Admin\Dj\TagSetRequest;
use App\Http\Resources\Tenant\Admin\Dj\TagSetResource;
use App\Models\Dj\TagSet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Named sets of gig tags, e.g. genres for a club night or a wedding, added to a gig in one go
 */
class TagSetController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', TagSet::class);

        return Inertia::render('admin/dj/tag-set/Index', [
            'columns' => [
                ['accessorKey' => 'name', 'header' => __('dj.tag_sets.columns.name')],
                ['accessorKey' => 'tags', 'header' => __('dj.tag_sets.columns.tags')],
                ['accessorKey' => 'actions', 'header' => ''],
            ],
            // A handful per tenant, so not paginated
            'tagSets' => TagSetResource::collection(TagSet::query()->ordered()->get()),
            'canCreate' => $request->user()?->can('create', TagSet::class) ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', TagSet::class);

        return Inertia::render('admin/dj/tag-set/Form');
    }

    public function store(TagSetRequest $request): RedirectResponse
    {
        (new TagSet)->saveWith($request->tagSetAttributes());

        return redirect()->route('admin.dj.tag-sets.index')
            ->with('success', __('dj.tag_sets.flash.created'));
    }

    public function edit(TagSet $tagSet): Response
    {
        Gate::authorize('update', $tagSet);

        return Inertia::render('admin/dj/tag-set/Form', [
            'tagSet' => new TagSetResource($tagSet),
        ]);
    }

    public function update(TagSetRequest $request, TagSet $tagSet): RedirectResponse
    {
        $tagSet->saveWith($request->tagSetAttributes());

        return redirect()->route('admin.dj.tag-sets.index')
            ->with('success', __('dj.tag_sets.flash.updated'));
    }

    /**
     * Deletes the set; gigs keep the tags it added
     */
    public function destroy(TagSet $tagSet): RedirectResponse
    {
        Gate::authorize('delete', $tagSet);

        $tagSet->delete();

        return redirect()->back()->with('success', __('dj.tag_sets.flash.deleted'));
    }
}

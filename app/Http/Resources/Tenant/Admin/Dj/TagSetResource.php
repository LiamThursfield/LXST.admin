<?php

namespace App\Http\Resources\Tenant\Admin\Dj;

use App\Http\Resources\Traits\HasActions;
use App\Models\Dj\TagSet;
use App\Support\UI\Action;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TagSetResource extends JsonResource
{
    use HasActions;

    /**
     * @return Action[]
     */
    protected function getActions(Request $request): array
    {
        /** @var TagSet $tagSet */
        $tagSet = $this->resource;
        $user = $request->user();
        $actions = [];

        if ($user?->can('update', $tagSet)) {
            $actions[] = Action::make(__('common.actions.edit'), route('admin.dj.tag-sets.edit', $tagSet))
                ->icon('i-lucide-pencil');
        }

        if ($user?->can('delete', $tagSet)) {
            $actions[] = Action::make(__('common.actions.delete'), route('admin.dj.tag-sets.destroy', $tagSet))
                ->icon('i-lucide-trash')
                ->method('DELETE')
                ->requireConfirmation(__('dj.tag_sets.confirm_delete', ['name' => $tagSet->name]));
        }

        return $actions;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TagSet $tagSet */
        $tagSet = $this->resource;

        return $this->appendActions($request, [
            'id' => $tagSet->id,
            'name' => $tagSet->name,
            'tags' => $tagSet->tags,
            'is_default' => $tagSet->is_default,
        ]);
    }
}

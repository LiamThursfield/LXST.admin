<?php

namespace App\Http\Resources\Tenant\Admin;

use App\Http\Resources\Traits\HasActions;
use App\Models\User;
use App\Support\UI\Action;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    use HasActions;

    /**
     * @return Action[]
     */
    protected function getActions(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $actions = [];

        if ($request->user()?->can('update', $user)) {
            $actions[] = Action::make(__('common.actions.edit'), route('admin.users.edit', $user))
                ->icon('i-lucide-pencil');
        } elseif ($request->user()?->can('view', $user)) {
            $actions[] = Action::make(__('common.actions.view'), route('admin.users.show', $user))
                ->icon('i-lucide-eye');
        }

        if ($request->user()?->can('delete', $user)) {
            $actions[] = Action::make(__('common.actions.delete'), route('admin.users.destroy', $user))
                ->icon('i-lucide-trash')
                ->method('DELETE')
                ->requireConfirmation(__('users.confirm_delete', ['email' => $user->email]));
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
        /** @var User $user */
        $user = $this->resource;

        return $this->appendActions($request, [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'roles' => $this->whenLoaded(
                'roles',
                fn () => $user->roles->pluck('name'),
            ),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Http\Controllers\Controller;
use App\Http\Queries\Tenant\Admin\User\UserIndexQuery;
use App\Http\Requests\Tenant\Admin\User\UserIndexRequest;
use App\Http\Requests\Tenant\Admin\User\UserStoreRequest;
use App\Http\Requests\Tenant\Admin\User\UserUpdateRequest;
use App\Http\Resources\Tenant\Admin\UserResource;
use App\Models\User;
use App\Services\Authorisation\Enums\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(UserIndexRequest $request, UserIndexQuery $query): Response
    {
        return Inertia::render('admin/user/Index', [
            'filter' => function () use ($request) {
                /** @var array<mixed>|null $validated */
                $validated = $request->validated('filter');
                if ($validated == null) {
                    return null;
                }

                return collect($validated)->filter()->toArray();
            },
            'columns' => [
                ['accessorKey' => 'first_name', 'header' => __('users.columns.first_name')],
                ['accessorKey' => 'last_name', 'header' => __('users.columns.last_name')],
                ['accessorKey' => 'email', 'header' => __('users.columns.email')],
                ['accessorKey' => 'roles', 'header' => __('users.columns.roles')],
                ['accessorKey' => 'actions', 'header' => ''],
            ],
            'users' => UserResource::collection($query->handle($request)),
            'roles' => Role::asSelectItems(),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('admin/user/Create', [
            'roles' => Role::toSelectItems($request->user()?->assignableRoles() ?? []),
        ]);
    }

    public function store(UserStoreRequest $request): RedirectResponse
    {
        $user = User::create([
            ...$request->only('first_name', 'last_name', 'email'),
            'password' => Str::password(),
        ]);

        if ($request->has('roles')) {
            $user->syncRoles($request->validated('roles', []));
        }

        Password::sendResetLink(['email' => $user->email]);

        return redirect()->route('admin.users.index')
            ->with('success', __('users.flash.created', ['email' => $user->email]));
    }

    public function show(User $user): Response
    {
        Gate::authorize('view', $user);

        return Inertia::render('admin/user/Show', [
            'user' => new UserResource($user->load('roles')),
            'roles' => Role::asSelectItems(),
        ]);
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render('admin/user/Edit', [
            'user' => new UserResource($user->load('roles')),
            'roles' => Role::toSelectItems($request->user()?->assignableRoles() ?? []),
        ]);
    }

    public function update(UserUpdateRequest $request, User $user): RedirectResponse
    {
        $user->update($request->only('first_name', 'last_name', 'email'));

        if ($request->has('roles')) {
            $user->syncRoles($request->validated('roles', []));
        }

        return redirect()->route('admin.users.index')->with('success', __('users.flash.updated'));
    }

    public function destroy(User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        if ($user->isOnlySuperAdmin()) {
            throw ValidationException::withMessages(['user' => __('users.validation.only_super_admin')]);
        }

        $user->delete();

        return redirect()->back()->with('success', __('users.flash.deleted'));
    }
}

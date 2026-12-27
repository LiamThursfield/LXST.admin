<?php

namespace App\Http\Controllers\Tenant\Admin\Settings;

use App\Http\Controllers\Global\Admin\Settings\AbstractProfileController;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ProfileController extends AbstractProfileController
{
    /**
     * The only Super Admin can't delete their account, or no one could manage the Admins
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        if ($request->user()?->isOnlySuperAdmin()) {
            throw ValidationException::withMessages(['password' => __('users.validation.only_super_admin')]);
        }

        return parent::destroy($request);
    }
}

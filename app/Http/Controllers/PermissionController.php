<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Support\RoleCatalog;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

class PermissionController extends Controller
{
    /** The guide: what each permission allows and who has it, apart from super admins. */
    public function index()
    {
        $permissions = Permission::with(['roles.users', 'users'])->get()->each(function (Permission $permission) {
            /** @var Collection<int, Role> $roles */
            $roles = $permission->roles->where('name', '!=', RoleCatalog::SUPER_ADMIN);
            $people = $roles->flatMap(fn (Role $role) => $role->users)->concat($permission->users);
            $permission->setAttribute('holder_roles', RoleCatalog::sort($roles));
            $permission->setAttribute('holder_count', $people->unique('id')->count());
        });
        [$offered, $old] = $permissions->partition(fn (Permission $p) => ! in_array($p->name, Permission::NOT_OFFERED, true));

        return view('permissions.index', [
            'groupedPermissions' => Permission::getGrouped($offered),
            'oldPermissions' => $old,
        ]);
    }

    /**
     * Permission names are keys in the code, so they are not edited here. The
     * old "create" and "edit" addresses lead back to the list.
     */
    public function readOnly()
    {
        return redirect()->route('permissions.index')->with('info', __('access.permissions_fixed'));
    }
}

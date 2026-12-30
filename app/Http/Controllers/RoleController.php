<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Services\UserAccess;
use App\Support\RoleCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct(private readonly UserAccess $access) {}

    public function index()
    {
        $roles = RoleCatalog::sort(Role::with(['permissions', 'users'])->get())
            ->each(fn (Role $role) => $role->setAttribute(
                'offered_count',
                $role->permissions->whereNotIn('name', Permission::notOffered())->count()
            ));

        return view('roles.index', compact('roles'));
    }

    /** A blank role, or a copy of another one's permissions (?from=id). */
    public function create(Request $request)
    {
        $source = Role::where('name', '!=', RoleCatalog::SUPER_ADMIN)->find($request->integer('from'));

        return $this->form(new Role, $source);
    }

    public function edit(Role $role)
    {
        return $this->form($role);
    }

    private function form(Role $role, ?Role $source = null)
    {
        [$offered, $notOffered] = Permission::all()->partition(fn (Permission $p) => ! in_array($p->name, Permission::notOffered(), true));
        $saved = $role->permissions->pluck('id')->all();

        return view('roles.form', [
            'role' => $role,
            'source' => $source,
            'groupedPermissions' => Permission::getGrouped($offered),
            'saved' => $saved,
            // After a refused save, what the admin had ticked.
            'chosen' => session()->hasOldInput() ? (array) old('permissions', []) : ($source ? $source->permissions->pluck('id')->all() : $saved),
            'kept' => $notOffered->whereIn('id', $saved),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:roles',
            'description' => 'nullable|string|max:1000',
            'permissions' => 'nullable|array',
        ]);

        DB::transaction(function () use ($request) {
            $role = Role::query()->create([
                'name' => $request->name,
                'description' => $request->description,
            ]);

            $this->access->setRolePermissions($role, $request->permissions ?? []);
        });

        return redirect()->route('roles.index')->with('success', __('messages.role_created_success'));
    }

    public function update(Request $request, Role $role)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,'.$role->id,
            'description' => 'nullable|string|max:1000',
            'permissions' => 'nullable|array',
        ]);

        // Role checks in the code are case-sensitive, so "GSR" is a rename too.
        if (RoleCatalog::isProtected($role->name) && $role->name !== $validated['name']) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.system_role_cannot_be_renamed'),
                ], 422);
            }

            return back()->withInput()->with('error', __('messages.system_role_cannot_be_renamed'));
        }

        DB::transaction(function () use ($request, $role, $validated) {
            $role->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
            ]);

            if ($request->boolean('with_permissions') && $role->name !== RoleCatalog::SUPER_ADMIN) {
                // Permissions the form does not show must not be lost by saving it.
                $kept = $role->permissions()->whereIn('name', Permission::notOffered())->pluck('id')->all();
                $this->access->setRolePermissions($role, [...$request->permissions ?? [], ...$kept]);
            }
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.role_updated_success'),
                'role' => $role,
            ]);
        }

        return redirect()->route('roles.index')->with('success', __('messages.role_updated_success'));
    }

    /** The old address of the permissions page. */
    public function assignPermissions(Role $role)
    {
        return redirect()->route('roles.edit', $role);
    }

    /** Still answers pages that were open before the role form replaced it. */
    public function updatePermissions(Request $request, Role $role)
    {
        // No list at all means every switch is off, which is a valid choice.
        $request->validate(['permissions' => 'nullable|array']);
        $this->access->setRolePermissions($role, $request->permissions ?? []);

        return redirect()->route('roles.index')
            ->with('success', __('messages.permissions_updated'));
    }

    public function destroy(Request $request, Role $role)
    {
        if ($problem = $this->access->roleDeletionProblem($role)) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $problem], 403);
            }

            return back()->with('error', $problem);
        }

        $role->delete();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.role_deleted'),
            ]);
        }

        return redirect()->route('roles.index')
            ->with('success', __('messages.role_deleted'));
    }
}

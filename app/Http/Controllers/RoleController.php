<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Services\UserAccess;
use App\Support\RoleCatalog;
use App\Traits\PaginatesDataTables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    use PaginatesDataTables;

    public function __construct(private readonly UserAccess $access) {}

    public function index(Request $request)
    {
        if ($request->wantsJson() || $request->ajax()) {
            $query = Role::with('permissions')->withCount(['users', 'permissions']);
            $roles = $this->paginateDataTable($query, $request, ['name', 'description', 'permissions.name']);

            $roles->getCollection()->transform(function ($role) {
                $categoryCounts = [
                    'agenda' => 0,
                    'store' => 0,
                    'calendar' => 0,
                    'forms' => 0,
                    'general' => 0,
                ];

                foreach ($role->permissions as $permission) {
                    $cat = $permission->category ?? 'general';
                    if (isset($categoryCounts[$cat])) {
                        $categoryCounts[$cat]++;
                    } else {
                        $categoryCounts['general']++;
                    }
                }

                $role->category_counts = $categoryCounts;
                $role->is_system_role = RoleCatalog::isProtected($role->name);

                return $role;
            });

            return response()->json($roles);
        }

        $roles = collect();
        $kpiStats = [
            'total_roles' => Role::count(),
            'system_roles' => Role::whereIn('name', RoleCatalog::PROTECTED)->count(),
            'total_permissions' => Permission::count(),
            'total_assignments' => DB::table('model_has_roles')->count(),
        ];

        return view('roles.index', compact('roles', 'kpiStats'));
    }

    public function details(Role $role)
    {
        $role->load(['permissions', 'users:id,name,email']);
        $role->is_system_role = RoleCatalog::isProtected($role->name);

        $permissions = Permission::whereIn('id', $role->permissions->pluck('id'))->get();
        $groupedPermissions = Permission::getGrouped($permissions);

        return response()->json([
            'role' => $role,
            'grouped_permissions' => $groupedPermissions,
            'users' => $role->users,
        ]);
    }

    public function create()
    {
        $permissions = Permission::all();

        return view('roles.create', compact('permissions'));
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
        $isSystemRole = RoleCatalog::isProtected($role->name);

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,'.$role->id,
            'description' => 'nullable|string|max:1000',
        ]);

        if ($isSystemRole && strtolower($role->name) !== strtolower($validated['name'])) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.system_role_cannot_be_renamed'),
                ], 422);
            }

            return back()->with('error', __('messages.system_role_cannot_be_renamed'));
        }

        $role->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.role_updated_success'),
                'role' => $role,
            ]);
        }

        return redirect()->route('roles.index')->with('success', __('messages.role_updated_success'));
    }

    public function assignPermissions(Role $role)
    {
        $permissions = Permission::all();

        return view('roles.assign-permissions', compact('role', 'permissions'));
    }

    // Update permissions for a role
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

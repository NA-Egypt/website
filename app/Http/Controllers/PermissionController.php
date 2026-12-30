<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Traits\PaginatesDataTables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class PermissionController extends Controller
{
    use PaginatesDataTables;

    public function index(Request $request)
    {
        if ($request->wantsJson() || $request->ajax()) {
            $query = Permission::query()->withCount('roles');
            $search = $request->input('search');

            if ($request->filled('category')) {
                $locale = app()->getLocale();
                $items = trans('permissions.items', [], $locale);
                $catNames = [];
                if (is_array($items)) {
                    foreach ($items as $permName => $permData) {
                        if (isset($permData['category']) && $permData['category'] === $request->category) {
                            $catNames[] = $permName;
                        }
                    }
                }
                $query->whereIn('name', $catNames);
            }

            if (! empty($search)) {
                $matchedNames = [];
                $locale = app()->getLocale();
                $items = trans('permissions.items', [], $locale);

                if (is_array($items)) {
                    foreach ($items as $permName => $permData) {
                        if (
                            (isset($permData['label']) && mb_stripos($permData['label'], $search) !== false) ||
                            (isset($permData['description']) && mb_stripos($permData['description'], $search) !== false)
                        ) {
                            $matchedNames[] = $permName;
                        }
                    }
                }

                $query->where(function ($q) use ($search, $matchedNames) {
                    $q->where('name', 'like', "%{$search}%");
                    if (! empty($matchedNames)) {
                        $q->orWhereIn('name', $matchedNames);
                    }
                });

                $reqWithoutSearch = $request->duplicate();
                $reqWithoutSearch->query->remove('search');
                $permissions = $this->paginateDataTable($query, $reqWithoutSearch);
            } else {
                $permissions = $this->paginateDataTable($query, $request, ['name']);
            }

            return response()->json($permissions);
        }

        $totalPermissions = Permission::count();
        $totalRoles = Role::count();
        $assignedPermissions = DB::table('role_has_permissions')->distinct()->count('permission_id');
        $locale = app()->getLocale();
        $categoriesCatalog = trans('permissions.categories', [], $locale);
        $totalCategories = is_array($categoriesCatalog) ? count($categoriesCatalog) : 0;

        $kpiStats = [
            'total_permissions' => $totalPermissions,
            'total_roles' => $totalRoles,
            'assigned_permissions' => $assignedPermissions,
            'total_categories' => $totalCategories,
        ];

        $categories = [];
        if (is_array($categoriesCatalog)) {
            foreach ($categoriesCatalog as $key => $cat) {
                $categories[] = [
                    'key' => $key,
                    'title' => is_array($cat) ? ($cat['title'] ?? $key) : $cat,
                ];
            }
        }

        $permissions = collect();

        return view('permissions.index', compact('permissions', 'kpiStats', 'categories'));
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

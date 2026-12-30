<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RoleResource;
use App\Services\UserAccess;
use App\Support\RoleCatalog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Spatie\Permission\Models\Role;

class RoleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('role:super admin'),
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return RoleResource::collection(Role::all());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'guard_name' => 'nullable|string|max:255',
        ]);

        $validated['guard_name'] = $validated['guard_name'] ?? 'web';

        $item = Role::create($validated);

        return (new RoleResource($item))->response()->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Role $role)
    {
        return new RoleResource($role);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Role $role)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'guard_name' => 'nullable|string|max:255',
        ]);

        if (RoleCatalog::isProtected($role->name) && ($validated['name'] ?? $role->name) !== $role->name) {
            return $this->refuse(__('messages.system_role_cannot_be_renamed'));
        }

        $role->update($validated);

        return new RoleResource($role);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Role $role, UserAccess $access)
    {
        if ($problem = $access->roleDeletionProblem($role)) {
            return $this->refuse($problem);
        }

        $role->delete();

        return response()->noContent();
    }

    private function refuse(string $problem)
    {
        return response()->json(['message' => $problem, 'code' => 'protected_role', 'errors' => null], 422);
    }
}

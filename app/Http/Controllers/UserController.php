<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\Permission;
use App\Models\ServiceBody;
use App\Models\User;
use App\Services\UserAccess;
use App\Support\RoleCatalog;
use App\Traits\PaginatesDataTables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    use PaginatesDataTables;

    public function __construct(private readonly UserAccess $access) {}

    public function index(Request $request)
    {
        if ($request->wantsJson() || $request->ajax()) {
            $query = User::with(['roles', 'serviceBody']);

            if ($request->filled('role_name')) {
                $query->whereHas('roles', function ($q) use ($request) {
                    $q->where('name', $request->input('role_name'));
                });
            }

            if ($request->filled('is_verified')) {
                if ($request->input('is_verified') === 'yes') {
                    $query->whereNotNull('email_verified_at');
                } elseif ($request->input('is_verified') === 'no') {
                    $query->whereNull('email_verified_at');
                }
            }

            $users = $this->paginateDataTable($query, $request, ['display_name', 'name', 'email', 'roles.name']);

            $locale = app()->getLocale();
            $users->getCollection()->transform(function ($u) use ($locale) {
                $u->formatted_name = $u->display_name ?: $u->name;
                $u->is_verified = (bool) $u->email_verified_at;
                $u->last_login_at_formatted = $u->last_login_at ? $u->last_login_at->format('Y-m-d H:i') : null;
                $u->last_login_human = $u->last_login_at ? $u->last_login_at->diffForHumans() : null;
                $u->roles_list = $u->roles ? $u->roles->pluck('name')->all() : [];
                $u->service_body_name = $u->serviceBody ? ($locale === 'ar' ? ($u->serviceBody->ar_name ?: $u->serviceBody->en_name) : ($u->serviceBody->en_name ?: $u->serviceBody->ar_name)) : null;
                $u->created_at_formatted = $u->created_at ? $u->created_at->format('Y-m-d H:i') : null;
                $u->is_super_admin = $u->hasRole('super admin');
                $u->is_deactivated = $u->isDeactivated();

                return $u;
            });

            return response()->json($users);
        }

        $kpiStats = [
            'total_users' => User::count(),
            'active_recently' => User::where('last_login_at', '>=', now()->subDays(30))->count(),
            'never_logged_in' => User::whereNull('last_login_at')->count(),
            'service_body_officers' => User::whereNotNull('service_body_id')->count(),
        ];

        $roles = Role::all(['id', 'name']);

        return view('users.index', [
            'users' => collect(),
            'kpiStats' => $kpiStats,
            'roles' => $roles,
        ]);
    }

    public function create()
    {
        return view('users.create', $this->formData(new User));
    }

    public function store(UserRequest $request)
    {
        $request->validated();

        DB::transaction(function () use ($request) {
            $user = User::create([
                'name' => explode('@', $request->email)[0],
                'display_name' => $request->display_name,
                'email' => $request->email,
                'type' => 'manual',
                'service_body_id' => $request->service_body_id,
            ]);

            $this->access->setAccess($user, $request->roles ?? [], $request->permissions ?? []);
        });

        return redirect()->route('users.index')->with('success', __('messages.user_created_success'));
    }

    public function edit(User $user)
    {
        return view('users.edit', $this->formData($user));
    }

    /**
     * What the shared add/edit form shows. After a refused save it shows what
     * the admin had chosen, not what is stored.
     *
     * @return array<string, mixed>
     */
    private function formData(User $user): array
    {
        $refused = session()->hasOldInput();
        $savedRoles = $user->roles->pluck('name')->all();
        $savedPermissions = $user->permissions->pluck('name')->all();
        $order = array_flip(RoleCatalog::PROTECTED);
        [$offered, $notOffered] = Permission::all()->partition(fn (Permission $p) => ! in_array($p->name, Permission::NOT_OFFERED, true));

        return [
            'user' => $user,
            'roles' => Role::with('permissions')->get()->sortBy(fn (Role $role) => $order[$role->name] ?? 99)->values(),
            'groupedPermissions' => Permission::getGrouped($offered),
            'serviceBodies' => ServiceBody::orderBy(app()->getLocale() === 'ar' ? 'ar_name' : 'en_name')->get(),
            'savedRoles' => $savedRoles,
            'savedPermissions' => $savedPermissions,
            'chosenRoles' => $refused ? (array) old('roles', []) : $savedRoles,
            'chosenPermissions' => $refused ? (array) old('permissions', []) : $savedPermissions,
            'keptPermissions' => $notOffered->whereIn('name', $savedPermissions),
            'group' => $user->exists ? $user->group()->first() : null,
        ];
    }

    public function update(UserRequest $request, User $user)
    {
        $request->validated();

        if ($problem = $this->access->roleChangeProblem($user, $request->roles ?? [], Auth::user())) {
            return back()->withInput()->with('error', $problem);
        }

        DB::transaction(function () use ($request, $user) {
            $user->update([
                'name' => explode('@', $request->email)[0],
                'display_name' => $request->display_name,
                'email' => $request->email,
                'service_body_id' => $request->service_body_id,
            ]);

            // Permissions the form does not show must not be lost by saving it.
            $kept = $user->permissions()->whereIn('name', Permission::NOT_OFFERED)->pluck('name')->all();
            $this->access->setAccess($user, $request->roles ?? [], array_unique([...$request->permissions ?? [], ...$kept]));
        });

        return redirect()->route('users.index')->with('success', __('messages.user_updated_success'));
    }

    public function destroy(User $user, Request $request)
    {
        if ($problem = $this->access->deletionProblem($user, Auth::user())) {
            return $this->refuse($request, $problem);
        }

        $this->access->delete($user);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => __('messages.user_deleted')]);
        }

        return redirect()->route('users.index')
            ->with('success', __('messages.user_deleted'));
    }

    /** Asked by the users list before it offers "Delete". */
    public function deleteCheck(User $user)
    {
        return response()->json([
            'problem' => $this->access->deletionProblem($user, Auth::user()),
            'can_deactivate' => ! $user->isDeactivated() && $this->access->deactivationProblem($user, Auth::user()) === null,
        ]);
    }

    public function deactivate(User $user, Request $request)
    {
        if ($problem = $this->access->deactivationProblem($user, Auth::user())) {
            return $this->refuse($request, $problem);
        }

        $this->access->deactivate($user);

        return $this->done($request, __('access.user_deactivated'));
    }

    public function reactivate(User $user, Request $request)
    {
        $this->access->reactivate($user);

        return $this->done($request, __('access.user_reactivated'));
    }

    private function refuse(Request $request, string $problem)
    {
        return $request->wantsJson() || $request->ajax()
            ? response()->json(['success' => false, 'message' => $problem], 422)
            : back()->with('error', $problem);
    }

    private function done(Request $request, string $message)
    {
        return $request->wantsJson() || $request->ajax()
            ? response()->json(['success' => true, 'message' => $message])
            : back()->with('success', $message);
    }

    public function bulkAction(Request $request)
    {
        $action = $request->input('action');
        $userIds = $request->input('user_ids', []);

        if (empty($userIds)) {
            return redirect()->route('users.index')->with('error', __('messages.no_users_selected'));
        }

        if ($action === 'delete') {
            $users = User::whereIn('id', $userIds)->get();

            // All or nothing: one protected account stops the whole batch.
            foreach ($users as $user) {
                if ($problem = $this->access->deletionProblem($user, Auth::user())) {
                    return redirect()->route('users.index')->with('error', $problem);
                }
            }

            DB::transaction(fn () => $users->each(fn (User $user) => $this->access->delete($user)));

            return redirect()->route('users.index')->with('success', __('messages.selected_users_deleted'));
        }

        return redirect()->route('users.index')->with('error', __('messages.invalid_action'));
    }

    public function impersonate(User $user)
    {
        $currentUser = Auth::user();

        // Security check: Only Super Admin can impersonate
        if (! $currentUser || ! $currentUser->hasRole('super admin')) {
            return redirect()->route('dashboard')->with('error', __('messages.unauthorized_impersonation'));
        }

        // Security check: Cannot impersonate another Super Admin
        if ($user->hasRole('super admin')) {
            return redirect()->back()->with('error', __('messages.cannot_impersonate_admin'));
        }

        if ($user->isDeactivated()) {
            return redirect()->back()->with('error', __('access.cannot_impersonate_deactivated'));
        }

        // Save original admin ID in session
        session(['impersonated_by' => $currentUser->id]);

        // Login as target user
        Auth::login($user);

        Log::info("Super Admin [ID: {$currentUser->id}] started impersonating User [ID: {$user->id}, Email: {$user->email}]");

        return redirect()->route('dashboard')->with('success', __('messages.impersonation_started', ['name' => $user->display_name ?? $user->name]));
    }

    public function stopImpersonating()
    {
        $adminId = session('impersonated_by');

        if (! $adminId) {
            return redirect()->route('dashboard');
        }

        $impersonatedUserId = Auth::id();

        // Restore original admin login
        Auth::loginUsingId($adminId);
        session()->forget('impersonated_by');

        Log::info("Super Admin [ID: {$adminId}] stopped impersonating User [ID: {$impersonatedUserId}]");

        return redirect()->route('users.index')->with('success', __('messages.impersonation_ended'));
    }
}

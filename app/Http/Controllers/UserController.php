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
            return response()->json(['counts' => $this->counts()] + $this->list($request)->toArray());
        }

        return view('users.index', [
            'kpiStats' => $this->counts(),
            'roles' => RoleCatalog::sort(Role::all())->map(fn (Role $role) => ['name' => $role->name, 'label' => RoleCatalog::label($role->name)]),
            'serviceBodies' => $this->serviceBodies()->map(fn (ServiceBody $body) => ['id' => $body->id, 'label' => $this->nameOf($body)]),
        ]);
    }

    /** The numbers on the cards. Each card filters the list the same way. */
    private function counts(): array
    {
        return [
            'all' => User::count(),
            'recent' => User::withAccountStatus('recent')->count(),
            'never' => User::withAccountStatus('never')->count(),
            'deactivated' => User::withAccountStatus('deactivated')->count(),
            'no_role' => User::doesntHave('roles')->count(),
        ];
    }

    private function list(Request $request)
    {
        $query = User::with(['roles', 'serviceBody'])
            ->when($request->filled('role_name'), fn ($q) => $q->whereHas('roles', fn ($role) => $role->where('name', $request->input('role_name'))))
            ->when($request->boolean('no_role'), fn ($q) => $q->doesntHave('roles'))
            ->when($request->filled('status'), fn ($q) => $q->withAccountStatus((string) $request->input('status')))
            ->when($request->filled('service_body_id'), fn ($q) => $q->inServiceBody($request->integer('service_body_id')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = (string) $request->input('search');
                // Roles are shown by their readable name, so they are found by it too.
                $roles = Role::pluck('name')->filter(fn (string $name) => mb_stripos($name.' '.RoleCatalog::label($name), $search) !== false);
                $q->where(fn ($any) => $any->whereAny(['display_name', 'name', 'email'], 'like', "%{$search}%")
                    ->orWhereHas('roles', fn ($role) => $role->whereIn('name', $roles)));
            });

        $users = $this->paginateDataTable($query, $request);
        $users->getCollection()->transform(function (User $u) {
            $u->setAttribute('formatted_name', $u->display_name ?: $u->name);
            $u->setAttribute('status', $u->accountStatus());
            $u->setAttribute('last_login_at_formatted', $u->last_login_at?->format('Y-m-d H:i'));
            $u->setAttribute('last_login_human', $u->last_login_at?->diffForHumans());
            $u->setAttribute('role_labels', $u->roles->pluck('name')->map(fn (string $name) => RoleCatalog::label($name))->all());
            $u->setAttribute('service_body_name', $this->nameOf($u->serviceBody));
            $u->setAttribute('created_at_formatted', $u->created_at?->format('Y-m-d'));
            $u->setAttribute('is_super_admin', $u->hasRole(RoleCatalog::SUPER_ADMIN));

            return $u;
        });

        return $users;
    }

    private function serviceBodies()
    {
        return ServiceBody::orderBy(app()->getLocale() === 'ar' ? 'ar_name' : 'en_name')->get();
    }

    private function nameOf(?ServiceBody $body): ?string
    {
        return app()->getLocale() === 'ar' ? ($body?->ar_name ?: $body?->en_name) : ($body?->en_name ?: $body?->ar_name);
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
        [$offered, $notOffered] = Permission::all()->partition(fn (Permission $p) => ! in_array($p->name, Permission::notOffered(), true));

        return [
            'user' => $user,
            'roles' => RoleCatalog::sort(Role::with('permissions')->get()),
            'groupedPermissions' => Permission::getGrouped($offered),
            'serviceBodies' => $this->serviceBodies(),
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
            $kept = $user->permissions()->whereIn('name', Permission::notOffered())->pluck('name')->all();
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

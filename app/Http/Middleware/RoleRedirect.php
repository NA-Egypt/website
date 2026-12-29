<?php

namespace App\Http\Middleware;

use App\Models\Group;
use App\Models\ServiceCommittee;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoleRedirect
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        if ($user && $request->route()->getName() === 'dashboard') {
            if ($user->roles->isEmpty()) {
                return $this->redirect($request, 'frontend.home');
            }

            if ($user->hasRole('super admin')) {
                return $next($request);
            }

            if ($user->hasRole('gsr')) {
                $group = Group::where('user_id', $user->id)->first();
                if ($group) {
                    return $this->redirect($request, 'group.show', ['group' => $group->id]);
                }
            }

            if ($user->hasRole('Committees')) {
                $serviceCommittee = ServiceCommittee::where('user_id', $user->id)->first();
                if ($serviceCommittee) {
                    return $this->redirect($request, 'serviceCommittee.show', ['serviceCommittee' => $serviceCommittee->id]);
                }
            }

            if ($user->can('manage store')) {
                return $this->redirect($request, 'store.index');
            }

            if ($user->can('view lit inventory')) {
                return $this->redirect($request, 'lit.index');
            }
        }

        return $next($request);
    }

    /** Carries a "saved" message or Undo sent to the dashboard on to the page people really land on. */
    private function redirect(Request $request, string $route, array $parameters = []): RedirectResponse
    {
        $request->session()->reflash();

        return redirect()->route($route, $parameters);
    }
}

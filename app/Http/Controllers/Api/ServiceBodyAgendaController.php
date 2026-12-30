<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceBodyAgendaResource;
use App\Models\ServiceBodyAgenda;
use App\Services\ServiceBodyAgendaAccess;
use App\Traits\PaginatesApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ServiceBodyAgendaController extends Controller
{
    use PaginatesApi;

    protected function isRsc($user)
    {
        return ServiceBodyAgendaAccess::isRsc($user);
    }

    protected function isAgendaVisibleToUser(ServiceBodyAgenda $agenda, $user)
    {
        return ServiceBodyAgendaAccess::canView($agenda, $user);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = Auth::guard('sanctum')->user() ?? auth()->user();
        $query = ServiceBodyAgenda::with('serviceBody');
        ServiceBodyAgendaAccess::scopeVisibleTo($query, $user);

        return ServiceBodyAgendaResource::collection($query->paginate($this->resolvePerPage($request)));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $user = Auth::guard('sanctum')->user() ?? auth()->user();
        $isRsc = $this->isRsc($user);

        if (! $isRsc) {
            $sbId = $user ? $user->service_body_id : 0;
            if (! $user || ! $user->hasPermissionTo('create sb agenda') || ! $sbId || $sbId !== (int) $request->service_body_id) {
                abort(403, 'Unauthorized');
            }
        }

        $validatedData = $request->validate([
            'service_body_id' => 'required|exists:service_bodies,id',
            'meeting_date' => 'required|date',
            'sections' => 'required|array|min:1',
            'sections.*.headline' => 'nullable|string|max:255',
            'sections.*.content' => 'required|string',
            'groups_joined' => 'nullable|array',
            'groups_joined.*' => 'nullable|string|max:255',
            'status' => ['required', Rule::in(ServiceBodyAgendaAccess::allowedStatuses($user))],
            'is_exceptional' => 'nullable|boolean',
        ]);

        $agenda = ServiceBodyAgenda::create([
            'service_body_id' => $validatedData['service_body_id'],
            'agenda_date' => now()->toDateString(),
            'meeting_date' => $validatedData['meeting_date'],
            'groups_joined' => isset($validatedData['groups_joined']) ? array_filter($validatedData['groups_joined']) : [],
            'body' => $validatedData['sections'],
            'status' => $validatedData['status'],
            'is_exceptional' => $request->boolean('is_exceptional'),
        ]);

        return (new ServiceBodyAgendaResource($agenda))->response()->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(ServiceBodyAgenda $serviceBodyAgenda)
    {
        $user = Auth::guard('sanctum')->user() ?? auth()->user();
        if (! $this->isAgendaVisibleToUser($serviceBodyAgenda, $user)) {
            abort(403, 'Unauthorized');
        }

        return new ServiceBodyAgendaResource($serviceBodyAgenda);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ServiceBodyAgenda $serviceBodyAgenda)
    {
        $user = Auth::guard('sanctum')->user() ?? auth()->user();
        $isRsc = $this->isRsc($user);

        if (! $isRsc) {
            $sbId = $user ? $user->service_body_id : 0;
            if (! $user || ! $user->hasPermissionTo('edit sb agenda') || ! $sbId || $sbId !== $serviceBodyAgenda->service_body_id || $sbId !== (int) $request->service_body_id) {
                abort(403, 'Unauthorized');
            }
            if ($serviceBodyAgenda->status !== 'draft') {
                abort(403, 'Only draft agendas can be edited.');
            }
        }

        $validatedData = $request->validate([
            'service_body_id' => 'required|exists:service_bodies,id',
            'meeting_date' => 'required|date',
            'sections' => 'required|array|min:1',
            'sections.*.headline' => 'nullable|string|max:255',
            'sections.*.content' => 'required|string',
            'groups_joined' => 'nullable|array',
            'groups_joined.*' => 'nullable|string|max:255',
            'status' => ['required', Rule::in(ServiceBodyAgendaAccess::allowedStatuses($user))],
            'is_exceptional' => 'nullable|boolean',
        ]);

        $serviceBodyAgenda->update([
            'service_body_id' => $validatedData['service_body_id'],
            'meeting_date' => $validatedData['meeting_date'],
            'groups_joined' => isset($validatedData['groups_joined']) ? array_filter($validatedData['groups_joined']) : [],
            'body' => $validatedData['sections'],
            'status' => $validatedData['status'],
            'is_exceptional' => $request->boolean('is_exceptional'),
        ]);

        return new ServiceBodyAgendaResource($serviceBodyAgenda);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ServiceBodyAgenda $serviceBodyAgenda)
    {
        $user = Auth::guard('sanctum')->user() ?? auth()->user();
        $isRsc = $this->isRsc($user);

        if (! $isRsc) {
            $sbId = $user ? $user->service_body_id : 0;
            if (! $user || ! $user->hasPermissionTo('delete sb agenda') || ! $sbId || $sbId !== $serviceBodyAgenda->service_body_id) {
                abort(403, 'Unauthorized');
            }
            if ($serviceBodyAgenda->status !== 'draft') {
                abort(403, 'Only draft agendas can be deleted.');
            }
        }

        $serviceBodyAgenda->delete();

        return response()->json(null, 204);
    }
}

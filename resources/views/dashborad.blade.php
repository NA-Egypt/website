<x-layout>
  @php
    $user = auth()->user();
    $ar = app()->getLocale() === 'ar';
    // Only offer what this person can open.
    $canMeetings = $user->can('viewAny', \App\Models\Meeting::class);
    $canStructure = \App\Services\AccessRules::allows($user, 'see all groups and meetings');
    $seesBodyGroups = $user->service_body_id && \App\Services\AccessRules::allows($user, 'see own service body groups');
    $canAgendas = $seesBodyGroups || \App\Services\ServiceBodyAgendaAccess::isRsc($user);
    $canForms = $user->can('manage own forms');
    $canReports = \App\Services\CommitteeReportAccess::canOpenList($user);
    $isServiceBody = $user->hasRole('ServiceBody') && $user->service_body_id;
    $ownCommittee = $canReports && ! $user->hasRole(['gsr', 'ServiceBody', 'rsc']) && \App\Services\CommitteeReportAccess::committeeFor($user);

    $actions = array_filter([
      $user->can('view whatsapp chats') ? ['whatsapp', __('messages.whatsapp_inbox'), route('whatsapp.inbox'), 'services'] : null,
      $ownCommittee ? ['file-earmark-plus', __('messages.dashboard_home.new_report'), route('committee-reports.create'), 'reports'] : null,
      $seesBodyGroups && $user->can('create sb agenda') ? ['journal-plus', __('messages.dashboard_home.new_agenda'), route('service-body-agendas.create'), 'reports'] : null,
      $canReports ? ['file-earmark-text', __('messages.Committee Reports'), route('committee-reports.index'), 'reports'] : null,
      $canAgendas ? ['journal-text', __('messages.Service Body Agendas'), route('service-body-agendas.index'), 'reports'] : null,
      $canMeetings ? ['calendar-event', __('messages.Meetings'), route('meeting.index'), 'meetings'] : null,
      $seesBodyGroups ? ['people', __('messages.Groups'), route('group.index'), 'meetings'] : null,
      $isServiceBody ? ['cart-check', __('messages.Treasurer Dashboard'), route('literature-requests.treasurer'), 'literature'] : null,
      $canForms ? ['input-cursor-text', __('messages.Manage Forms'), route('forms.index'), 'services'] : null,
      ['calendar-check', __('messages.Yearly Calendar'), route('calendar.index'), 'workspace'],
      ['tools', __('messages.IT Change Requests'), route('change-requests.index'), 'services'],
    ]);

    $totals = array_filter([
      [__('messages.Meetings'), $meetingsCount, $canMeetings ? route('meeting.index') : null, 'meetings'],
      [__('messages.Groups'), $groupsCount, route('group.index', ['view' => 'directory']), 'meetings'],
      [__('messages.Neighborhoods'), $neighborhoodsCount, $canStructure ? route('city.index', ['view' => 'breakdown']) : null, 'meetings'],
      $showUsersCard ? [__('messages.Total Users'), $usersCount, null, 'admin'] : null,
      [__('messages.Committee Reports'), $reportsCount, $canReports ? route('committee-reports.index') : null, 'reports'],
      [$ar ? 'النماذج المخصصة' : 'Custom Forms', $customFormsCount, $canForms ? route('forms.index') : null, 'services'],
      [__('messages.dashboard_home.events_this_year'), $eventsCount, route('frontend.events'), 'workspace'],
      $user->hasRole('super admin') ? [__('messages.dashboard_home.pdf_this_month'), $pdfDownloadsCount, null, 'meetings'] : null,
      $user->hasRole('super admin') ? [__('messages.Subscribers'), $subscribersCount, route('subscribers.index'), 'admin'] : null,
      $showNewAdditionsCard ? [__('messages.dashboard_home.new_groups_this_month'), $newGroupsCount, null, 'meetings'] : null,
      $showNewAdditionsCard ? [__('messages.dashboard_home.new_meetings_this_month'), $newMeetingsCount, null, 'meetings'] : null,
      [__('messages.dashboard_home.change_requests_this_month'), $changeRequestsCount, route('change-requests.index'), 'services'],
    ]);
  @endphp

    <h1 class="home-hello">{{ __('messages.dashboard_home.hello', ['name' => $user->name]) }}</h1>

    <x-my-tasks show-empty />

    <section class="glass-card home-block mb-4" aria-labelledby="home-actions">
      <h2 id="home-actions">{{ $ar ? 'إجراءات سريعة' : 'Quick Actions' }}</h2>
      <div class="home-actions">
        @foreach ($actions as [$icon, $label, $url, $area])
          <a href="{{ $url }}" data-area="{{ $area }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></a>
        @endforeach
      </div>
    </section>

    <section class="glass-card home-block mb-4" aria-labelledby="home-totals">
      <h2 id="home-totals">{{ __('messages.dashboard_home.totals') }}</h2>
      <div class="home-totals">
        @foreach ($totals as [$label, $number, $url, $area])
          <a @if ($url) href="{{ $url }}" @endif data-area="{{ $area }}"><strong>{{ number_format($number) }}</strong><span>{{ $label }}</span></a>
        @endforeach
      </div>
    </section>

    <style>
      .home-hello { margin: 4px 4px 16px; font-size: 1.4rem; font-weight: 700; color: var(--text-primary); }
      .home-block { padding: 16px; border-radius: 16px; }
      .home-block h2 { margin: 0 4px 12px; font-size: 1.05rem; font-weight: 700; color: var(--text-primary); }
      .home-actions, .home-totals { display: grid; gap: 8px; }
      .home-actions { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); }
      .home-totals { grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); }
      .home-actions a, .home-totals a { border: 1px solid var(--glass-border); border-radius: 12px; color: var(--text-primary); text-decoration: none; }
      .home-actions a { display: flex; align-items: center; gap: 10px; min-height: 52px; padding: 8px 12px; font-weight: 600; font-size: .92rem; }
      .home-actions i { font-size: 1.2rem; color: #1d4ed8; }
      .home-totals a { padding: 8px 12px; }
      .home-totals strong { display: block; font-size: 1.2rem; }
      .home-totals span { font-size: .82rem; color: var(--text-secondary); }
      .home-actions a:hover, .home-totals a[href]:hover, .home-actions a:focus-visible, .home-totals a[href]:focus-visible { border-color: #2563eb; background: rgba(37, 99, 235, .06); }
    </style>

    @if (auth()->user()->hasRole('ServiceBody'))
    {{-- ServiceBody Agendas --}}
    <div class="row mb-4" data-area="reports">
      <div class="col-12">
        <div class="neo-table-wrapper w-100">
          <div class="bg-transparent border-0 border-bottom py-3 px-4 d-flex justify-content-between align-items-center" style="border-bottom: 1px solid var(--glass-border) !important;">
            <h5 class="mb-0 fw-bold" style="color: var(--text-primary);">{{ __('messages.Agendas') ?? 'Agendas' }}</h5>
            <a href="{{ route('serviceBody.agendas', auth()->user()->service_body_id ?? 0) }}" class="btn btn-sm btn-outline-primary">{{ __('messages.View All') ?? 'View All' }}</a>
          </div>
          <div class="p-0">
            <div class="table-responsive w-100">
              <table class="table neo-table align-middle">
                <thead class="table-light">
                  <tr>
                    <th>{{ __('messages.Group') ?? 'Group' }}</th>
                    <th>{{ __('messages.Month/Year') ?? 'Month/Year' }}</th>
                    <th>{{ __('messages.Date Submitted') ?? 'Date Submitted' }}</th>
                    <th>{{ __('messages.Submitter') ?? 'Submitter' }}</th>
                    <th>{{ __('messages.Position') ?? 'Position' }}</th>
                    <th>{{ __('messages.Actions') ?? 'Actions' }}</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($agendas->take(5) as $agenda)
                    <tr>
                      <td>
                        <a href="{{ route('group.show', $agenda->group_id) }}" class="text-decoration-none fw-bold">
                            {{ $agenda->group->{app()->getLocale() . '_name'} }}
                        </a>
                      </td>
                      <td>
                        <span class="badge bg-primary rounded-pill px-3 py-2">
                            {{ \App\Services\DateNumberHelper::translatedFormat($agenda->agenda_date, 'F Y') }}
                        </span>
                      </td>
                      <td class="text-secondary">
                        {{ \App\Services\DateNumberHelper::translatedFormat($agenda->created_at, 'd M Y, h:i A') }}
                      </td>
                      <td>
                        @if($agenda->submitter_name)
                            {{ $agenda->submitter_name }}
                        @else
                            <span class="text-muted fst-italic">{{ __('messages.Not provided') ?? 'Not provided' }}</span>
                        @endif
                      </td>
                      <td>
                        <span class="badge bg-info text-dark rounded-pill">{{ $agenda->translated_service_position }}</span>
                      </td>
                      <td>
                        <a href="{{ route('agenda.show', $agenda->id) }}" class="btn btn-sm btn-outline-primary rounded-pill">
                            <i class="bi bi-eye"></i> {{ __('messages.View') ?? 'View' }}
                        </a>
                      </td>
                    </tr>
                  @empty
                    <tr>
                      <td colspan="6" class="text-center" style="color: var(--text-secondary);">
                        <i class="bi bi-inbox text-secondary" style="font-size: 2rem; opacity: 0.5;"></i><br>
                        {{ __('messages.No agendas found') ?? 'No agendas found' }}
                      </td>
                    </tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
    {{-- / ServiceBody Agendas --}}
    @endif
  


  <!--end page main-->
  
</x-layout>

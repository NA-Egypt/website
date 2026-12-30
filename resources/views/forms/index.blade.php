<x-layout>

    <x-backhead>{{ __('messages.Form Builder') ?? 'Form Builder' }}</x-backhead>

    <div class="container-fluid px-2 px-md-4">
        
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h4 class="mb-1 fw-bold" style="color: var(--text-primary);">{{ __('messages.Forms List') ?? 'Forms Dashboard' }}</h4>
            </div>
            <a href="{{ route('forms.create') }}" class="btn btn-primary rounded-pill px-4 d-flex align-items-center gap-2">
                <i class="bi bi-plus-circle"></i> {{ __('messages.Create Form') ?? 'Create Form' }}
            </a>
        </div>

        <!-- Filter Tabs -->
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a href="{{ route('forms.index', ['tab' => 'active']) }}" 
               class="btn rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 {{ ($filter ?? 'active') === 'active' ? 'btn-primary shadow-sm' : 'btn-outline-secondary' }}" style="font-size: 0.88rem;">
                <i class="bi bi-collection-play"></i>
                <span>{{ __('messages.Active Forms') }}</span>
                <span class="badge rounded-pill {{ ($filter ?? 'active') === 'active' ? 'bg-white text-primary' : 'bg-secondary' }}">{{ $activeCount ?? 0 }}</span>
            </a>
            <a href="{{ route('forms.index', ['tab' => 'archived']) }}" 
               class="btn rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 {{ ($filter ?? '') === 'archived' ? 'btn-primary shadow-sm' : 'btn-outline-secondary' }}" style="font-size: 0.88rem;">
                <i class="bi bi-archive"></i>
                <span>{{ __('messages.Archived Forms') }}</span>
                <span class="badge rounded-pill {{ ($filter ?? '') === 'archived' ? 'bg-white text-primary' : 'bg-secondary' }}">{{ $archivedCount ?? 0 }}</span>
            </a>
            <a href="{{ route('forms.index', ['tab' => 'all']) }}" 
               class="btn rounded-pill px-3 py-1.5 d-flex align-items-center gap-2 {{ ($filter ?? '') === 'all' ? 'btn-primary shadow-sm' : 'btn-outline-secondary' }}" style="font-size: 0.88rem;">
                <i class="bi bi-layers"></i>
                <span>{{ __('messages.All Forms') }}</span>
                <span class="badge rounded-pill {{ ($filter ?? '') === 'all' ? 'bg-white text-primary' : 'bg-secondary' }}">{{ $totalCount ?? 0 }}</span>
            </a>
        </div>

        <div class="glass-card forms-list p-2 p-md-3">
            <div class="table-responsive">
                <table class="table neo-table align-middle text-center na-cards" id="forms-table" style="width:100%;">
                    <thead>
                        <tr>
                            <th>{{ __('messages.Title') }}</th>
                            <th>{{ __('messages.Status') }}</th>
                            <th>{{ __('messages.Last Submission') }}</th>
                            <th>{{ __('messages.Views') }}</th>
                            <th>{{ __('messages.Submissions') }}</th>
                            <th>{{ __('messages.Conversion') }}</th>
                            <th>{{ __('messages.Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($forms as $form)
                            @php
                                $isArchived = $form->isArchived();
                                $publicUrl = route('forms.show.public', $form->slug);
                                $typeName = ['survey' => 'Survey', 'service_position_application' => 'Service Position Application', 'suggestions' => 'Suggestions'][$form->type] ?? 'Event Registration';
                                $statusName = ['published' => 'Published', 'draft' => 'Draft', 'archived' => 'Archived'][$form->status] ?? 'Unpublished';
                                $statusBadge = ['published' => 'bg-success', 'draft' => 'bg-warning text-dark'][$form->status] ?? 'bg-secondary';
                            @endphp
                            <tr>
                                <td class="na-cards-title fw-bold">
                                    <span class="d-block text-break">{{ $form->title }}</span>
                                    <span class="badge bg-primary-subtle text-primary border rounded-pill text-wrap">{{ __('messages.'.$typeName) }}</span>
                                </td>
                                <td data-label="{{ __('messages.Status') }}">
                                    <span class="d-inline-flex align-items-center gap-2">
                                        @if (! $isArchived)
                                            <form action="{{ route('forms.toggleStatus', $form->id) }}" method="POST" class="m-0">
                                                @csrf
                                                <span class="form-check form-switch m-0">
                                                    <input class="form-check-input" type="checkbox" role="switch" aria-label="{{ __('messages.form_builder.accepts') }}: {{ $form->title }}" onchange="this.form.submit()" @checked($form->status === 'published')>
                                                </span>
                                            </form>
                                        @endif
                                        <span class="badge {{ $statusBadge }} rounded-pill">{{ __('messages.'.$statusName) }}</span>
                                    </span>
                                </td>
                                <td data-label="{{ __('messages.Last Submission') }}"><span dir="ltr">{{ $form->last_submission_at ? \Carbon\Carbon::parse($form->last_submission_at)->format('Y-m-d H:i') : '-' }}</span></td>
                                <td data-label="{{ __('messages.Views') }}">{{ $form->views }}</td>
                                <td data-label="{{ __('messages.Submissions') }}">{{ $form->submissions_count }}</td>
                                <td data-label="{{ __('messages.Conversion') }}">{{ $form->conversion_rate }}%</td>
                                <td class="na-cards-actions">
                                    <div class="d-flex align-items-center justify-content-center gap-1">
                                        <a href="{{ route('forms.report', $form->id) }}" class="btn btn-sm btn-outline-primary rounded-pill px-2 text-nowrap"><i class="bi bi-graph-up" aria-hidden="true"></i> {{ __('messages.Report') }}</a>
                                        <a href="{{ route('forms.edit', $form->id) }}" class="btn btn-sm btn-outline-primary rounded-pill px-2 text-nowrap"><i class="bi bi-pencil" aria-hidden="true"></i> {{ __('messages.Edit') }}</a>
                                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2 text-nowrap" data-copy-link="{{ $publicUrl }}"><i class="bi bi-link-45deg" aria-hidden="true"></i> <span>{{ __('messages.form_builder.copy_link') }}</span></button>

                                        <div class="dropdown">
                                            <button class="btn btn-sm btn-outline-secondary rounded-circle" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="{{ __('messages.form_builder.more') }}: {{ $form->title }}">
                                                <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-3">
                                                <li><a href="{{ $publicUrl }}" target="_blank" class="dropdown-item"><i class="bi bi-eye text-primary" aria-hidden="true"></i> {{ __('messages.Preview') }}</a></li>
                                                <li>
                                                    <form action="{{ route('forms.duplicate', $form->id) }}" method="POST" class="m-0">
                                                        @csrf
                                                        <button type="submit" class="dropdown-item"><i class="bi bi-files text-secondary" aria-hidden="true"></i> {{ __('messages.Duplicate') }}</button>
                                                    </form>
                                                </li>
                                                @if ($isArchived)
                                                    <li>
                                                        <form action="{{ route('forms.unarchive', $form->id) }}" method="POST" class="m-0">
                                                            @csrf
                                                            <button type="submit" class="dropdown-item"><i class="bi bi-arrow-counterclockwise text-success" aria-hidden="true"></i> {{ __('messages.Restore Form') }}</button>
                                                        </form>
                                                    </li>
                                                @else
                                                    <li>
                                                        <form action="{{ route('forms.archive', $form->id) }}" method="POST" class="m-0" data-confirm="{{ __('messages.confirm_form_archive') }}" data-confirm-tone="info">
                                                            @csrf
                                                            <button type="submit" class="dropdown-item"><i class="bi bi-archive text-secondary" aria-hidden="true"></i> {{ __('messages.Archive Form') }}</button>
                                                        </form>
                                                    </li>
                                                @endif
                                                <li>
                                                    <form action="{{ route('forms.destroy', $form->id) }}" method="POST" class="m-0" data-confirm="{{ __('messages.confirm_form_delete') }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash" aria-hidden="true"></i> {{ __('messages.Delete') }}</button>
                                                    </form>
                                                </li>
                                                @if ($form->submissions_count > 0 || $form->views > 0)
                                                    <li><hr class="dropdown-divider my-3"></li>
                                                    <li>
                                                        <button type="button" class="dropdown-item text-danger" data-reset-url="{{ route('forms.reset', $form->id) }}" data-title="{{ $form->title }}" data-count="{{ $form->submissions_count }}">
                                                            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i> {{ __('messages.form_builder.reset_title') }}…
                                                        </button>
                                                    </li>
                                                @endif
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-secondary py-4">{{ __('messages.form_builder.empty_list') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <dialog class="fb-reset" id="resetDialog" aria-labelledby="resetDialogTitle">
        <form method="POST" id="resetForm">
            @csrf
            <h5 class="fw-bold text-danger" id="resetDialogTitle"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> {{ __('messages.form_builder.reset_title') }}</h5>
            <p class="mb-2">{{ __('messages.form_builder.reset_warning') }}</p>
            <p class="mb-3">{{ __('messages.Submissions') }}: <strong id="resetCount"></strong></p>
            <label for="resetTitle" class="form-label">{{ __('messages.form_builder.reset_type') }} <strong class="d-block text-break" id="resetExpected"></strong></label>
            <input type="text" name="confirm_title" id="resetTitle" class="form-control" autocomplete="off" required>
            <div class="d-flex gap-2 mt-3">
                <button type="button" class="btn btn-secondary flex-fill" id="resetCancel">{{ __('messages.Cancel') }}</button>
                <button type="submit" class="btn btn-danger flex-fill" id="resetSubmit" disabled>{{ __('messages.form_builder.reset_title') }}</button>
            </div>
        </form>
    </dialog>

    <script>
        document.querySelectorAll('[data-copy-link]').forEach((button) => {
            const label = button.querySelector('span');
            const text = label.textContent;
            button.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(button.dataset.copyLink);
                    label.textContent = @json(__('messages.link_copied'));
                    setTimeout(() => { label.textContent = text; }, 2000);
                } catch {
                    window.prompt(@json(__('messages.form_builder.copy_failed')), button.dataset.copyLink);
                }
            });
        });

        (() => {
            const dialog = document.getElementById('resetDialog');
            const typed = document.getElementById('resetTitle');
            const submit = document.getElementById('resetSubmit');
            const squish = (value) => value.replace(/\s+/g, ' ').trim();
            let expected = '';

            document.querySelectorAll('[data-reset-url]').forEach((button) => button.addEventListener('click', () => {
                expected = squish(button.dataset.title);
                document.getElementById('resetForm').action = button.dataset.resetUrl;
                document.getElementById('resetExpected').textContent = expected;
                document.getElementById('resetCount').textContent = button.dataset.count;
                typed.value = '';
                submit.disabled = true;
                dialog.showModal();
                typed.focus();
            }));
            typed.addEventListener('input', () => { submit.disabled = squish(typed.value) !== expected; });
            document.getElementById('resetCancel').addEventListener('click', () => dialog.close());
        })();
    </script>

</x-layout>

<x-layout>

    <x-backhead>{{ __('messages.edit_all_meetings') }} - {{ $group->{app()->getLocale() . '_name'} ?: $group->en_name }}</x-backhead>

    @php
        $recurrences = [
            'weekly' => __('messages.Weekly'),
            '1st' => __('messages.1st'),
            '2nd' => __('messages.2nd'),
            '3rd' => __('messages.3rd'),
            '4th' => __('messages.4th'),
            '5th' => __('messages.5th'),
            'last' => __('messages.last'),
        ];
        $businessTopicIds = $topics->where('en_name', 'Group Business Meeting')->pluck('id')->all();

        // After a validation error re-render exactly what was submitted, otherwise the stored meetings.
        $rows = old('meetings');
        if ($rows === null && ! $errors->any()) {
            $rows = $meetings->mapWithKeys(fn ($m) => [$m->id => [
                'id' => $m->id,
                'day_id' => $m->day_id,
                'start_time' => $m->start_time,
                'end_time' => $m->end_time,
                'recurrence' => $m->recurrence ?: ['weekly'],
                'topics' => $m->topics->pluck('id')->all() ?: array_filter([$m->topic_id]),
                'options' => $m->options->pluck('id')->all(),
                'type' => $m->type,
                'lang' => $m->lang,
                'status' => $m->status,
                'notes' => $m->notes,
            ]])->all();
        }
        $rows = $rows ?? [];
        $shared = compact('topics', 'days', 'options', 'recurrences', 'businessTopicIds');
    @endphp

    <div class="container-fluid mt-4 mb-5 mx-auto" style="max-width: 1000px;">
        @if ($errors->any())
            <div class="alert alert-danger rounded-4">{{ __('messages.bulk_meetings_fix_errors') }}</div>
        @endif

        <form data-warn-unsaved action="{{ route('group.meetings.update', $group) }}" method="POST" id="bulk-meetings-form">
            @csrf
            @method('PUT')

            <div id="meeting-rows">
                @foreach ($rows as $i => $row)
                    @include('meeting._bulk-row', ['i' => $i, 'row' => $row] + $shared)
                @endforeach
            </div>

            <p id="no-meetings" class="text-muted text-center my-4" style="{{ count($rows) ? 'display:none' : '' }}">
                {{ __('messages.No meetings found') }}
            </p>

            <div class="bulk-footer d-flex flex-wrap justify-content-between align-items-center gap-2 glass-card p-3 rounded-4 shadow-sm">
                <button type="button" id="add-meeting-row" class="btn btn-outline-primary rounded-pill px-4">
                    <i class="bi bi-plus-lg"></i> {{ __('messages.add_meeting') }}
                </button>
                <div class="d-flex gap-2">
                    <a href="{{ route('searches.meeting', $group->id) }}" class="btn btn-light rounded-pill px-4">{{ __('messages.Cancel') }}</a>
                    <button type="submit" class="btn btn-primary rounded-pill px-5">{{ __('messages.save_all') }}</button>
                </div>
            </div>
        </form>
    </div>

    <template id="meeting-row-template">
        @include('meeting._bulk-row', [
            'i' => '__INDEX__',
            'row' => ['type' => 'open', 'lang' => 'arabic', 'status' => 'available', 'recurrence' => ['weekly']],
        ] + $shared)
    </template>

    <style>
        .bulk-footer { position: sticky; bottom: 1rem; z-index: 10; background: var(--glass-bg, rgba(255,255,255,.9)); }
        .meeting-row.is-new { border-color: #10b981 !important; }
        .meeting-row.is-deleted { opacity: .5; border-color: #dc3545 !important; }
        .meeting-row.is-deleted .row-fields { pointer-events: none; text-decoration: line-through; }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('bulk-meetings-form');
            const rowsEl = document.getElementById('meeting-rows');
            const emptyEl = document.getElementById('no-meetings');
            const exclusiveMsg = @json(__('messages.group_business_meeting_exclusive'));
            let newCounter = 0;

            function syncBusinessType(row) {
                const typeSwitch = row.querySelector('.type-switch');
                const hasBusiness = !!row.querySelector('.topic-tag[data-is-business="true"]');
                if (hasBusiness) typeSwitch.checked = true;
                typeSwitch.disabled = hasBusiness;
                updateSwitchLabel(typeSwitch);
            }

            function updateSwitchLabel(input) {
                const label = input.parentElement.querySelector('.switch-label');
                if (label) label.textContent = input.checked ? label.dataset.on : label.dataset.off;
            }

            function syncRecurrence(row, trigger) {
                const weekly = row.querySelector('.recurrence-cb[data-weekly="true"]');
                const monthly = [...row.querySelectorAll('.recurrence-cb[data-weekly="false"]')];
                if (weekly.checked && (trigger === weekly || !trigger)) {
                    monthly.forEach(cb => { cb.checked = false; cb.disabled = true; });
                    weekly.disabled = false;
                } else if (monthly.some(cb => cb.checked)) {
                    weekly.checked = false;
                    weekly.disabled = true;
                    monthly.forEach(cb => cb.disabled = false);
                } else {
                    weekly.disabled = false;
                    monthly.forEach(cb => cb.disabled = false);
                }
            }

            function initRow(row) {
                syncRecurrence(row, null);
                syncBusinessType(row);
            }

            function refreshEmpty() {
                emptyEl.style.display = rowsEl.querySelector('.meeting-row') ? 'none' : '';
            }

            rowsEl.querySelectorAll('.meeting-row').forEach(initRow);

            form.addEventListener('change', function (e) {
                const row = e.target.closest('.meeting-row');
                if (!row) return;

                if (e.target.classList.contains('topic-selector')) {
                    const opt = e.target.options[e.target.selectedIndex];
                    e.target.value = '';
                    if (!opt.value) return;
                    const container = row.querySelector('.selected-topics');
                    const tags = container.querySelectorAll('.topic-tag');
                    const isBusiness = opt.dataset.isBusiness === 'true';
                    if (tags.length && (isBusiness || [...tags].some(t => t.dataset.isBusiness === 'true'))) {
                        alert(exclusiveMsg);
                        return;
                    }
                    if (tags.length >= 3 || container.querySelector(`input[value="${opt.value}"]`)) return;

                    const tag = document.createElement('div');
                    tag.className = 'badge rounded-pill p-2 d-flex align-items-center topic-tag';
                    tag.style.background = 'linear-gradient(135deg, #0ea5e9, #0284c7)';
                    tag.style.fontSize = '.8rem';
                    tag.dataset.isBusiness = isBusiness ? 'true' : 'false';
                    const span = document.createElement('span');
                    span.style.marginInlineEnd = '.5rem';
                    span.textContent = opt.dataset.name;
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = `meetings[${row.dataset.index}][topics][]`;
                    hidden.value = opt.value;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn-close btn-close-white remove-topic';
                    btn.style.fontSize = '.5rem';
                    tag.append(span, hidden, btn);
                    container.appendChild(tag);
                    syncBusinessType(row);
                    return;
                }

                if (e.target.classList.contains('recurrence-cb')) {
                    syncRecurrence(row, e.target);
                    return;
                }

                if (e.target.classList.contains('delete-checkbox')) {
                    row.classList.toggle('is-deleted', e.target.checked);
                    return;
                }

                if (e.target.closest('.form-switch')) {
                    updateSwitchLabel(e.target);
                }
            });

            form.addEventListener('click', function (e) {
                const row = e.target.closest('.meeting-row');
                if (!row) return;

                if (e.target.classList.contains('remove-topic')) {
                    e.target.closest('.topic-tag').remove();
                    syncBusinessType(row);
                } else if (e.target.closest('.remove-new-row')) {
                    row.remove();
                    refreshEmpty();
                }
            });

            document.getElementById('add-meeting-row').addEventListener('click', function () {
                const html = document.getElementById('meeting-row-template').innerHTML
                    .replaceAll('__INDEX__', 'new_' + Date.now() + '_' + (++newCounter));
                rowsEl.insertAdjacentHTML('beforeend', html);
                const row = rowsEl.lastElementChild;
                initRow(row);
                refreshEmpty();
                row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });

            // Disabled inputs are not submitted: re-enable the type switch so a locked "closed" is sent.
            form.addEventListener('submit', function () {
                form.querySelectorAll('.type-switch:disabled').forEach(cb => cb.disabled = false);
            });
        });
    </script>
</x-layout>

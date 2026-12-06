{{--
    One editable meeting card inside the group bulk edit form.
    Vars: $i (row index or "__INDEX__" for the JS template), $row (array of field values),
          $topics, $days, $options, $recurrences, $businessTopicIds
--}}
@php
    $locale = app()->getLocale();
    $name = fn ($field) => "meetings[$i][$field]";
    $err = fn ($field) => $errors->first("meetings.$i.$field");
    $isNew = empty($row['id']);
    $isDeleted = ! empty($row['_delete']);
    $selectedTopics = array_map('intval', (array) ($row['topics'] ?? []));
    $selectedOptions = array_map('intval', (array) ($row['options'] ?? []));
    $selectedRecurrence = (array) ($row['recurrence'] ?? ['weekly']);
    $hasBusiness = (bool) array_intersect($selectedTopics, $businessTopicIds);
    $type = $hasBusiness ? 'closed' : ($row['type'] ?? 'closed');
    $lang = $row['lang'] ?? 'arabic';
    $status = $row['status'] ?? 'available';
@endphp

<div class="meeting-row glass-card p-3 p-md-4 rounded-4 mb-4 {{ $isDeleted ? 'is-deleted' : '' }} {{ $isNew ? 'is-new' : '' }}"
     data-index="{{ $i }}" style="border: 1px solid var(--glass-border);">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold m-0 text-primary">
            @if($isNew)
                <span class="badge bg-success rounded-pill">{{ __('messages.new_meeting') }}</span>
            @else
                <span class="badge bg-secondary rounded-pill">#{{ $row['id'] }}</span>
            @endif
        </h6>
        @unless($isNew)
            <input type="hidden" name="{{ $name('id') }}" value="{{ $row['id'] }}">
        @endunless

        @if($isNew)
            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill remove-new-row">
                <i class="bi bi-x-lg"></i> {{ __('messages.remove_row') }}
            </button>
        @else
            <label class="btn btn-sm btn-outline-danger rounded-pill m-0 delete-toggle">
                <input type="checkbox" class="form-check-input mt-0 delete-checkbox" name="{{ $name('_delete') }}" value="1" {{ $isDeleted ? 'checked' : '' }}
                       style="margin-inline-end: .35rem;">
                <i class="bi bi-trash"></i> {{ __('messages.delete_meeting') }}
            </label>
        @endif
    </div>

    <div class="row-fields">
        {{-- Topics --}}
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <div style="flex: 1; min-width: 180px;">
                <label class="form-label fw-bold small mb-1">{{ __('messages.Meeting Topic') }}</label>
                <select class="form-select form-select-sm rounded-pill topic-selector">
                    <option value="">{{ __('messages.Select Topic') }}</option>
                    @foreach ($topics as $topic)
                        <option value="{{ $topic->id }}"
                                data-name="{{ $locale === 'ar' ? $topic->ar_name : $topic->en_name }}"
                                data-is-business="{{ in_array($topic->id, $businessTopicIds) ? 'true' : 'false' }}">
                            {{ $locale === 'ar' ? $topic->ar_name : $topic->en_name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="d-flex flex-wrap gap-2 selected-topics" style="flex: 2; min-width: 220px; min-height: 34px; align-items: center;">
                @foreach($selectedTopics as $topicId)
                    @php $topic = $topics->firstWhere('id', $topicId); @endphp
                    @if($topic)
                        <div class="badge rounded-pill p-2 d-flex align-items-center topic-tag"
                             data-is-business="{{ in_array($topic->id, $businessTopicIds) ? 'true' : 'false' }}"
                             style="background: linear-gradient(135deg, #0ea5e9, #0284c7); font-size: .8rem;">
                            <span style="margin-inline-end: .5rem;">{{ $locale === 'ar' ? $topic->ar_name : $topic->en_name }}</span>
                            <input type="hidden" name="{{ $name('topics') }}[]" value="{{ $topic->id }}">
                            <button type="button" class="btn-close btn-close-white remove-topic" style="font-size: .5rem;" aria-label="Remove"></button>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
        @if($err('topics'))<div class="text-danger small mb-2">{{ $err('topics') }}</div>@endif

        {{-- Day / time --}}
        <div class="row g-2 mb-3">
            <div class="col-md-4">
                <label class="form-label fw-bold small mb-1">{{ __('messages.Day') }}</label>
                <select name="{{ $name('day_id') }}" class="form-select form-select-sm rounded-pill">
                    @foreach($days as $day)
                        <option value="{{ $day->id }}" {{ (string) ($row['day_id'] ?? '') === (string) $day->id ? 'selected' : '' }}>
                            {{ $locale === 'ar' ? $day->ar_name : $day->en_name }}
                        </option>
                    @endforeach
                </select>
                @if($err('day_id'))<div class="text-danger small">{{ $err('day_id') }}</div>@endif
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small mb-1">{{ __('messages.From') }}</label>
                <input type="time" name="{{ $name('start_time') }}" value="{{ substr((string) ($row['start_time'] ?? ''), 0, 5) }}" class="form-control form-control-sm rounded-pill" required>
                @if($err('start_time'))<div class="text-danger small">{{ $err('start_time') }}</div>@endif
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small mb-1">{{ __('messages.To') }}</label>
                <input type="time" name="{{ $name('end_time') }}" value="{{ substr((string) ($row['end_time'] ?? ''), 0, 5) }}" class="form-control form-control-sm rounded-pill" required>
                @if($err('end_time'))<div class="text-danger small">{{ $err('end_time') }}</div>@endif
            </div>
        </div>

        {{-- Recurrence --}}
        <div class="mb-3">
            <label class="form-label fw-bold small mb-1">{{ __('messages.Recurrence') }}</label>
            <div class="d-flex flex-wrap gap-2 recurrence-group">
                @foreach($recurrences as $val => $label)
                    <label class="form-check form-check-inline glass-card px-2 py-1 rounded-3 m-0 d-flex align-items-center" style="border: 1px solid var(--glass-border); cursor: pointer;">
                        <input class="form-check-input mt-0 recurrence-cb" type="checkbox" name="{{ $name('recurrence') }}[]" value="{{ $val }}"
                               data-weekly="{{ $val === 'weekly' ? 'true' : 'false' }}"
                               {{ in_array($val, $selectedRecurrence) ? 'checked' : '' }} style="margin-inline-end: .4rem;">
                        <span class="small">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            @if($err('recurrence'))<div class="text-danger small">{{ $err('recurrence') }}</div>@endif
        </div>

        {{-- Type / language / status --}}
        <div class="d-flex flex-wrap gap-4 mb-3">
            <div class="form-check form-switch m-0">
                <input type="hidden" name="{{ $name('type') }}" value="open">
                <input class="form-check-input type-switch" type="checkbox" name="{{ $name('type') }}" value="closed" {{ $type === 'closed' ? 'checked' : '' }} {{ $hasBusiness ? 'disabled' : '' }}>
                <span class="small fw-bold">{{ __('messages.Type') }}:</span>
                <span class="small switch-label" data-on="{{ __('messages.closed') }}" data-off="{{ __('messages.open') }}">{{ $type === 'closed' ? __('messages.closed') : __('messages.open') }}</span>
            </div>
            <div class="form-check form-switch m-0">
                <input type="hidden" name="{{ $name('lang') }}" value="english">
                <input class="form-check-input" type="checkbox" name="{{ $name('lang') }}" value="arabic" {{ $lang === 'arabic' ? 'checked' : '' }}>
                <span class="small fw-bold">{{ __('messages.Language') }}:</span>
                <span class="small switch-label" data-on="{{ __('messages.arabic') }}" data-off="{{ __('messages.english') }}">{{ $lang === 'arabic' ? __('messages.arabic') : __('messages.english') }}</span>
            </div>
            <div class="form-check form-switch m-0">
                <input type="hidden" name="{{ $name('status') }}" value="suspended">
                <input class="form-check-input" type="checkbox" name="{{ $name('status') }}" value="available" {{ $status === 'available' ? 'checked' : '' }}>
                <span class="small fw-bold">{{ __('messages.Status') }}:</span>
                <span class="small switch-label" data-on="{{ __('messages.available') }}" data-off="{{ __('messages.suspended') }}">{{ $status === 'available' ? __('messages.available') : __('messages.suspended') }}</span>
            </div>
        </div>

        {{-- Options --}}
        <div class="mb-3">
            <label class="form-label fw-bold small mb-1">{{ __('messages.Options') }}</label>
            <div class="d-flex flex-wrap gap-2">
                @foreach($options as $option)
                    <label class="form-check form-check-inline glass-card px-2 py-1 rounded-3 m-0 d-flex align-items-center" style="border: 1px solid var(--glass-border); cursor: pointer;">
                        <input type="checkbox" class="form-check-input mt-0" name="{{ $name('options') }}[]" value="{{ $option->id }}"
                               {{ in_array($option->id, $selectedOptions) ? 'checked' : '' }} style="margin-inline-end: .4rem;">
                        <span class="small">{{ $locale === 'ar' ? $option->ar_name : $option->en_name }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- Notes --}}
        <div>
            <label class="form-label fw-bold small mb-1">{{ __('messages.Notes') }}</label>
            <textarea name="{{ $name('notes') }}" rows="2" class="form-control form-control-sm rounded-3">{{ $row['notes'] ?? '' }}</textarea>
            @if($err('notes'))<div class="text-danger small">{{ $err('notes') }}</div>@endif
        </div>
    </div>
</div>

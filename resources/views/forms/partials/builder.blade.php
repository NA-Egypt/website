{{--
    The form builder, shared by the create and edit pages, which wrap it in
    their own <form>. $form is null when creating; $cards are the questions.
    Works with resources/js/form-builder.js.
--}}
@php
    $form = $form ?? null;
    $isArchived = $isArchived ?? false;
    $answers = $answers ?? [];
    $settings = $form->settings ?? [];
    $typed = session()->hasOldInput('builder');
    $value = fn (string $key, $saved) => $typed ? old($key) : $saved;

    $formType = $value('type', $form->type ?? 'survey');
    $formStatus = $value('status', $form->status ?? 'draft');
    $emails = $settings['emails'] ?? '';
    $defaultIcon = ['service_position_application' => 'bi-person-badge', 'suggestions' => 'bi-lightbulb'][$form->type ?? ''] ?? 'bi-clipboard2-data';
    $formIcon = $value('settings.icon', $settings['icon'] ?? $defaultIcon);

    $formTypes = ['survey' => 'Survey', 'event_registration' => 'Event Registration', 'service_position_application' => 'Service Position Application', 'suggestions' => 'Suggestions'];
    $statuses = ['draft' => 'Draft', 'published' => 'Published', 'unpublished' => 'Unpublished'] + ($form ? ['archived' => 'Archived'] : []);
    $icons = [
        'bi-clipboard2-data' => '📋 Clipboard Data', 'bi-person-badge' => '🪪 Person Badge (Service)', 'bi-briefcase' => '💼 Briefcase',
        'bi-award' => '🎖️ Award / Service', 'bi-person-gear' => '⚙️ Service Servant', 'bi-chat-left-text' => '💬 Chat Left Text',
        'bi-card-checklist' => '☑️ Card Checklist', 'bi-emoji-smile' => '😊 Emoji Smile', 'bi-star' => '⭐ Star', 'bi-envelope' => '✉️ Envelope',
        'bi-hand-thumbs-up' => '👍 Hand Thumbs Up', 'bi-heart' => '❤️ Heart', 'bi-book' => '📖 Book', 'bi-person' => '👤 Person', 'bi-lightbulb' => '💡 Lightbulb / Ideas',
    ];
    $texts = array_merge(\Illuminate\Support\Arr::only(__('messages.form_builder'), [
        'untitled', 'remove_answered', 'remove_answered_details', 'preview_empty', 'preview_title', 'expand_all', 'collapse_all', 'back_to_edit', 'check_item',
    ]), [
        'preview' => __('messages.Preview'), 'yes' => __('messages.yes'), 'no' => __('messages.no'), 'other' => __('messages.Other'),
        'choose' => __('messages.Choose'), 'addRow' => __('messages.Add Row'), 'details' => __('messages.If yes, please provide details...'),
        'delete' => __('messages.Delete'), 'columns' => [__('messages.Position'), __('messages.Date Submitted')],
    ]);
@endphp
<div id="form-builder" class="form-builder" data-texts="{{ json_encode($texts, JSON_UNESCAPED_UNICODE) }}">
    <input type="hidden" name="builder" value="1">
    <div data-removed>
        @foreach ($typed ? array_filter((array) old('removed'), 'is_scalar') : [] as $id)
            <input type="hidden" name="removed[]" value="{{ $id }}">
        @endforeach
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" data-builder-errors tabindex="-1">
            <strong>{{ __('messages.form_builder.not_saved') }}</strong>
            <ul class="mb-0 mt-1">
                @foreach (array_unique($errors->all()) as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-6 fb-edit">
            <div class="glass-card p-3 p-md-4 mb-4">
                <h5 class="fw-bold mb-3"><i class="bi bi-sliders text-primary" aria-hidden="true"></i> {{ __('messages.Form Settings') }}</h5>
                <div class="mb-3">
                    <label for="title" class="form-label fw-semibold small">{{ __('messages.Form Title') }}</label>
                    <input type="text" name="title" id="title" class="form-control @error('title') is-invalid @enderror" maxlength="255" placeholder="{{ __('messages.e.g. Annual Member Survey') }}" required value="{{ $value('title', $form->title ?? '') }}">
                </div>
                <div class="mb-3">
                    <label for="settings_subtitle" class="form-label fw-semibold small">{{ __('messages.Form Subtitle') }}</label>
                    <input type="text" name="settings[subtitle]" id="settings_subtitle" class="form-control @error('settings.subtitle') is-invalid @enderror" maxlength="255" placeholder="{{ __('messages.e.g. Please take 5 minutes to fill out this form') }}" value="{{ $value('settings.subtitle', $settings['subtitle'] ?? '') }}">
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="type" class="form-label fw-semibold small">{{ __('messages.Form Type') }}</label>
                        <select name="type" id="type" class="form-select" required>
                            @foreach ($formTypes as $key => $text)
                                <option value="{{ $key }}" @selected($formType === $key)>{{ __('messages.'.$text) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="status" class="form-label fw-semibold small">{{ __('messages.Form Status') }}</label>
                        <select name="status" id="status" class="form-select" required>
                            @foreach ($statuses as $key => $text)
                                <option value="{{ $key }}" @selected($formStatus === $key)>{{ __('messages.'.$text) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="mt-3" id="icon-selector-group" @if ($formType === 'event_registration') hidden @endif>
                    <label for="settings_icon" class="form-label fw-semibold small">{{ __('messages.Form Header Icon') }}</label>
                    <select name="settings[icon]" id="settings_icon" class="form-select">
                        @foreach ($icons as $key => $text)
                            <option value="{{ $key }}" @selected($formIcon === $key)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mt-3">
                    <label for="settings_emails" class="form-label fw-semibold small">{{ __('messages.Notification Emails') }}</label>
                    <input type="text" inputmode="email" name="settings[emails]" id="settings_emails" class="form-control" dir="ltr" placeholder="admin1@example.com, admin2@example.com" value="{{ $value('settings.emails', is_array($emails) ? implode(', ', $emails) : $emails) }}">
                </div>
            </div>

            <div class="glass-card p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h5 class="fw-bold mb-0"><i class="bi bi-list-task text-primary" aria-hidden="true"></i> {{ __('messages.Configure Fields') }}</h5>
                    <button type="button" class="btn btn-sm btn-link" data-action="toggle-all">{{ __('messages.form_builder.expand_all') }}</button>
                </div>

                <div data-cards>
                    @foreach ($cards as $index => $card)
                        @include('forms.partials.builder-field')
                    @endforeach
                </div>
                <p class="text-center text-secondary py-4 mb-0" data-empty @if ($cards) hidden @endif>{{ __('messages.No fields added yet. Click "Add Field" to begin.') }}</p>

                @if ($isArchived)
                    <p class="fb-help mt-3"><i class="bi bi-lock-fill" aria-hidden="true"></i> {{ __('messages.form_archived_banner') }}</p>
                @else
                    <button type="button" class="btn btn-success rounded-pill w-100 mt-3" data-action="add"><i class="bi bi-plus-circle-fill" aria-hidden="true"></i> {{ __('messages.Add Field') }}</button>
                @endif
            </div>
        </div>

        <div class="col-lg-6 fb-preview">
            <div class="fb-preview-inner glass-card p-3 p-md-4">
                <h6 class="fw-bold text-secondary mb-3"><i class="bi bi-eye-fill text-success" aria-hidden="true"></i> {{ __('messages.Real-time Live Preview') }}</h6>
                <div class="fb-paper">
                    <div class="fb-paper-head">
                        <i class="bi" data-preview="icon" aria-hidden="true"></i>
                        <h4 data-preview="title"></h4>
                        <p class="text-secondary small mb-2" data-preview="subtitle"></p>
                        <span class="badge bg-primary-subtle text-primary border rounded-pill px-3" data-preview="type"></span>
                    </div>
                    <div class="p-3 p-md-4">
                        <div data-preview="fields"></div>
                        <span class="btn btn-primary rounded-pill w-100 mt-3 disabled">{{ __('messages.Submit Form') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="fb-savebar">
        <button type="button" class="btn btn-outline-primary rounded-pill px-3 d-lg-none" data-action="preview" aria-pressed="false">{{ __('messages.Preview') }}</button>
        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold flex-grow-1" data-save>
            <i class="bi bi-cloud-arrow-up-fill" aria-hidden="true"></i> {{ $form ? __('messages.Save Changes') : __('messages.Save and Create Form') }}
        </button>
    </div>

    <template id="builder-card">@include('forms.partials.builder-field', ['index' => null, 'card' => []])</template>
    <template id="builder-choice">@include('forms.partials.builder-choice', ['row' => [], 'type' => 'select', 'name' => null])</template>
</div>

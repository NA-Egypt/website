@php
if (!function_exists('form_autolink')) {
    function form_autolink(?string $text): string {
        if (!$text) return '';
        $escaped = e($text);
        $pattern = '/\b((https?:\/\/|www\.)[^\s<]+)/i';
        return preg_replace_callback($pattern, function($matches) {
            $url = $matches[0];
            $href = str_starts_with(strtolower($url), 'www.') ? 'https://' . $url : $url;
            return '<a href="' . $href . '" target="_blank" rel="noopener noreferrer" class="text-primary text-decoration-underline fw-semibold">' . $url . '</a>';
        }, $escaped);
    }
}
@endphp
<x-frontend.layout :title="$form->title">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@23.0.4/build/css/intlTelInput.css">

    <style>
        body {
            background-color: #f8fafc !important;
            background-image: radial-gradient(circle at 10% 20%, rgba(59, 130, 246, 0.03) 0%, transparent 40%), radial-gradient(circle at 90% 80%, rgba(16, 185, 129, 0.03) 0%, transparent 40%) !important;
            background-attachment: fixed !important;
        }

        .glass-form-card {
            background: rgba(255, 255, 255, 0.85) !important;
            backdrop-filter: blur(20px) !important;
            -webkit-backdrop-filter: blur(20px) !important;
            border: 1px solid rgba(255, 255, 255, 0.4) !important;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.05) !important;
            border-radius: 24px !important;
            overflow: hidden;
        }

        .form-control-custom, .form-select-custom {
            background: rgba(255, 255, 255, 0.9) !important;
            border: 1.5px solid #e2e8f0 !important;
            color: #1a202c !important;
            border-radius: 12px !important;
            font-size: 1rem !important;
            transition: all 0.2s ease-in-out !important;
        }

        /* The phone library sets its own padding, to leave room for the country code. */
        .form-control-custom:not(.phone-input), .form-select-custom {
            padding: 0.75rem 1rem !important;
        }
        #public-submission-form .phone-input { padding-block: 0.75rem; width: 100%; max-width: none; }

        .vue-select-container [data-assembled-select] [data-select-trigger] {
            background: rgba(255, 255, 255, 0.9) !important;
            border: 1.5px solid #e2e8f0 !important;
            color: #1a202c !important;
            border-radius: 12px !important;
            min-height: 48px !important;
            padding: 0.5rem 1rem !important;
            font-size: 1rem !important;
            transition: all 0.2s ease-in-out !important;
        }

        .vue-select-container [data-assembled-select] [data-select-trigger]:focus-within {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15) !important;
            background: #ffffff !important;
        }

        .vue-select-container [data-select-popover] {
            border-radius: 12px !important;
            border: 1px solid rgba(0, 0, 0, 0.08) !important;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1) !important;
            z-index: 1050 !important;
        }

        .form-control-custom:focus, .form-select-custom:focus {
            background: #ffffff !important;
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15) !important;
            outline: none !important;
        }

        .checkbox-custom-group {
            background: rgba(248, 250, 252, 0.8);
            border: 1.5px solid #edf2f7;
            border-radius: 12px;
            padding: 1.25rem;
        }

        .btn-submit-premium {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%) !important;
            border: none !important;
            color: #ffffff !important;
            font-weight: 600 !important;
            border-radius: 12px !important;
            padding: 0.9rem 2rem !important;
            transition: all 0.3s ease !important;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2) !important;
        }

        .btn-submit-premium:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.3) !important;
            filter: brightness(1.05);
        }

        .btn-submit-premium:active {
            transform: translateY(1px);
        }

        /* Input Group with Icons Enhancement */
        .input-group-custom {
            display: flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.95) !important;
            border: 1.5px solid #e2e8f0 !important;
            border-radius: 12px !important;
            padding: 0 0.85rem !important;
            transition: all 0.2s ease-in-out !important;
        }

        .input-group-custom:focus-within {
            background: #ffffff !important;
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15) !important;
        }

        .input-group-custom .input-icon {
            color: #94a3b8;
            margin-right: 0.75rem;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        [dir="rtl"] .input-group-custom .input-icon {
            margin-right: 0;
            margin-left: 0.75rem;
        }

        .input-group-custom .form-control-custom,
        .input-group-custom .form-select-custom {
            border: none !important;
            background: transparent !important;
            box-shadow: none !important;
            padding: 0.75rem 0.25rem !important;
            flex: 1;
            width: 100%;
        }

        /* Custom Checkbox Tile styling */
        .form-check-tile {
            display: flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.6) !important;
            border: 1.5px solid #e2e8f0 !important;
            border-radius: 12px !important;
            padding: 0.9rem 1.1rem !important;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .form-check-tile:hover {
            background: rgba(59, 130, 246, 0.03) !important;
            border-color: #cbd5e1 !important;
        }

        .form-check-tile:has(input:checked) {
            background: rgba(37, 99, 235, 0.05) !important;
            border-color: #2563eb !important;
        }

        .form-check-tile:has(input:checked) span {
            color: #2563eb !important;
            font-weight: 600;
        }

        .form-check-tile input[type="checkbox"] {
            cursor: pointer;
        }

        /* Direction-based fixes */
        [dir="rtl"] .form-select-custom {
            background-position: left 0.75rem center !important;
            padding-left: 2.5rem !important;
            padding-right: 1rem !important;
        }

        .iti {
            width: 100% !important;
            display: block !important;
            direction: ltr !important;
            text-align: left !important;
            unicode-bidi: embed !important;
        }
        .iti input, .phone-input {
            direction: ltr !important;
            text-align: left !important;
            unicode-bidi: embed !important;
        }
        .iti__selected-dial-code {
            direction: ltr !important;
            unicode-bidi: embed !important;
        }
        .iti__country-list {
            z-index: 1050 !important;
            background: rgba(255, 255, 255, 0.95) !important;
            backdrop-filter: blur(10px) !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1) !important;
            max-width: 85vw !important;
        }

        html, body {
            overflow-x: hidden !important;
            max-width: 100vw !important;
        }

        .form-public-container {
            width: 100% !important;
            max-width: 860px !important;
            margin: 0 auto !important;
            box-sizing: border-box !important;
            padding: 0 4px !important;
        }

        .form-field-group {
            width: 100% !important;
            box-sizing: border-box !important;
        }

        /* Mobile Viewport Responsiveness */
        @media (max-width: 575.98px) {
            .glass-form-card {
                border-radius: 16px !important;
                margin: 0 !important;
            }
            .form-header-box {
                padding: 1.75rem 1rem !important;
            }
            .icon-wrapper-header {
                width: 56px !important;
                height: 56px !important;
            }
            .icon-wrapper-header i {
                font-size: 1.75rem !important;
            }
            .form-main-title {
                font-size: 1.35rem !important;
            }
            .card-body-custom {
                padding: 1.25rem 0.85rem !important;
            }
            .form-check-tile {
                padding: 0.75rem 0.85rem !important;
            }
            .btn-submit-premium {
                padding: 0.85rem 1.25rem !important;
                font-size: 1rem !important;
            }
            .table-field-wrapper {
                padding: 0.65rem !important;
            }
        }

        /* Questions, errors and progress */
        #public-submission-form .form-control:not(.phone-input), #public-submission-form .form-select { text-align: start !important; }
        #public-submission-form .form-select {
            background: transparent url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Cpath fill='none' stroke='%23475569' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3E%3C/svg%3E") no-repeat right 0.25rem center / 14px !important;
            padding-inline-end: 2rem !important;
        }
        [dir="rtl"] #public-submission-form .form-select { background-position: left 0.25rem center !important; }
        /* Beside the country code, which is on the right in Arabic. */
        [dir="rtl"] #public-submission-form .phone-input { text-align: right !important; }
        [dir="rtl"] .vue-select-container [data-select-trailing-icon] { right: auto; left: 0.5rem; }
        #public-submission-form .answer-table th { background: #f1f5f9 !important; color: #0f172a !important; text-align: start; }
        .question { scroll-margin-top: 90px; }
        .question-label { color: #0f172a; font-weight: 700; font-size: 1rem; margin-bottom: 0.25rem; display: block; }
        .question-help { color: #475569; font-size: 0.9rem; line-height: 1.5; margin-bottom: 0.5rem; }
        .question-error { color: #b91c1c; font-size: 0.9rem; font-weight: 600; margin-top: 0.4rem; }
        .question-error:empty { display: none; }
        .question.has-error .input-group-custom,
        .question.has-error > .question-control > .form-control-custom,
        .question.has-error .phone-input,
        .question.has-error [data-select-trigger],
        .question.has-error .form-check-tile,
        .question.has-error .table-field-wrapper,
        .question.has-error .other-input:not(.d-none) .form-control-custom {
            border-color: #dc2626 !important;
        }
        .error-summary { background: #fef2f2; color: #991b1b; border: 1.5px solid #fecaca; border-radius: 14px; padding: 1rem 1.25rem; margin-bottom: 1rem; scroll-margin-top: 90px; }
        .error-summary a { color: inherit; font-weight: 600; display: inline-block; padding: 0.35rem 0; }
        .draft-notice { background: #eff6ff; color: #1e3a8a; border-radius: 12px; padding: 0.6rem 1rem; }
        .section-step { color: #475569; font-size: 0.85rem; font-weight: 600; }
        .section-bar { height: 4px; border-radius: 4px; background: #e2e8f0; overflow: hidden; margin: 0.35rem 0 0.75rem; }
        .section-bar > span { display: block; height: 100%; background: #2563eb; }
        .form-check-tile { min-height: 48px; }
        .form-check-tile:has(input:focus-visible) { outline: 3px solid rgba(37, 99, 235, 0.45); outline-offset: 2px; }
        .form-check-input.choice { width: 1.25rem; height: 1.25rem; flex-shrink: 0; margin: 0; }
        .remove-table-row-btn { width: 44px; height: 44px; }

        /* Tables on phones: each row is a card, so nothing is off screen */
        @media (max-width: 767.98px) {
            .answer-table, .answer-table tbody, .answer-table tr, .answer-table td { display: block; width: 100%; }
            .answer-table thead { display: none; }
            .answer-table, .answer-table td { border: 0; }
            .answer-table tr { border: 1px solid #cbd5e1; border-radius: 12px; padding: 0.75rem; margin-bottom: 0.75rem; }
            .answer-table td { padding: 0 0 0.6rem !important; }
            .answer-table td[data-label]::before { content: attr(data-label); display: block; font-weight: 600; font-size: 0.9rem; color: #334155; margin-bottom: 0.2rem; }
            .answer-table td:last-child { padding-bottom: 0 !important; text-align: end; }
            .answer-table .form-control { min-height: 44px; font-size: 1rem; }
        }

        @media (prefers-reduced-motion: reduce) {
            .btn-submit-premium, .btn-submit-premium:hover { transition: none !important; transform: none !important; }
        }
    </style>

    @php
        [$typeLabel, $typeIcon, $typeColor, $typeTint] = match ($form->type) {
            'survey' => [__('messages.Survey'), 'bi-clipboard2-data', '#1d4ed8', 'rgba(37, 99, 235, 0.1)'],
            'service_position_application' => [__('messages.Service Position Application'), 'bi-person-badge', '#4338ca', 'rgba(99, 102, 241, 0.12)'],
            'suggestions' => [__('messages.Suggestions'), 'bi-lightbulb', '#92400e', 'rgba(245, 158, 11, 0.12)'],
            default => [__('messages.Event Registration'), 'bi-calendar-check', '#047857', 'rgba(16, 185, 129, 0.1)'],
        };
        $isQuestion = fn ($field) => ! in_array($field->type, ['section_header', 'static_text'], true);
        $sectionTotal = $form->fields->where('type', 'section_header')->count();
        $sectionNumber = 0;
        $sectionOpen = false;
        $errorOf = fn ($field) => $errors->first('field_'.$field->id) ?: $errors->first('field_'.$field->id.'_answer') ?: $errors->first('field_'.$field->id.'_other');
    @endphp

    <div class="form-public-container py-2 py-sm-3 py-md-4">
        <div class="card glass-form-card border-0 w-100">
            <div class="form-header-box text-center py-4 py-md-5 px-3 px-md-4 border-bottom">
                <div class="icon-wrapper-header mx-auto mb-2 mb-md-3 d-flex align-items-center justify-content-center rounded-circle" style="width: 68px; height: 68px; background-color: {{ $typeTint }}; color: {{ $typeColor }};" aria-hidden="true">
                    <i class="bi {{ $form->settings['icon'] ?? $typeIcon }}" style="font-size: 2.1rem;"></i>
                </div>
                <h1 class="form-main-title fw-bold mb-2 mb-md-3" style="color: #0f172a; font-size: clamp(1.25rem, 3.5vw, 1.85rem);">{{ $form->title }}</h1>
                @if (!empty($form->settings['subtitle']))
                    <p class="text-secondary mb-3">{{ $form->settings['subtitle'] }}</p>
                @endif
                <span class="badge rounded-pill px-3 py-2 fw-bold" style="font-size: 0.8rem; background-color: {{ $typeTint }}; color: {{ $typeColor }};">{{ $typeLabel }}</span>
            </div>

            <div class="card-body card-body-custom p-3 p-sm-4 p-md-5">
                <form action="{{ route('forms.submit.public', $form->slug) }}" method="POST" id="public-submission-form"
                      data-draft-key="form-draft:{{ $form->slug }}"
                      data-token-url="{{ route('forms.token.public', $form->slug) }}"
                      data-rendered-at="{{ now()->timestamp }}"
                      data-session-minutes="{{ config('session.lifetime') }}"
                      data-text="{{ json_encode(__('messages.public_form')) }}"
                      @if ($errors->any()) data-has-errors @endif>
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ \Illuminate\Support\Str::uuid() }}">

                    <div class="error-summary {{ $errors->any() ? '' : 'd-none' }}" id="error-summary" tabindex="-1" role="alert">
                        <strong>{{ __('messages.public_form.summary') }}</strong>
                        <ul class="mb-0 mt-1">
                            @foreach ($form->fields->filter($isQuestion) as $field)
                                @if ($errorOf($field))
                                    <li><a href="#question_{{ $field->id }}">{{ $field->label }}</a></li>
                                @endif
                            @endforeach
                        </ul>
                    </div>

                    <div class="draft-notice d-none align-items-center justify-content-between flex-wrap gap-2 mb-3" id="draft-notice" role="status">
                        <span>{{ __('messages.public_form.draft_restored') }}</span>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" id="draft-clear" style="min-height: 44px;">{{ __('messages.public_form.draft_clear') }}</button>
                    </div>

                    @if ($form->fields->contains(fn ($field) => $isQuestion($field) && $field->required))
                        <p class="question-help">{{ __('messages.public_form.required_note') }}</p>
                    @endif

                    <div class="d-flex flex-column gap-3 gap-md-4 w-100">
                        @foreach ($form->fields as $field)
                            @if ($field->type === 'section_header')
                                @if ($sectionOpen)
                                    </div></section>
                                @endif
                                @php
                                    $sectionOpen = true;
                                    $sectionNumber++;
                                @endphp
                                <section class="rounded-4 shadow-sm p-3 p-md-4" style="background: rgba(255, 255, 255, 0.6); border: 1px solid rgba(0, 0, 0, 0.05);" aria-labelledby="section_{{ $field->id }}">
                                    @if ($sectionTotal > 1)
                                        <div class="section-step">{{ __('messages.public_form.section', ['number' => $sectionNumber, 'total' => $sectionTotal]) }}</div>
                                        <div class="section-bar" aria-hidden="true"><span style="width: {{ round($sectionNumber / $sectionTotal * 100) }}%"></span></div>
                                    @endif
                                    <h2 class="h5 fw-bold mb-1 text-primary" id="section_{{ $field->id }}">{{ $field->label }}</h2>
                                    @if (!empty($field->options['description']))
                                        <p class="question-help">{!! form_autolink($field->options['description']) !!}</p>
                                    @endif
                                    <div class="d-flex flex-column gap-3 gap-md-4 w-100 mt-3">
                            @elseif ($field->type === 'static_text')
                                @php
                                    // Every text is saved as "left" unless changed, which is the wrong side in Arabic.
                                    $align = ['center' => 'center', 'right' => 'right'][$field->options['align'] ?? 'left'] ?? 'start';
                                @endphp
                                <div style="font-weight: {{ !empty($field->options['bold']) ? 'bold' : 'normal' }}; font-style: {{ !empty($field->options['italic']) ? 'italic' : 'normal' }}; text-align: {{ $align }}; color: #334155; line-height: 1.6;">
                                    {!! nl2br(form_autolink($field->label)) !!}
                                </div>
                            @else
                                @include('forms.partials.question', ['error' => $errorOf($field)])
                            @endif
                        @endforeach
                        @if ($sectionOpen)
                            </div></section>
                        @endif
                    </div>

                    <div class="d-grid mt-4 mt-md-5">
                        <button type="submit" id="submit-btn" class="btn btn-submit-premium btn-lg shadow d-flex align-items-center justify-content-center gap-2">
                            <span id="btn-text">{{ __('messages.Submit Form') }}</span>
                            <span id="btn-spinner" class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if ($form->fields->contains('type', 'phone'))
        <script defer id="phone-library" src="https://cdn.jsdelivr.net/npm/intl-tel-input@23.0.4/build/js/intlTelInput.min.js"></script>
    @endif
</x-frontend.layout>

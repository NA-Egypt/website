{{-- Plain-language guide to open and closed meetings. The newcomer note always shows; the detail opens on request. --}}
<section class="meeting-type-explainer" aria-label="{{ __('messages.meeting_type_explainer_title') }}">
    <style>
        .mte-grid { display: grid; grid-template-columns: 1fr; gap: 12px; }
        .mte-card { display: flex; align-items: flex-start; gap: 12px; background: #fff; border: 1px solid #e2e8f0; border-inline-start: 6px solid var(--mte-color); border-radius: 14px; padding: 14px 16px; }
        .mte-card svg { width: 28px; height: 28px; flex-shrink: 0; color: var(--mte-color); margin-top: 2px; }
        .mte-card h2 { font-size: 1.1rem; font-weight: 800; color: var(--mte-color); margin: 0 0 4px; }
        .mte-card p { font-size: 1rem; line-height: 1.65; color: #1e293b; margin: 0; }
        .mte-closed { --mte-color: #1d4ed8; }
        .mte-open { --mte-color: #be123c; }
        .meeting-type-explainer { margin: 2px 0 10px; padding: 8px 14px 0; border-radius: 12px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .mte-newcomer { margin: 0; font-weight: 700; line-height: 1.5; font-size: .92rem; }
        .meeting-type-explainer summary { display: inline-flex; align-items: center; min-height: 44px; font-weight: 700; text-decoration: underline; cursor: pointer; }
        .meeting-type-explainer details[open] { padding-bottom: 14px; }
        @media (min-width: 768px) { .mte-grid { grid-template-columns: 1fr 1fr; } }
    </style>

    <p class="mte-newcomer">{{ __('messages.meeting_type_newcomer_note') }}</p>
    <details>
        <summary>{{ __('messages.schedule_type_question') }}</summary>
        <div class="mte-grid">
            <div class="mte-card mte-closed">
                <x-fas-door-closed aria-hidden="true" />
                <div>
                    <h2>{{ __('messages.closed') }}</h2>
                    <p>{{ __('messages.closed_meeting_explanation') }}</p>
                </div>
            </div>
            <div class="mte-card mte-open">
                <x-fas-door-open aria-hidden="true" />
                <div>
                    <h2>{{ __('messages.open') }}</h2>
                    <p>{{ __('messages.open_meeting_explanation') }}</p>
                </div>
            </div>
        </div>
    </details>
</section>

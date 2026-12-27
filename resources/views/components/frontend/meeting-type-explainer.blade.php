{{-- Plain-language guide to open and closed meetings, shown above the schedule. --}}
<section class="meeting-type-explainer container-fluid px-2 px-sm-3" aria-labelledby="meeting-type-explainer-title">
    <style>
        .meeting-type-explainer { max-width: 1140px; }
        .meeting-type-explainer h2 { font-size: 1.2rem; font-weight: 800; color: #0f172a; text-align: center; margin: 0 0 12px; }
        .mte-grid { display: grid; grid-template-columns: 1fr; gap: 12px; }
        .mte-card { display: flex; align-items: flex-start; gap: 12px; background: #fff; border: 1px solid #e2e8f0; border-inline-start: 6px solid var(--mte-color); border-radius: 14px; padding: 14px 16px; }
        .mte-card svg { width: 28px; height: 28px; flex-shrink: 0; color: var(--mte-color); margin-top: 2px; }
        .mte-card h3 { font-size: 1.1rem; font-weight: 800; color: var(--mte-color); margin: 0 0 4px; }
        .mte-card p { font-size: 1rem; line-height: 1.65; color: #1e293b; margin: 0; }
        .mte-closed { --mte-color: #1d4ed8; }
        .mte-open { --mte-color: #be123c; }
        .mte-newcomer { margin: 12px 0 0; padding: 12px 16px; border-radius: 14px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 1rem; font-weight: 700; line-height: 1.65; text-align: center; }
        @media (min-width: 768px) { .mte-grid { grid-template-columns: 1fr 1fr; } }
    </style>

    <h2 id="meeting-type-explainer-title">{{ __('messages.meeting_type_explainer_title') }}</h2>
    <div class="mte-grid">
        <div class="mte-card mte-closed">
            <x-fas-door-closed aria-hidden="true" />
            <div>
                <h3>{{ __('messages.closed') }}</h3>
                <p>{{ __('messages.closed_meeting_explanation') }}</p>
            </div>
        </div>
        <div class="mte-card mte-open">
            <x-fas-door-open aria-hidden="true" />
            <div>
                <h3>{{ __('messages.open') }}</h3>
                <p>{{ __('messages.open_meeting_explanation') }}</p>
            </div>
        </div>
    </div>
    <p class="mte-newcomer">{{ __('messages.meeting_type_newcomer_note') }}</p>
</section>

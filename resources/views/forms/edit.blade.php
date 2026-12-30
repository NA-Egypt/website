<x-layout>

    <x-backhead>{{ __('messages.Edit Form') ?? 'Edit Form' }}</x-backhead>

    <div class="container-fluid px-2 px-md-4 pb-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4 class="mb-0 fw-bold" style="color: var(--text-primary);">{{ __('messages.Forms Creator') ?? 'Forms Creator' }}</h4>
            <a href="{{ route('forms.index') }}" class="btn btn-outline-secondary rounded-pill px-4">
                <i class="bi bi-arrow-left"></i> {{ __('messages.Back to Forms') ?? 'Back' }}
            </a>
        </div>

        @if($isArchived ?? $form->isArchived())
            <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3 p-3" role="alert" style="background: rgba(245, 158, 11, 0.12); color: #b45309;">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-archive-fill fs-5"></i>
                    <div>
                        <strong>{{ __('messages.form_archived_notice_title') }}:</strong>
                        <span>{{ __('messages.form_archived_banner') }}</span>
                    </div>
                </div>
                <form action="{{ route('forms.unarchive', $form->id) }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-warning rounded-pill px-3 fw-bold d-flex align-items-center gap-1 shadow-sm">
                        <i class="bi bi-arrow-counterclockwise"></i> {{ __('messages.Restore Form') }}
                    </button>
                </form>
            </div>
        @endif

        <form data-warn-unsaved action="{{ route('forms.update', $form->id) }}" method="POST" id="form-builder-form">
            @csrf
            @method('PUT')
            @include('forms.partials.builder')
        </form>
    </div>
</x-layout>

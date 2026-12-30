<x-layout>

    <x-backhead>{{ __('messages.Create Form') ?? 'Create Form' }}</x-backhead>

    <div class="container-fluid px-2 px-md-4 pb-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4 class="mb-0 fw-bold" style="color: var(--text-primary);">{{ __('messages.Forms Creator') ?? 'Forms Creator' }}</h4>
            <a href="{{ route('forms.index') }}" class="btn btn-outline-secondary rounded-pill px-4">
                <i class="bi bi-arrow-left"></i> {{ __('messages.Back to Forms') ?? 'Back' }}
            </a>
        </div>

        <form data-warn-unsaved action="{{ route('forms.store') }}" method="POST" id="form-builder-form">
            @csrf
            @include('forms.partials.builder')
        </form>
    </div>
</x-layout>

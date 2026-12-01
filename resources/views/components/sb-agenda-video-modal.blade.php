{{-- Interactive Animated Video Guide Modal for Service Body (Areas & Forums) Agendas --}}
<div class="modal fade" id="sbAgendaVideoModal" tabindex="-1" aria-labelledby="sbAgendaVideoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="background: #090d16; border-radius: 20px; overflow: hidden;">
            <div class="modal-header border-0 py-3 px-4 d-flex justify-content-between align-items-center" style="background: #0f172a; border-bottom: 1px solid rgba(255,255,255,0.08);">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge text-dark px-2.5 py-1 rounded-pill fw-bold" style="background: #c4b5fd;">NA Egypt</span>
                    <h6 class="modal-title fw-bold text-white mb-0" id="sbAgendaVideoModalLabel">
                        دليل فيديو تفاعلي: دورة أجندة المنطقة أو المنتدى
                    </h6>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="{{ asset('tutorials/sb-agenda-guide-animation.html') }}" target="_blank" class="btn btn-sm btn-outline-light rounded-pill px-3 d-inline-flex align-items-center gap-1.5" title="{{ __('messages.open_in_new_tab') }}">
                        <i class="bi bi-box-arrow-up-right"></i>
                        <span>{{ __('messages.open_in_new_tab') }}</span>
                    </a>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ __('messages.close_modal') }}"></button>
                </div>
            </div>
            <div class="modal-body p-0 position-relative" style="height: 640px; max-height: 80vh;">
                {{-- Loaded on first open so the iframe does not autoplay hidden on page load --}}
                <iframe data-src="{{ asset('tutorials/sb-agenda-guide-animation.html') }}" style="width: 100%; height: 100%; border: none;" allowfullscreen></iframe>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById('sbAgendaVideoModal');
        if (!modal) return;
        modal.addEventListener('show.bs.modal', function () {
            const frame = modal.querySelector('iframe');
            if (!frame.src) frame.src = frame.dataset.src;
        });
    });
</script>

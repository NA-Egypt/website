<div class="rounded-4 overflow-hidden border shadow-sm my-3 position-relative group-screenshot-wrapper" style="border-color: var(--glass-border) !important;">
    <img src="{{ $src }}" alt="{{ $title }}" loading="lazy" class="img-fluid w-100 guide-screenshot" style="display: block; cursor: zoom-in;" onclick="openScreenshotModal(this.src, @js($title))">
    <div class="p-2 text-center bg-light border-top small text-secondary">
        <i class="bi bi-info-circle ms-1"></i> {{ $caption }}
    </div>
</div>

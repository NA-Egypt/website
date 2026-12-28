<x-frontend.layout :title="__('messages.schedule_page_title')" :description="__('messages.schedule_page_description')">
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" integrity="sha384-3zSEDfvllQohrq0PHL1fOXJuC/jSOO34H46t6UQfobFOmxE5BpjjaIJY5F2/bMnU" crossorigin="anonymous"></script>
<x-section-head>{{__('messages.Recovery Meetings')}}</x-section-head>

<livewire:meeting-filter />

<button type="button" id="scrollToTopBtn" onclick="window.scrollTo({top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'})" aria-label="{{ __('messages.schedule_to_top') }}" title="{{ __('messages.schedule_to_top') }}">
    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width: 24px; height: 24px;">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18" />
    </svg>
</button>

<dialog id="qrModal" class="qr-modal" aria-labelledby="qrModalTitle">
    <div class="qr-modal-content">
        <button type="button" class="qr-close-btn" aria-label="{{ __('messages.Close') }}">&times;</button>
        <h2 class="qr-modal-title" id="qrModalTitle">{{ __('messages.meetings_qr') }}</h2>
        <p class="qr-modal-subtitle">{{ __('messages.scan_qr') }}</p>
        <div class="qr-canvas-wrapper" style="background: white;">
            <div id="qrCanvasContainer" style="width: 256px; height: 256px; margin: 0 auto; display: flex; align-items: center; justify-content: center;"></div>
        </div>
        <button type="button" id="qrDownloadBtn" class="qr-download-btn">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-download" viewBox="0 0 16 16" style="margin-inline-end: 8px;">
                <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/>
                <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/>
            </svg>
            {{ __('messages.download_qr') }}
        </button>
    </div>
</dialog>

{{-- Zoom Meeting QR Modal --}}
<dialog id="zoomQrModal" class="qr-modal" aria-labelledby="zoomQrModalTitle">
    <div class="qr-modal-content" style="max-width: 420px;">
        <button type="button" class="qr-close-btn" aria-label="{{ __('messages.Close') }}">&times;</button>
        <div class="d-flex align-items-center justify-content-center gap-2 mb-2">
            <span class="badge rounded-pill px-3 py-1.5 fw-bold d-inline-flex align-items-center gap-1 shadow-xs" style="background-color: #e0f2fe !important; color: #0369a1 !important; border: 1px solid #bae6fd !important; font-size: 0.9rem;">
                <i class="bi bi-camera-video-fill" style="color: #0284c7;"></i>
                <span id="zoomQrModalTitle">{{ __('messages.zoom_meeting_qr') }}</span>
            </span>
        </div>
        <p class="qr-modal-subtitle mb-3" style="font-size: 0.85rem;">{{ __('messages.scan_to_join') }}</p>
        
        <div class="qr-canvas-wrapper" style="background: white; margin-bottom: 12px; padding: 10px;">
            <div id="zoomQrCanvasContainer" style="width: 200px; height: 200px; margin: 0 auto; display: flex; align-items: center; justify-content: center;"></div>
        </div>

        <div class="p-2 px-3 rounded-3 bg-light border mb-3 text-truncate d-flex align-items-center justify-content-between gap-2" style="font-size: 0.8rem; text-align: start;">
            <span id="zoomQrUrlText" class="text-break font-monospace" style="direction: ltr; color: #334155;"></span>
        </div>

        <div class="d-flex flex-column gap-2">
            <a id="zoomQrJoinBtn" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-primary rounded-pill py-2 fw-bold d-inline-flex align-items-center justify-content-center gap-1 shadow-sm">
                <i class="bi bi-box-arrow-up-right"></i>
                <span>{{ __('messages.join_zoom_meeting') }}</span>
            </a>

            <div class="d-flex gap-2">
                <button type="button" id="zoomQrModalCopyBtn" class="btn btn-outline-secondary rounded-pill py-2 flex-grow-1 fw-semibold d-inline-flex align-items-center justify-content-center gap-1" style="font-size: 0.85rem;">
                    <i class="bi bi-clipboard"></i>
                    <span id="zoomQrCopyLabel" aria-live="polite">{{ __('messages.copy_zoom_link') }}</span>
                </button>

                <button type="button" id="zoomQrModalDownloadBtn" class="btn btn-outline-primary rounded-pill py-2 flex-grow-1 fw-semibold d-inline-flex align-items-center justify-content-center gap-1" style="font-size: 0.85rem;">
                    <i class="bi bi-download"></i>
                    <span>{{ __('messages.download_zoom_qr') }}</span>
                </button>
            </div>
        </div>
    </div>
</dialog>

<x-frontend.zoom-phone-guide />
<x-filter.searchable-list-window />

<style>
    #scrollToTopBtn {
        position: fixed;
        bottom: 80px;
        z-index: 99999;
        background-color: rgba(0, 105, 143, 0.8);
        color: white;
        border: none;
        outline: none;
        cursor: pointer;
        padding: 12px;
        border-radius: 50%;
        box-shadow: 0 4px 6px rgba(0,0,0,0.3);
        opacity: 0;
        visibility: hidden;
        transition: opacity 0.3s, visibility 0.3s, background-color 0.3s;
    }
    html[dir="rtl"] #scrollToTopBtn {
        left: 20px;
    }
    html[dir="ltr"] #scrollToTopBtn,
    html:not([dir]) #scrollToTopBtn {
        right: 20px;
    }
    #scrollToTopBtn.show {
        opacity: 1;
        visibility: visible;
    }
    #scrollToTopBtn:hover {
        background-color: rgba(0, 80, 112, 1);
    }
    @media (min-width: 768px) {
        #scrollToTopBtn {
            bottom: 40px;
        }
        html[dir="rtl"] #scrollToTopBtn {
            left: 30px;
        }
        html[dir="ltr"] #scrollToTopBtn,
        html:not([dir]) #scrollToTopBtn {
            right: 30px;
        }
    }

    /* Modal Styling */
    .qr-modal {
        position: fixed;
        inset: 0;
        width: 100%;
        height: 100%;
        max-width: none;
        max-height: none;
        margin: 0;
        padding: 16px;
        border: 0;
        overflow: auto;
        background-color: rgba(0, 0, 0, 0.6);
    }
    .qr-modal[open] {
        display: flex;
    }
    .qr-modal::backdrop {
        background: none;
    }
    .qr-modal :is(button, a) {
        min-height: 44px;
    }
    .qr-modal :is(button, a):focus-visible {
        outline: 3px solid #00698f;
        outline-offset: 2px;
    }
    .qr-modal-content {
        margin: auto;
        background: #fff;
        border-radius: 16px;
        padding: 48px 20px 24px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        width: 90%;
        max-width: 380px;
        text-align: center;
        position: relative;
        border: 1px solid rgba(255, 255, 255, 0.3);
    }
    .qr-close-btn {
        position: absolute;
        top: 8px;
        font-size: 28px;
        font-weight: bold;
        color: #475569;
        background: none;
        border: 0;
        padding: 0;
        cursor: pointer;
        transition: color 0.2s, transform 0.2s;
        line-height: 1;
        width: 44px;
        height: 44px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
    }
    html[dir="rtl"] .qr-close-btn {
        left: 15px;
    }
    html[dir="ltr"] .qr-close-btn,
    html:not([dir]) .qr-close-btn {
        right: 15px;
    }
    .qr-close-btn:hover {
        color: #333;
        transform: scale(1.1);
        background-color: rgba(0,0,0,0.05);
    }
    .qr-modal-title {
        margin-top: 10px;
        font-size: 20px;
        font-weight: 700;
        color: #00698f;
    }
    .qr-modal-subtitle {
        font-size: 14px;
        color: #666;
        margin-bottom: 20px;
    }
    .qr-canvas-wrapper > div {
        max-width: 100%;
    }
    .qr-canvas-wrapper :is(img, canvas) {
        max-width: 100%;
        height: auto;
    }
    .qr-canvas-wrapper {
        max-width: 100%;
        background: white;
        padding: 10px;
        border-radius: 12px;
        box-shadow: inset 0 0 10px rgba(0,0,0,0.05);
        display: inline-block;
        margin-bottom: 20px;
        border: 1px solid #eee;
    }
    #qrCanvas {
        display: block;
        max-width: 100%;
        height: auto;
    }
    .qr-download-btn {
        background-color: #00698f;
        color: white;
        border: none;
        border-radius: 8px;
        padding: 12px 24px;
        font-size: 15px;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.2s, transform 0.2s, box-shadow 0.2s;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        box-shadow: 0 4px 6px rgba(0, 105, 143, 0.2);
    }
    .qr-download-btn:hover {
        background-color: #005070;
        transform: translateY(-2px);
        box-shadow: 0 6px 12px rgba(0, 105, 143, 0.35);
    }
    .qr-download-btn:active {
        transform: translateY(0);
    }
</style>

<script>
    if (!window.setupScrollToTop) {
        window.setupScrollToTop = true;
        window.addEventListener('scroll', function() {
            var btn = document.getElementById('scrollToTopBtn');
            if (!btn) return;
            
            var scrollPos = window.scrollY || window.pageYOffset || document.documentElement.scrollTop || 0;
            if (scrollPos > 100) {
                btn.classList.add('show');
            } else {
                btn.classList.remove('show');
            }
        }, { passive: true });
    }
    
    // Trigger once on initialization to handle case where page is already scrolled
    setTimeout(function() {
        window.dispatchEvent(new Event('scroll'));
    }, 100);

    // Floating QR Logic
    document.addEventListener('DOMContentLoaded', function() {
        const qrModal = document.getElementById('qrModal');
        const qrDownloadBtn = document.getElementById('qrDownloadBtn');
        const container = document.getElementById('qrCanvasContainer');

        // The browser's own dialog keeps Tab inside the window, closes on Esc and returns
        // focus to what opened it.
        [qrModal, document.getElementById('zoomQrModal')].forEach((dialog) => {
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog || event.target.closest('.qr-close-btn')) dialog.close();
            });
        });

        // The page's QR code opens from a menu that has closed by then, so go to its button.
        qrModal.addEventListener('close', () => setTimeout(() => window.focusShareMenu()));

        window.focusShareMenu = () => document.querySelector('#tour-share > button')?.focus();

        // Opened from the schedule's "Download and share" menu. Drawn each time,
        // because the page address changes with the filters.
        window.openPageQrModal = function() {
            qrModal.showModal();
            generateQRCode();
        };

        function generateQRCode() {
            const currentUrl = window.location.href;
            container.innerHTML = ""; // Clear
            
            // Generate QR Code using qrcode.js
            const qrcodeInstance = new QRCode(container, {
                text: currentUrl,
                width: 256,
                height: 256,
                colorDark : "#000000",
                colorLight : "#ffffff",
                correctLevel : QRCode.CorrectLevel.H
            });
            
            // Wait briefly for canvas rendering
            setTimeout(() => {
                container.querySelector('img')?.setAttribute('alt', @js(__('messages.schedule_qr_alt_page')));
                const canvas = container.querySelector('canvas');
                if (!canvas) {
                    console.error('Canvas element not found in QR container.');
                    return;
                }
                
                // Add the NA logo to the center
                const ctx = canvas.getContext('2d');
                const logo = new Image();
                logo.onload = function() {
                    const logoSize = 64;
                    const x = (canvas.width - logoSize) / 2;
                    const y = (canvas.height - logoSize) / 2;
                    
                    // Draw a white border container under the logo
                    ctx.fillStyle = '#ffffff';
                    ctx.beginPath();
                    const radius = 8;
                    const padding = 4;
                    const rectX = x - padding;
                    const rectY = y - padding;
                    const rectSize = logoSize + padding * 2;
                    
                    if (ctx.roundRect) {
                        ctx.roundRect(rectX, rectY, rectSize, rectSize, radius);
                    } else {
                        ctx.rect(rectX, rectY, rectSize, rectSize);
                    }
                    ctx.fill();
                    
                    // Draw the logo image
                    ctx.drawImage(logo, x, y, logoSize, logoSize);
                };
                logo.onerror = function() {
                    console.error('Logo image failed to load.');
                };
                logo.src = "{{ asset('assets/images/na-logo-qr.jpg') }}";
            }, 150);
        }

        // Download functionality
        qrDownloadBtn.addEventListener('click', function() {
            const canvas = container.querySelector('canvas');
            if (!canvas) return;
            const dataUrl = canvas.toDataURL('image/png');
            const link = document.createElement('a');
            link.download = 'na-meetings-qr.png';
            link.href = dataUrl;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        });

        // Zoom Meeting QR Modal Logic
        const zoomQrModal = document.getElementById('zoomQrModal');
        const zoomQrContainer = document.getElementById('zoomQrCanvasContainer');
        const zoomQrTitle = document.getElementById('zoomQrModalTitle');
        const zoomQrUrlText = document.getElementById('zoomQrUrlText');
        const zoomQrJoinBtn = document.getElementById('zoomQrJoinBtn');
        const zoomQrModalCopyBtn = document.getElementById('zoomQrModalCopyBtn');
        const zoomQrCopyLabel = document.getElementById('zoomQrCopyLabel');
        const zoomQrModalDownloadBtn = document.getElementById('zoomQrModalDownloadBtn');

        let currentZoomUrl = '';
        let currentZoomTitle = '';

        window.openZoomQrModal = function(url, title) {
            if (!zoomQrModal || !zoomQrContainer || !url) return;
            currentZoomUrl = url;
            currentZoomTitle = title || 'Zoom Meeting';

            zoomQrTitle.textContent = currentZoomTitle;
            zoomQrUrlText.textContent = url;
            zoomQrUrlText.title = url;
            zoomQrJoinBtn.href = url;

            zoomQrModal.showModal();

            zoomQrContainer.innerHTML = '';
            new QRCode(zoomQrContainer, {
                text: url,
                width: 200,
                height: 200,
                colorDark: '#0b192c',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.H
            });

            setTimeout(() => {
                zoomQrContainer.querySelector('img')?.setAttribute('alt', @js(__('messages.schedule_qr_alt_zoom')).replace(':name', currentZoomTitle));
                const canvas = zoomQrContainer.querySelector('canvas');
                if (!canvas) return;

                const ctx = canvas.getContext('2d');
                const logo = new Image();
                logo.onload = function() {
                    const logoSize = 48;
                    const x = (canvas.width - logoSize) / 2;
                    const y = (canvas.height - logoSize) / 2;
                    const padding = 4;
                    const rectSize = logoSize + (padding * 2);
                    const rectX = x - padding;
                    const rectY = y - padding;

                    ctx.fillStyle = '#ffffff';
                    ctx.beginPath();
                    if (ctx.roundRect) {
                        ctx.roundRect(rectX, rectY, rectSize, rectSize, 6);
                    } else {
                        ctx.rect(rectX, rectY, rectSize, rectSize);
                    }
                    ctx.fill();
                    ctx.drawImage(logo, x, y, logoSize, logoSize);
                };
                logo.src = "{{ asset('assets/images/na-logo-qr.jpg') }}";
            }, 100);
        };

        function copyZoomLink() {
            if (!currentZoomUrl) return;
            navigator.clipboard.writeText(currentZoomUrl).then(() => {
                const originalText = zoomQrCopyLabel ? zoomQrCopyLabel.textContent : '';
                if (zoomQrCopyLabel) zoomQrCopyLabel.textContent = '{{ __("messages.copied") }}';
                if (zoomQrModalCopyBtn) {
                    zoomQrModalCopyBtn.classList.remove('btn-outline-secondary');
                    zoomQrModalCopyBtn.classList.add('btn-success');
                    const icon = zoomQrModalCopyBtn.querySelector('i');
                    if (icon) icon.className = 'bi bi-check-lg';
                }
                setTimeout(() => {
                    if (zoomQrCopyLabel) zoomQrCopyLabel.textContent = originalText;
                    if (zoomQrModalCopyBtn) {
                        zoomQrModalCopyBtn.classList.remove('btn-success');
                        zoomQrModalCopyBtn.classList.add('btn-outline-secondary');
                        const icon = zoomQrModalCopyBtn.querySelector('i');
                        if (icon) icon.className = 'bi bi-clipboard';
                    }
                }, 2000);
            }).catch(() => {
                prompt('Zoom Link:', currentZoomUrl);
            });
        }

        if (zoomQrModalCopyBtn) zoomQrModalCopyBtn.addEventListener('click', copyZoomLink);

        if (zoomQrModalDownloadBtn) {
            zoomQrModalDownloadBtn.addEventListener('click', function() {
                const canvas = zoomQrContainer.querySelector('canvas');
                if (!canvas) return;
                const dataUrl = canvas.toDataURL('image/png');
                const link = document.createElement('a');
                const slug = (currentZoomTitle ? currentZoomTitle.toLowerCase().replace(/[^a-z0-9\u0600-\u06FF]+/g, '-') : 'zoom-meeting').replace(/^-|-$/g, '') || 'zoom-meeting';
                link.download = slug + '-zoom-qr.png';
                link.href = dataUrl;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            });
        }
    });
</script>

</x-frontend.layout>
{{--
    Six swipeable steps for joining an online meeting from a phone, for people new to Zoom.
    Opened by window.openZoomGuide(), or by adding #zoom-help to the schedule's address.
    In the wording, [Join] marks a button name as Zoom shows it.
--}}
@php
    $steps = range(1, 6);
    $problems = ['passcode', 'sign_in', 'sound', 'waiting', 'install'];
    $text = fn (string $key) => preg_replace('/\[(.+?)\]/u', '<bdi class="zg-key" lang="en">$1</bdi>', e(__('messages.zoom_guide_'.$key)));
@endphp
<dialog id="zoomGuide" class="qr-modal zg" aria-labelledby="zoomGuideTitle">
    <style>
        .qr-modal.zg { padding: 0; }
        .zg .zg-box { width: 100%; max-width: 460px; min-height: 100%; align-self: flex-start; margin: 0 auto; background: #fff; color: #1e293b; display: flex; flex-direction: column; position: relative; }
        .zg .zg-title { font-size: 1.15rem; font-weight: 800; color: #00587a; margin: 0; padding: 14px 16px 8px; padding-inline-end: 60px; line-height: 1.5; }
        .zg .zg-phones { display: grid; grid-template-columns: 1fr 1fr; margin: 0 16px; border: 1px solid #94a3b8; border-radius: 10px; overflow: hidden; }
        .zg .zg-phones button { border: 0; background: #fff; color: #334155; font-weight: 700; }
        .zg .zg-phones button[aria-pressed="true"] { background: #00698f; color: #fff; }
        .zg .zg-phones button:focus-visible { outline-offset: -5px; outline-color: currentColor; }
        .zg .zg-steps { flex: 1 0 auto; display: flex; margin: 0; padding: 0; list-style: none; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; overscroll-behavior-x: contain; }
        .zg .zg-steps::-webkit-scrollbar { display: none; }
        .zg .zg-steps:focus-visible { outline: 3px solid #00698f; outline-offset: -3px; }
        .zg .zg-steps > li { flex: 0 0 100%; min-width: 0; scroll-snap-align: start; scroll-snap-stop: always; padding: 12px 20px 8px; text-align: center; }
        .zg .zg-art { display: block; height: clamp(170px, 36vh, 280px); margin: 0 auto 12px; direction: ltr; }
        .zg .zg-art text { font-family: inherit; font-weight: 700; text-anchor: middle; }
        .zg .zg-steps h3 { font-size: 1.2rem; font-weight: 800; margin: 0 0 6px; line-height: 1.5; }
        .zg .zg-steps p { font-size: 1.05rem; line-height: 1.75; margin: 0 0 10px; }
        .zg .zg-key { white-space: nowrap; padding: 0 8px; border-radius: 6px; background: #e2e8f0; font-weight: 700; font-size: .95em; }
        .zg .zg-main { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 10px 22px; border: 0; border-radius: 10px; background: #00698f; color: #fff; font-weight: 700; text-decoration: none; }
        .zg .zg-help { margin: 0 16px 12px; border-top: 1px solid #cbd5e1; }
        .zg .zg-help > summary { min-height: 44px; display: flex; align-items: center; font-weight: 700; color: #00587a; text-decoration: underline; cursor: pointer; }
        .zg .zg-help summary:focus-visible { outline: 3px solid #00698f; outline-offset: 2px; }
        .zg .zg-help dt { font-weight: 800; }
        .zg .zg-help dd { margin: 0 0 12px; line-height: 1.7; }
        .zg .zg-nav { position: sticky; bottom: 0; display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 10px; padding: 10px 16px max(10px, env(safe-area-inset-bottom)); background: #fff; border-top: 1px solid #cbd5e1; }
        .zg .zg-nav button { min-width: 76px; white-space: nowrap; }
        .zg .zg-nav p { margin: 0; text-align: center; font-weight: 700; white-space: nowrap; }
        .zg .zg-back { border: 1px solid #94a3b8; border-radius: 10px; background: #fff; color: #334155; font-weight: 700; }
        .zg .zg-back:disabled { visibility: hidden; }
        .zg .zg-nav .zg-main { padding-inline: 14px; }
        .zg:not([data-phone="iphone"]) .is-iphone, .zg[data-phone="iphone"] .is-android { display: none; }
        @media (min-width: 576px) { .qr-modal.zg { padding: 16px; } .zg .zg-box { min-height: 0; margin: auto; border-radius: 16px; } .zg .zg-nav { border-radius: 0 0 16px 16px; } }
    </style>

    <div class="zg-box">
        <h2 class="zg-title" id="zoomGuideTitle">{{ __('messages.zoom_guide_title') }}</h2>
        <button type="button" class="qr-close-btn" aria-label="{{ __('messages.Close') }}">&times;</button>

        <div class="zg-phones" role="group" aria-label="{{ __('messages.zoom_guide_phone') }}">
            <button type="button" data-phone="android" aria-pressed="true"><i class="bi bi-android2" aria-hidden="true"></i> Android</button>
            <button type="button" data-phone="iphone" aria-pressed="false"><i class="bi bi-apple" aria-hidden="true"></i> iPhone</button>
        </div>

        <ol class="zg-steps" tabindex="0" aria-label="{{ __('messages.zoom_guide_title') }}">
            @foreach($steps as $step)
                <li>
                    <svg class="zg-art" viewBox="0 0 180 250" aria-hidden="true" focusable="false">
                        <rect x="3" y="3" width="174" height="244" rx="22" fill="#f8fafc" stroke="#1e293b" stroke-width="5"/>
                        <rect x="70" y="11" width="40" height="6" rx="3" fill="#1e293b"/>
                        @switch($step)
                            @case(1)
                                <rect x="62" y="42" width="56" height="56" rx="14" fill="#2563eb"/>
                                <rect x="73" y="60" width="22" height="20" rx="5" fill="#fff"/><path d="M98 67l10-6v18l-10-6z" fill="#fff"/>
                                <text x="90" y="122" font-size="15" fill="#1e293b">Zoom Workplace</text>
                                <rect x="35" y="142" width="110" height="34" rx="17" fill="#00698f"/>
                                <text class="is-android" x="90" y="164" font-size="15" fill="#fff">Install</text><text class="is-iphone" x="90" y="164" font-size="15" fill="#fff">Get</text>
                                <circle cx="128" cy="172" r="14" fill="#f59e0b" fill-opacity=".45" stroke="#b45309" stroke-width="2"/>
                                @break
                            @case(2)
                                <rect x="25" y="46" width="130" height="32" rx="10" fill="#e2e8f0"/><text x="90" y="67" font-size="13" fill="#475569">Sign in</text>
                                <rect x="25" y="86" width="130" height="32" rx="10" fill="#e2e8f0"/><text x="90" y="107" font-size="13" fill="#475569">Sign up</text>
                                <path d="M32 40L148 124M148 40L32 124" stroke="#be123c" stroke-width="5" stroke-linecap="round"/>
                                <path d="M90 138v26m-11-11l11 12 11-12" fill="none" stroke="#00698f" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
                                <rect x="25" y="180" width="130" height="34" rx="17" fill="#fff" stroke="#00698f" stroke-width="2.5"/><text x="90" y="202" font-size="14" fill="#00587a">naegypt.org</text>
                                @break
                            @case(3)
                                <rect x="20" y="52" width="140" height="138" rx="12" fill="#fff" stroke="#94a3b8" stroke-width="2"/>
                                <text x="90" y="80" font-size="15" fill="#1e293b">8:00 - 9:00 PM</text>
                                <rect x="42" y="94" width="96" height="9" rx="4" fill="#94a3b8"/><rect x="54" y="112" width="72" height="8" rx="4" fill="#cbd5e1"/>
                                <rect x="32" y="138" width="116" height="36" rx="9" fill="#00698f"/><text x="90" y="161" font-size="14" fill="#fff">{{ __('messages.schedule_join') }}</text>
                                <circle cx="134" cy="172" r="14" fill="#f59e0b" fill-opacity=".45" stroke="#b45309" stroke-width="2"/>
                                @break
                            @case(4)
                                <circle cx="90" cy="66" r="24" fill="#cbd5e1"/><circle cx="90" cy="60" r="9" fill="#64748b"/><path d="M73 82a17 13 0 0134 0z" fill="#64748b"/>
                                <rect x="25" y="104" width="130" height="34" rx="9" fill="#fff" stroke="#00698f" stroke-width="2.5"/><text x="90" y="126" font-size="15" fill="#1e293b">{{ __('messages.zoom_guide_sample_name') }}</text>
                                <rect x="70" y="152" width="24" height="18" rx="4" fill="#64748b"/><path d="M97 158l11-6v18l-11-6z" fill="#64748b"/><path d="M64 146l50 30" stroke="#be123c" stroke-width="4.5" stroke-linecap="round"/>
                                <rect x="35" y="190" width="110" height="34" rx="17" fill="#00698f"/><text x="90" y="212" font-size="15" fill="#fff">Join</text>
                                @break
                            @case(5)
                                <path d="M72 40h36M72 88h36M76 42c0 13 28 31 28 44M104 42c0 13-28 31-28 44" fill="none" stroke="#475569" stroke-width="5" stroke-linecap="round"/>
                                <rect x="82" y="112" width="16" height="28" rx="8" fill="#00698f"/><path d="M74 128a16 16 0 0032 0M90 145v9" fill="none" stroke="#00698f" stroke-width="4" stroke-linecap="round"/>
                                <rect x="35" y="170" width="110" height="34" rx="17" fill="#00698f"/><text x="90" y="192" font-size="15" fill="#fff">Allow</text>
                                <circle cx="130" cy="200" r="14" fill="#f59e0b" fill-opacity=".45" stroke="#b45309" stroke-width="2"/>
                                @break
                            @case(6)
                                @foreach([[22, 34], [94, 34], [22, 104], [94, 104]] as [$x, $y])
                                    <rect x="{{ $x }}" y="{{ $y }}" width="64" height="62" rx="9" fill="#334155"/><circle cx="{{ $x + 32 }}" cy="{{ $y + 25 }}" r="10" fill="#cbd5e1"/><path d="M{{ $x + 15 }} {{ $y + 52 }}a17 14 0 0134 0z" fill="#cbd5e1"/>
                                @endforeach
                                <rect x="16" y="180" width="148" height="48" rx="14" fill="#1e293b"/>
                                <rect x="37" y="190" width="10" height="17" rx="5" fill="#fff"/><path d="M32 201a10 10 0 0020 0M42 211v6" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round"/><path d="M31 190l23 26" stroke="#fb7185" stroke-width="3.5" stroke-linecap="round"/>
                                <path d="M82 206v-10M87 204v-14M92 204v-14M97 206v-11M82 205c-4-4-7-2-5 1 3 5 5 11 13 11 6 0 9-5 8-13z" fill="#fbbf24" stroke="#fbbf24" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                                <rect x="118" y="191" width="38" height="25" rx="8" fill="#be123c"/><path d="M130 197l14 13M144 197l-14 13" stroke="#fff" stroke-width="3" stroke-linecap="round"/>
                                @break
                        @endswitch
                    </svg>
                    <h3>{{ __('messages.zoom_guide_step_'.$step) }}</h3>
                    <p>{!! $text('text_'.$step) !!}</p>
                    @if($step === 1)
                        <p>
                            <a class="zg-main is-android" href="https://play.google.com/store/apps/details?id=us.zoom.videomeetings" target="_blank" rel="noopener"><i class="bi bi-google-play" aria-hidden="true"></i>{{ __('messages.zoom_guide_google_play') }}</a>
                            <a class="zg-main is-iphone" href="https://apps.apple.com/app/id546505307" target="_blank" rel="noopener"><i class="bi bi-apple" aria-hidden="true"></i>{{ __('messages.zoom_guide_app_store') }}</a>
                        </p>
                        <p>{{ __('messages.zoom_guide_installed') }}</p>
                    @endif
                </li>
            @endforeach
        </ol>

        <details class="zg-help">
            <summary>{{ __('messages.zoom_guide_problems') }}</summary>
            <dl>
                @foreach($problems as $problem)
                    <dt>{{ __('messages.zoom_guide_problem_'.$problem) }}</dt>
                    <dd>{!! $text('answer_'.$problem) !!}</dd>
                @endforeach
            </dl>
            <p>{{ __('messages.zoom_guide_helpline') }}</p>
            <p><a class="zg-main" href="tel:+201006979198"><i class="bi bi-telephone-fill" aria-hidden="true"></i><bdi dir="ltr">0100 697 9198</bdi></a></p>
        </details>

        <div class="zg-nav">
            <button type="button" class="zg-back" disabled>{{ __('messages.zoom_guide_back') }}</button>
            <p aria-hidden="true"><bdi class="zg-count"></bdi></p>
            <button type="button" class="zg-main zg-next" data-next="{{ __('messages.zoom_guide_next') }}" data-done="{{ __('messages.zoom_guide_done') }}">{{ __('messages.zoom_guide_next') }}</button>
            <span class="visually-hidden" role="status"></span>
        </div>
    </div>

    <script>
        (() => {
            const guide = document.getElementById('zoomGuide');
            const list = guide.querySelector('.zg-steps');
            const steps = [...list.children];
            const back = guide.querySelector('.zg-back');
            const next = guide.querySelector('.zg-next');
            const count = @js(__('messages.zoom_guide_count', ['total' => count($steps)]));
            const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
            let current = 0;

            const choosePhone = (phone) => {
                guide.dataset.phone = phone;
                guide.querySelectorAll('.zg-phones button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.phone === phone));
            };

            const show = (index) => {
                current = index;
                const place = count.replace(':step', index + 1);
                // Only the step on screen can be reached by Tab or a screen reader.
                steps.forEach((step, i) => { step.inert = i !== index; });
                guide.querySelector('.zg-count').textContent = place;
                guide.querySelector('[role="status"]').textContent = place + ': ' + steps[index].querySelector('h3').textContent;
                back.disabled = index === 0;
                next.textContent = index === steps.length - 1 ? next.dataset.done : next.dataset.next;
            };

            const go = (index, smooth = true) => {
                show(index);
                const side = getComputedStyle(list).direction === 'rtl' ? -1 : 1;
                list.scrollTo({ left: side * index * list.clientWidth, behavior: smooth && ! calm.matches ? 'smooth' : 'instant' });
            };

            // Swiping is the browser's own scrolling; catch up once it settles.
            let settling;
            list.addEventListener('scroll', () => {
                clearTimeout(settling);
                settling = setTimeout(() => {
                    const index = Math.round(Math.abs(list.scrollLeft) / list.clientWidth);
                    if (guide.open && index !== current && steps[index]) show(index);
                }, 120);
            }, { passive: true });
            window.addEventListener('resize', () => guide.open && go(current, false));

            window.openZoomGuide = () => {
                if (guide.open) return;
                guide.querySelector('.zg-help').open = false;
                guide.showModal();
                guide.scrollTop = 0;
                go(0, false);
            };

            back.addEventListener('click', () => {
                go(current - 1);
                if (back.disabled) next.focus();
            });
            next.addEventListener('click', () => {
                if (current < steps.length - 1) return go(current + 1);

                guide.close();
                const results = document.querySelector('.ms-count');
                if (! document.querySelector('[data-zoom-guide]')) {
                    window.location.href = @js(route('frontend.meetings', ['virtualOnly' => 'true']));
                } else if (results) {
                    results.focus({ preventScroll: true });
                    results.scrollIntoView({ behavior: calm.matches ? 'auto' : 'smooth' });
                }
            });

            guide.addEventListener('click', (event) => {
                const phone = event.target.closest('.zg-phones button');
                if (phone) choosePhone(phone.dataset.phone);
                if (event.target === guide || event.target.closest('.qr-close-btn')) guide.close();
            });
            guide.addEventListener('close', () => {
                if (window.location.hash === '#zoom-help') history.replaceState(history.state, '', window.location.pathname + window.location.search);
            });

            const openFromAddress = () => window.location.hash === '#zoom-help' && window.openZoomGuide();
            window.addEventListener('hashchange', openFromAddress);

            choosePhone(/iPhone|iPad|iPod|Macintosh/.test(navigator.userAgent) ? 'iphone' : 'android');
            openFromAddress();
        })();
    </script>
</dialog>

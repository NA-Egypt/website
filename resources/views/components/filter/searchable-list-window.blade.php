{{-- One window for every long list on the schedule. It stays outside Livewire, so a refresh can't close it. --}}
<dialog id="pickList" class="pk" aria-labelledby="pkTitle">
    <div class="pk-box">
        <div class="pk-head">
            <h2 id="pkTitle"></h2>
            <button type="button" class="pk-close" aria-label="{{ __('messages.Close') }}">&times;</button>
        </div>
        <input type="search" id="pkSearch" autofocus autocomplete="off" autocorrect="off" spellcheck="false" enterkeyhint="done"
               role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="pkOptions"
               placeholder="{{ __('messages.schedule_pick_search') }}" aria-label="{{ __('messages.schedule_pick_search') }}">
        <p class="visually-hidden" id="pkCount" role="status"></p>
        <div id="pkOptions" class="pk-scroll" role="listbox" aria-labelledby="pkTitle"></div>
        <div class="pk-none" hidden>
            <p>{{ trans_choice('messages.schedule_pick_count', 0) }}</p>
            <button type="button" class="pk-everywhere"></button>
        </div>
    </div>

    <style>
        .pk { width: 100%; max-width: 480px; height: min(600px, 80vh); max-height: none; margin: 10vh auto auto; padding: 0; border: 0; border-radius: 16px; overflow: hidden; color: #1e293b; background: #fff; box-shadow: 0 20px 50px rgb(15 23 42 / .35); }
        .pk::backdrop { background: rgb(15 23 42 / .55); }
        .pk-box { display: flex; flex-direction: column; height: 100%; }
        .pk-head { display: flex; align-items: center; justify-content: space-between; padding: 8px 16px 0; }
        .pk-head h2 { margin: 0; font-size: 1.15rem; font-weight: 800; color: #004b66; }
        .pk-close { width: 44px; height: 44px; margin-inline-end: -10px; border: 0; border-radius: 50%; background: none; color: #475569; font-size: 1.7rem; line-height: 1; }
        #pkSearch { flex-shrink: 0; min-height: 48px; margin: 4px 16px 10px; padding: 8px 14px; font-size: 16px; color: #1e293b; background: #fff; border: 2px solid #00698f; border-radius: 10px; }
        .pk :is(button, input):focus-visible { outline: 3px solid #00698f; outline-offset: 2px; }
        .pk-scroll { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: 0 8px 12px; border-top: 1px solid #e2e8f0; }
        .pk-group { padding: 12px 10px 4px; font-size: .85rem; font-weight: 800; color: #475569; }
        .pk [role="option"] { display: flex; align-items: center; justify-content: space-between; min-height: 48px; padding: 8px 12px; border: 2px solid transparent; border-radius: 10px; font-weight: 600; line-height: 1.5; cursor: pointer; }
        .pk [role="option"].is-active { background: #eef7fa; border-color: #00698f; }
        .pk [role="option"][aria-selected="true"] { color: #00587a; font-weight: 800; }
        .pk [role="option"][aria-selected="true"]::after { content: "✓"; }
        .pk-none { padding: 28px 12px; text-align: center; }
        .pk-none p { font-weight: 700; }
        .pk-everywhere { min-height: 44px; padding: 8px 18px; border: 1px solid #00698f; border-radius: 10px; background: #00698f; color: #fff; font-weight: 700; overflow-wrap: anywhere; }
        /* The whole phone screen, less the keyboard (its height comes from the script). */
        @media (max-width: 575.98px) { .pk { max-width: none; height: var(--pk-height, 100dvh); margin: var(--pk-top, 0) 0 0; border-radius: 0; } }
    </style>

    <script>
        (() => {
            const box = document.getElementById('pickList');
            const input = document.getElementById('pkSearch');
            const list = document.getElementById('pkOptions');
            const none = box.querySelector('.pk-none');
            const everywhere = box.querySelector('.pk-everywhere');
            const counts = @js(collect(range(0, 150))->map(fn ($n) => trans_choice('messages.schedule_pick_count', $n)));
            const everywhereText = @js(__('messages.schedule_pick_everywhere'));
            let select, active;

            // The same rules as App\Support\MeetingSearch, which prepares each option's data-find.
            const fold = (text) => text.replace(/[\u064B-\u065F\u0670\u0640\u0621]/g, '').replace(/[أإآٱ]/g, 'ا').replace(/ؤ/g, 'و')
                .replace(/[ئىی]/g, 'ي').replace(/ة/g, 'ه').replace(/ک/g, 'ك').replace(/[٠-٩۰-۹]/g, (d) => d.charCodeAt(0) & 15)
                .toLowerCase().split(/[^\p{L}\p{N}]+/u).filter(Boolean);
            const has = (key, form) => key.includes(form.length < 4 ? ' ' + form : form);
            const matches = (key, words) => words.every((word) => has(key, word) || (/^ال.{3}/.test(word) && has(key, word.slice(2))));

            const activate = (row, block = 'nearest') => {
                active?.classList.remove('is-active');
                active = row;
                row?.classList.add('is-active');
                row ? input.setAttribute('aria-activedescendant', row.id) : input.removeAttribute('aria-activedescendant');
                row?.scrollIntoView({ block });
            };

            const draw = () => {
                const typed = input.value.trim();
                const words = fold(typed);
                const rows = [];
                list.replaceChildren();

                const add = (option, parent) => {
                    if (typed && (! option.value || ! words.length || ! matches(option.dataset.find, words))) return;
                    const row = document.createElement('div');
                    row.id = 'pk-' + rows.length;
                    row.setAttribute('role', 'option');
                    row.setAttribute('aria-selected', option.value === select.value);
                    row.dataset.value = option.value;
                    row.textContent = option.textContent;
                    rows.push(row);
                    parent.append(row);
                };

                for (const item of select.children) {
                    if (item.tagName !== 'OPTGROUP') { add(item, list); continue; }
                    const group = document.createElement('div');
                    const name = document.createElement('div');
                    group.setAttribute('role', 'group');
                    group.setAttribute('aria-label', item.label);
                    name.className = 'pk-group';
                    name.setAttribute('aria-hidden', 'true');
                    name.textContent = item.label;
                    group.append(name);
                    for (const option of item.children) add(option, group);
                    if (group.children.length > 1) list.append(group);
                }

                none.hidden = rows.length > 0;
                list.hidden = ! none.hidden;
                everywhere.textContent = everywhereText.replace(':text', () => typed);
                document.getElementById('pkCount').textContent = typed ? counts[Math.min(rows.length, counts.length - 1)] : '';
                list.scrollTop = 0;
                activate(typed ? rows[0] : rows.find((row) => row.getAttribute('aria-selected') === 'true') ?? rows[0], typed ? 'nearest' : 'center');
            };

            const choose = (row) => {
                box.close();
                if (select.value === row.dataset.value) return;
                select.value = row.dataset.value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            };

            document.addEventListener('click', (event) => {
                const button = event.target.closest('[data-pick]');
                if (! button || box.open) return;
                select = button.parentElement.querySelector('select');
                document.getElementById('pkTitle').textContent = button.dataset.title;
                input.value = '';
                box.showModal();
                draw();
            });

            input.addEventListener('input', draw);
            input.addEventListener('keydown', (event) => {
                if (event.isComposing) return;
                const rows = [...list.querySelectorAll('[role="option"]')];
                const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
                if (step && rows.length) {
                    event.preventDefault();
                    activate(rows[(rows.indexOf(active) + step + rows.length) % rows.length]);
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    if (active) choose(active);
                }
            });

            box.addEventListener('click', (event) => {
                const row = event.target.closest('[role="option"]');
                if (row) choose(row);
                if (event.target === box || event.target.closest('.pk-close')) box.close();
            });

            // Typed an area in the city list, or a group in the area list? Search everything.
            everywhere.addEventListener('click', () => {
                const search = document.getElementById('search-input-box');
                box.close();
                search.value = input.value.trim();
                search.dispatchEvent(new Event('input', { bubbles: true }));
                search.focus();
            });

            // Keep the list above the phone's keyboard.
            const fit = () => {
                box.style.setProperty('--pk-height', window.visualViewport.height + 'px');
                box.style.setProperty('--pk-top', window.visualViewport.offsetTop + 'px');
            };
            if (window.visualViewport) {
                fit();
                ['resize', 'scroll'].forEach((name) => window.visualViewport.addEventListener(name, fit));
            }
        })();
    </script>
</dialog>

/**
 * Quick search (Ctrl+K) and favourites.
 *
 * Pages come from the side menu, so people only find what their menu offers.
 * Records come from /dashboard/search, which checks access again.
 * Favourites are menu pages kept in this browser, shown at the top of the menu.
 */
import { readSetting, saveSetting } from './user-store.js';

const MIN_LENGTH = 2;

/** Spelling variants people mix when typing Arabic. Same rules as App\Services\Search\ArabicNormalizer. */
export function normalize(text) {
    return text
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[أإآٱ]/g, 'ا').replace(/[ؤئ]/g, 'ء').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
        .toLowerCase().replace(/\s+/g, ' ').trim();
}

/**
 * Pages whose name or section holds every typed word, best matches first.
 *
 * @template {{ title: string, section: string }} T
 * @param {T[]} pages
 * @param {string} query
 * @returns {T[]}
 */
export function matchPages(pages, query) {
    const text = normalize(query);
    const words = text.split(' ').filter(Boolean);
    if (words.length === 0) return [];
    const rank = (page) => {
        const title = normalize(page.title);
        if (title.startsWith(text)) return 0;
        if (words.every((word) => title.includes(word))) return 1;
        return words.every((word) => `${title} ${normalize(page.section)}`.includes(word)) ? 2 : -1;
    };
    return pages.map((page, index) => ({ page, index, score: rank(page) }))
        .filter(({ score }) => score >= 0)
        .sort((a, b) => a.score - b.score || a.index - b.index)
        .map(({ page }) => page);
}

/** The address without the language, so a favourite works in both. */
export const pathKey = (href) => new URL(href, 'http://menu.local').pathname.replace(/^\/(ar|en)(?=\/|$)/, '').replace(/\/+$/, '') || '/';

/** Menu items take their colour from the section label above them. */
function areaOf(link) {
    let item = link.closest('#menu > li');
    while (item && !item.matches('.menu-label')) item = item.previousElementSibling;
    return item?.dataset.area ?? '';
}

function menuPages(menu) {
    const pages = new Map();
    menu.querySelectorAll('a[href]:not([data-bs-toggle])').forEach((link) => {
        if (link.getAttribute('href').startsWith('#')) return;
        const section = link.closest('.collapse');
        const header = section && menu.querySelector(`[aria-controls="${section.id}"]`);
        const icon = (header ?? link).querySelector('i.bi');
        const key = pathKey(link.href);
        if (pages.has(key)) return;
        pages.set(key, {
            key,
            title: link.textContent.replace(/\s+/g, ' ').trim(),
            section: header?.textContent.replace(/\s+/g, ' ').trim() ?? '',
            url: link.href,
            newTab: link.target === '_blank',
            area: areaOf(link),
            icon: [...(icon?.classList ?? [])].find((name) => name.startsWith('bi-')) ?? 'bi-arrow-right-short',
        });
    });
    return [...pages.values()];
}

function setUp(dialog, menu) {
    const pages = menuPages(menu);
    const texts = JSON.parse(dialog.dataset.texts);
    const input = dialog.querySelector('input');
    const list = dialog.querySelector('[role=listbox]');
    const status = dialog.querySelector('[role=status]');
    const pageStar = document.querySelector('[data-favourite-page]');
    const currentPage = pages.find((page) => page.key === pathKey(window.location.href));

    const favourites = () => {
        const saved = readSetting('favourites', []);
        return (Array.isArray(saved) ? saved : []).map((key) => pages.find((page) => page.key === key)).filter(Boolean);
    };
    const isFavourite = (page) => favourites().includes(page);

    function showFavouritesInMenu() {
        menu.querySelectorAll('[data-favourite-item]').forEach((item) => item.remove());
        const items = favourites();
        if (items.length === 0) return;
        const label = document.createElement('li');
        label.className = 'menu-label';
        label.textContent = texts.favourites;
        const links = items.map((page) => {
            const item = document.createElement('li');
            item.dataset.area = page.area;
            item.innerHTML = '<a><div class="parent-icon"><i class="bi bi-star-fill"></i></div><div class="menu-title"></div></a>';
            const link = item.querySelector('a');
            link.href = page.url;
            link.title = page.title;
            if (page.newTab) { link.target = '_blank'; link.rel = 'noopener'; }
            item.querySelector('.menu-title').textContent = page.title;
            return item;
        });
        [label, ...links].forEach((item) => { item.dataset.favouriteItem = ''; });
        menu.prepend(label, ...links);
    }

    function paintStar(button, page) {
        const on = isFavourite(page);
        button.setAttribute('aria-pressed', String(on));
        button.setAttribute('aria-label', `${on ? texts.remove : texts.add}: ${page.title}`);
        button.title = on ? texts.remove : texts.add;
        button.querySelector('i').className = `bi ${on ? 'bi-star-fill' : 'bi-star'}`;
    }

    function paintPageStar() {
        if (!pageStar || !currentPage) return;
        pageStar.hidden = false;
        paintStar(pageStar, currentPage);
    }

    function toggleFavourite(page) {
        const keys = favourites().map((item) => item.key);
        const adding = !keys.includes(page.key);
        saveSetting('favourites', adding ? [...keys, page.key] : keys.filter((key) => key !== page.key));
        showFavouritesInMenu();
        paintPageStar();
        status.textContent = adding ? texts.added : texts.removed;
    }

    // --- results ---
    let records = [];
    let recordState = '';
    let active = -1;

    const options = () => [...list.querySelectorAll('[role=option]')];

    function activate(index) {
        const all = options();
        active = all.length ? (index + all.length) % all.length : -1;
        all.forEach((option, i) => option.setAttribute('aria-selected', String(i === active)));
        if (active < 0) input.removeAttribute('aria-activedescendant');
        else {
            input.setAttribute('aria-activedescendant', all[active].id);
            all[active].scrollIntoView({ block: 'nearest' });
        }
    }

    function row({ title, detail, url, icon, newTab }, page) {
        const item = document.createElement('div');
        item.className = 'qs-row';
        item.setAttribute('role', 'presentation');
        item.innerHTML = '<a role="option" tabindex="-1" aria-selected="false"><i aria-hidden="true"></i><span><strong dir="auto"></strong><small dir="auto"></small></span></a>';
        const link = item.querySelector('a');
        link.href = url;
        link.id = `qs-option-${list.querySelectorAll('[role=option]').length}`;
        if (newTab) { link.target = '_blank'; link.rel = 'noopener'; }
        link.querySelector('i').className = `bi ${icon}`;
        link.querySelector('strong').textContent = title;
        link.querySelector('small').textContent = detail;
        if (page) {
            item.dataset.area = page.area;
            const star = document.createElement('button');
            star.type = 'button';
            star.className = 'qs-star';
            star.innerHTML = '<i aria-hidden="true"></i>';
            paintStar(star, page);
            star.addEventListener('click', () => { toggleFavourite(page); paintStar(star, page); });
            item.append(star);
        }
        return item;
    }

    function group(title, rows) {
        if (rows.length === 0) return;
        const heading = document.createElement('div');
        heading.className = 'qs-heading';
        heading.setAttribute('role', 'presentation');
        heading.textContent = title;
        list.append(heading);
        rows.forEach((make) => list.append(make()));
    }

    function note(text) {
        const item = document.createElement('p');
        item.className = 'qs-note';
        item.textContent = text;
        list.append(item);
    }

    const pageRow = (page) => () => row({ ...page, detail: page.section }, page);

    function render() {
        const query = input.value.trim();
        list.textContent = '';
        if (query === '') {
            const favourite = favourites();
            group(texts.favourites, favourite.map(pageRow));
            if (favourite.length === 0) note(texts.star_help);
            group(texts.pages, pages.filter((page) => !favourite.includes(page)).map(pageRow));
        } else {
            const found = matchPages(pages, query);
            group(texts.pages, found.map(pageRow));
            group(texts.records, records.map((record) => () => row({ ...record, detail: [record.kind, record.detail].filter(Boolean).join(' · '), icon: 'bi-file-person' })));
            if (recordState === 'failed') note(texts.failed);
            else if (query.length < MIN_LENGTH) note(texts.type);
            else if (recordState === 'done' && found.length + records.length === 0) note(texts.empty);
            if (recordState !== 'loading') status.textContent = texts.results.replace(':count', found.length + records.length);
        }
        dialog.classList.toggle('is-loading', recordState === 'loading');
        activate(0);
    }

    let timer;
    let request;
    function search() {
        clearTimeout(timer);
        request?.abort();
        records = [];
        const query = input.value.trim();
        recordState = query.length >= MIN_LENGTH ? 'loading' : '';
        render();
        if (!recordState) return;
        timer = setTimeout(async () => {
            request = new AbortController();
            const { signal } = request;
            try {
                const response = await fetch(`${dialog.dataset.url}?${new URLSearchParams({ q: query })}`, { headers: { Accept: 'application/json' }, signal });
                if (!response.ok) throw new Error(String(response.status));
                records = (await response.json()).data;
                recordState = 'done';
            } catch {
                if (signal.aborted) return;
                recordState = 'failed';
            }
            if (!signal.aborted) render();
        }, 220);
    }

    function open() {
        if (dialog.open) return;
        input.value = '';
        dialog.showModal();
        search();
        input.focus();
    }

    input.addEventListener('input', search);
    input.addEventListener('keydown', (event) => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            activate(active + (event.key === 'ArrowDown' ? 1 : -1));
        } else if (event.key === 'Enter') {
            event.preventDefault();
            options()[active]?.click();
        }
    });
    list.addEventListener('click', (event) => {
        if (event.target.closest('a') && !event.ctrlKey && !event.metaKey) dialog.close();
    });
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.closest('[data-close]')) dialog.close();
    });
    dialog.addEventListener('close', () => {
        // This event arrives late: the window may already be open again with a new search.
        if (dialog.open) return;
        clearTimeout(timer);
        request?.abort();
    });
    // The page's own one-letter shortcuts must not react to typing here.
    dialog.addEventListener('keydown', (event) => event.stopPropagation());

    window.addEventListener('keydown', (event) => {
        // The key's place, not its letter: with an Arabic keyboard K types ن.
        if (event.code !== 'KeyK' || !(event.ctrlKey || event.metaKey) || event.shiftKey || event.altKey) return;
        // In the text editor Ctrl+K adds a link; another open window comes first.
        if (event.target.closest?.('.ql-editor, .ql-container')) return;
        if (!dialog.open && document.querySelector('.modal.show, .swal2-container, dialog[open]')) return;
        event.preventDefault();
        event.stopPropagation();
        if (dialog.open) dialog.close();
        else open();
    }, true);

    document.querySelectorAll('[data-quick-search]').forEach((button) => button.addEventListener('click', open));
    pageStar?.addEventListener('click', () => toggleFavourite(currentPage));
    showFavouritesInMenu();
    paintPageStar();
}

if (typeof document !== 'undefined') {
    const start = () => {
        const dialog = document.getElementById('quickSearch');
        const menu = document.querySelector('.sidebar-wrapper #menu');
        if (dialog && menu) setUp(dialog, menu);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
}

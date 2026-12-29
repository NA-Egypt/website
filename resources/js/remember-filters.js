/**
 * Lists open with the filters people last chose. Choices are remembered in this
 * browser; typed search text only until the tab is closed, because it is often
 * a person's name. Dates are never remembered: last month's list opened by
 * surprise would be misleading. A note always says when filters were put back.
 *
 * Vue tables use components/useRememberedFilters.js. Pages that filter with a
 * form add data-remember-filters="name" to it.
 */
import { readSetting, saveSetting } from './user-store.js';

export function readFilters(name) {
    return { ...readSetting(`filters:${name}`, {}), ...readSetting(`search:${name}`, {}, { tabOnly: true }) };
}

export function saveFilters(name, { choices = {}, search = {} }) {
    const filled = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== '' && value != null));
    saveSetting(`filters:${name}`, filled(choices));
    saveSetting(`search:${name}`, filled(search), { tabOnly: true });
}

/** Puts "Showing your last filters. Show all" before an element. Returns a function that removes it. */
export function showFilterNote(before, onShowAll) {
    const texts = window.naText ?? {};
    const note = document.createElement('div');
    note.className = 'na-filter-note';
    note.setAttribute('role', 'status');
    note.innerHTML = '<i class="bi bi-funnel-fill" aria-hidden="true"></i><span></span><button type="button"></button>';
    note.querySelector('span').textContent = texts.lastFilters ?? 'Showing your last filters.';
    const button = note.querySelector('button');
    button.textContent = texts.showAll ?? 'Show all';
    button.addEventListener('click', () => { note.remove(); onShowAll(); });
    before.before(note);
    return () => note.remove();
}

/**
 * The remembered values that still fit a form: the field exists, the choice is
 * still offered, and it is not what the page shows anyway.
 *
 * @param {Record<string, string>} saved
 * @param {{ name: string, options?: string[] }[]} fields
 */
export function filtersToRestore(saved, fields) {
    return Object.fromEntries(fields
        .filter(({ name, options }) => saved[name] && (!options || options.slice(1).includes(saved[name])))
        .map(({ name }) => [name, saved[name]]));
}

function rememberForm(form) {
    const name = form.dataset.rememberFilters;
    const selects = [...form.querySelectorAll('select[name]')];
    const texts = [...form.querySelectorAll('input[name][type=text], input[name][type=search]')];
    const names = [...selects, ...texts].map((field) => field.name);
    const page = new URL(form.action, window.location.href);

    const save = () => saveFilters(name, {
        // The first option means "all".
        choices: Object.fromEntries(selects.filter((field) => field.selectedIndex > 0).map((field) => [field.name, field.value])),
        search: Object.fromEntries(texts.map((field) => [field.name, field.value.trim()])),
    });
    // Capture: some selects send the form from their own change handler.
    ['input', 'change', 'submit'].forEach((type) => form.addEventListener(type, save, true));

    // A "clear filters" link opens this same list without any filter.
    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('main a[href]');
        if (!link) return;
        const target = new URL(link.href, window.location.href);
        if (target.pathname === page.pathname && !names.some((field) => target.searchParams.has(field))) saveFilters(name, {});
    }, true);

    const justRestored = readSetting(`restored:${name}`, false, { tabOnly: true });
    saveSetting(`restored:${name}`, null, { tabOnly: true });
    if (justRestored) {
        if (!window.location.search) return; // The page dropped the filters: do not try again and again.
        showFilterNote(form, () => {
            saveFilters(name, {});
            window.location.assign(page.pathname);
        });
        return;
    }
    // A link with its own filters (a task, a notification) is shown as it is.
    if (window.location.search) return;

    const restore = filtersToRestore(readFilters(name), [
        ...selects.map((field) => ({ name: field.name, options: [...field.options].map((option) => option.value) })),
        ...texts.map((field) => ({ name: field.name })),
    ]);
    if (Object.keys(restore).length === 0) return;

    saveSetting(`restored:${name}`, true, { tabOnly: true });
    // Without storage there is no note and no protection against a loop, so leave the page as it is.
    if (!readSetting(`restored:${name}`, false, { tabOnly: true })) return;
    window.location.replace(`${page.pathname}?${new URLSearchParams(restore)}`);
}

if (typeof document !== 'undefined') {
    const start = () => document.querySelectorAll('form[data-remember-filters]').forEach(rememberForm);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
}

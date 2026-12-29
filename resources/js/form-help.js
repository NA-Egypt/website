/**
 * Help for every dashboard form:
 * - gives each field a name that tapping and screen readers can use, also for
 *   rows added later;
 * - warns before leaving a form marked data-warn-unsaved with changes in it.
 */
const FIELDS = 'input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea';
let nextId = 0;

const hasName = (field) => field.labels?.length || field.getAttribute('aria-label') || field.getAttribute('aria-labelledby') || field.title;
const clean = (text) => (text ?? '').replace(/\s+/g, ' ').replace(/\*/g, '').trim();
const follows = (a, b) => a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING;

/** Connects a <label> that has no "for" to the first field after it in the same block. */
function connectLabel(label) {
    if (label.querySelector(FIELDS)) return;
    let block = label.parentElement;
    for (let level = 0; block && level < 3 && !block.matches('form, main'); level += 1, block = block.parentElement) {
        const field = [...block.querySelectorAll(FIELDS)].find((item) => follows(label, item));
        if (!field) continue;
        // Tapping a heading must not switch a checkbox on or off.
        const isChoice = field.type === 'checkbox' || field.type === 'radio';
        if (!hasName(field) && (!isChoice || label.parentElement === field.parentElement)) {
            field.id ||= `field-${nextId += 1}`;
            label.htmlFor = field.id;
        }
        return;
    }
}

/** A name for fields without a visible label: table cells, search boxes and filters. */
function nameFor(field) {
    const cell = field.closest('td, th');
    if (cell?.tagName === 'TH') return window.naText?.selectAll;
    if (cell) {
        const row = cell.closest('tr');
        const heading = row.closest('table')?.querySelector('thead tr')?.cells[cell.cellIndex];
        const item = [...row.cells].find((other) => other !== cell && clean(other.textContent).length > 1);
        return clean(`${clean(item?.textContent).slice(0, 80)} ${clean(heading?.textContent)}`);
    }
    if (field.type === 'checkbox' || field.type === 'radio') {
        // A switch in a card: the text of the card names it.
        for (let block = field.parentElement, level = 0; block && level < 3; block = block.parentElement, level += 1) {
            const text = clean(block.textContent);
            if (text) return text.slice(0, 80);
        }
    }
    return clean(field.placeholder) || clean(field.dataset.placeholder) || (field.tagName === 'SELECT' ? clean(field.options[0]?.textContent) : '');
}

export function nameFields(root) {
    root.querySelectorAll('label:not([for])').forEach(connectLabel);
    root.querySelectorAll(FIELDS).forEach((field) => {
        if (hasName(field)) return;
        const name = nameFor(field);
        if (name) field.setAttribute('aria-label', name);
    });
}

/** Everything typed or chosen in a form, including rich text editors. */
function contentOf(form) {
    const fields = [...new FormData(form)].map(([name, value]) => [name, value instanceof File ? `${value.name}${value.size}` : value]);
    const editors = [...form.querySelectorAll('.ql-editor')].map((editor) => editor.innerHTML);
    return JSON.stringify([fields, editors]);
}

function warnBeforeLeaving(form) {
    let before = null;
    let sending = false;
    // Taken at the first touch, when the page's own scripts have finished filling the form.
    const remember = () => { before ??= contentOf(form); };
    ['pointerdown', 'focusin', 'keydown'].forEach((type) => form.addEventListener(type, remember, true));
    // On window, so a page script that stops the form from being sent is seen first.
    window.addEventListener('submit', (event) => {
        if (event.target === form) sending = !event.defaultPrevented;
    });
    window.addEventListener('beforeunload', (event) => {
        if (!sending && before !== null && contentOf(form) !== before) {
            event.preventDefault();
            event.returnValue = true; // older phones
        }
    });
    // Back button after sending: the form is on screen again.
    window.addEventListener('pageshow', () => { sending = false; });
}

function start() {
    const main = document.querySelector('main.page-content');
    if (!main) return;

    let waiting;
    const update = () => { waiting = undefined; nameFields(main); };
    update();
    new MutationObserver(() => { waiting ??= setTimeout(update, 200); }).observe(main, { childList: true, subtree: true });

    main.querySelectorAll('form[data-warn-unsaved]').forEach(warnBeforeLeaving);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
else start();

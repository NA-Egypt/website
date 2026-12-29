/**
 * The dashboard's one "this is what happened" message.
 *
 * <x-flash-messages> renders the message for a page load; scripts call
 * notify() (or window.naNotify) for actions that do not reload the page.
 * Both look the same and share the timing and Undo rules below.
 */
const READ_TIME = 6000;
const UNDO_TIME = 12000;
const MAX_NOTICES = 3;

const container = () => document.getElementById('na-notices');

/** Milliseconds a message stays, or 0 to stay until it is closed. */
export function displayTime({ type = 'success', message = '', canUndo = false } = {}) {
    if (type === 'error' || type === 'warning') return 0;
    return Math.max(canUndo ? UNDO_TIME : READ_TIME, message.length * 80);
}

/** Remembers what an action changed in the summary numbers, so Undo can put it back. */
export function kpiReverter(before, kpis) {
    const changes = Object.keys(before)
        .filter((key) => typeof before[key] === 'number' && before[key] !== kpis[key])
        .map((key) => [key, before[key] - kpis[key]]);
    return () => changes.forEach(([key, change]) => { kpis[key] += change; });
}

function activate(notice) {
    let timer;
    const time = displayTime({
        type: notice.dataset.type,
        message: notice.querySelector('.na-notice-text').textContent.trim(),
        canUndo: Boolean(notice.querySelector('.na-notice-undo')),
    });
    const stop = () => clearTimeout(timer);
    const start = () => {
        stop();
        if (time) timer = setTimeout(() => notice.remove(), time);
    };

    // Someone reading it, or about to press Undo, is not rushed.
    notice.addEventListener('mouseenter', stop);
    notice.addEventListener('mouseleave', start);
    notice.addEventListener('focusin', stop);
    notice.addEventListener('focusout', start);
    notice.querySelector('.na-notice-close').addEventListener('click', () => { stop(); notice.remove(); });
    // One press is one undo.
    notice.querySelector('.na-notice-undo')?.addEventListener('submit', (event) => {
        stop();
        event.currentTarget.querySelector('button').disabled = true;
    });
    start();
}

async function undoInPlace(notice, undoUrl, onUndone) {
    const text = container().dataset;
    try {
        const response = await fetch(undoUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
        });
        if (!response.ok) throw new Error(`Undo failed: ${response.status}`);
        const body = await response.json();
        notice.remove();
        notify({ message: body.message });
    } catch (error) {
        console.error(error);
        notice.remove();
        notify({ type: 'error', message: text.undoFailed });
        return;
    }
    onUndone();
}

/**
 * @param {object} options
 * @param {'success'|'error'|'warning'|'info'} [options.type]
 * @param {string} options.message  Shown as plain text, never as HTML.
 * @param {string} [options.undoUrl]  Adds an Undo button that posts here.
 * @param {Function} [options.onUndone]  Refreshes the list in place. Without it, Undo reloads the page.
 */
export function notify({ type = 'success', message, undoUrl, onUndone }) {
    const box = container();
    if (!box || !message) return;

    const notice = document.getElementById(`na-notice-${type}`).content.firstElementChild.cloneNode(true);
    notice.querySelector('.na-notice-text').textContent = message;

    const undo = notice.querySelector('.na-notice-undo');
    if (undoUrl) {
        undo.action = undoUrl;
        if (onUndone) {
            undo.addEventListener('submit', (event) => {
                event.preventDefault();
                undoInPlace(notice, undoUrl, onUndone);
            });
        }
    } else {
        undo?.remove();
    }

    box.append(notice);
    activate(notice);
    while (box.children.length > MAX_NOTICES) box.firstElementChild.remove();
}

if (typeof window !== 'undefined') {
    window.naNotify = notify;

    const start = () => container()?.querySelectorAll('.na-notice').forEach(activate);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();

    // Coming back with the browser's Back button must not repeat an old message.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) container()?.replaceChildren();
    });
}

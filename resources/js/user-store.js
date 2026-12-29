/**
 * Small personal settings kept in this browser, separately for each account,
 * so people who share a computer do not get each other's.
 */
const keyFor = (name) => `na:${document.body.dataset.userId || 'guest'}:${name}`;

/** @param {{ tabOnly?: boolean }} options tabOnly: forgotten when the tab is closed. */
const storage = (options) => (options?.tabOnly ? window.sessionStorage : window.localStorage);

export function readSetting(name, fallback, options) {
    try {
        return JSON.parse(storage(options).getItem(keyFor(name))) ?? fallback;
    } catch {
        return fallback; // Storage blocked, or not our JSON.
    }
}

export function saveSetting(name, value, options) {
    try {
        const empty = value == null || (typeof value === 'object' && Object.keys(value).length === 0);
        if (empty) storage(options).removeItem(keyFor(name));
        else storage(options).setItem(keyFor(name), JSON.stringify(value));
    } catch {
        // Private mode or full storage: the page works, it just does not remember.
    }
}

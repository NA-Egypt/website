import { getCurrentInstance, onBeforeUnmount, onMounted, watch } from 'vue';
import { readFilters, saveFilters, showFilterNote } from '../remember-filters.js';
import { readSetting, saveSetting } from '../user-store.js';

/**
 * Opens a table with the filters, page size and sorting last used in it.
 * Call it in setup, before the first request.
 *
 * @param {string} name
 * @param {{ search: import('vue').Ref, choices: Record<string, import('vue').Ref>, view: Record<string, import('vue').Ref>, reset: () => void }} table
 */
export function useRememberedFilters(name, { search, choices, view, reset }) {
    const saved = readFilters(name);
    let restored = false;
    for (const [key, filter] of Object.entries({ ...choices, search })) {
        if (['string', 'number'].includes(typeof saved[key]) && saved[key] !== '') {
            filter.value = saved[key];
            restored = true;
        }
    }

    const savedView = readSetting(`view:${name}`, {});
    for (const [key, setting] of Object.entries(view)) {
        if (typeof savedView[key] === typeof setting.value) setting.value = savedView[key];
    }

    const values = (refs) => Object.fromEntries(Object.entries(refs).map(([key, item]) => [key, item.value]));
    let removeNote = () => {};
    watch([search, ...Object.values(choices)], () => {
        saveFilters(name, { choices: values(choices), search: { search: search.value.trim() } });
        // The person has chosen for themselves now.
        removeNote();
    });
    watch(Object.values(view), () => saveSetting(`view:${name}`, values(view)));

    const instance = getCurrentInstance();
    onMounted(() => {
        const table = instance.proxy.$el?.parentElement;
        if (restored && table) removeNote = showFilterNote(table, reset);
    });
    onBeforeUnmount(() => removeNote());
}

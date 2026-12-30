/**
 * Filling in a public form (/f/...): checks answers beside each question, keeps
 * them in this tab until they are sent, and makes sure sending works once.
 * Without this script the form still sends; the server checks everything again.
 */
const form = document.getElementById('public-submission-form');
const text = JSON.parse(form.dataset.text);
const questions = [...form.querySelectorAll('[data-question]')];
const summary = document.getElementById('error-summary');
const button = document.getElementById('submit-btn');
const buttonText = document.getElementById('btn-text');
const buttonLabel = buttonText.textContent;
const NOT_ANSWERS = ['_token', 'submission_token'];

const questionOf = (element) => element.closest('[data-question]');
const show = (element, visible) => element?.classList.toggle('d-none', !visible);

/* ---------- Parts that open with an answer ---------- */

function linkify(value) {
    const holder = document.createElement('div');
    holder.textContent = value;
    return holder.innerHTML.replace(/\b((https?:\/\/|www\.)[^\s<]+)/gi, (url) => {
        const href = url.toLowerCase().startsWith('www.') ? `https://${url}` : url;
        return `<a href="${href}" target="_blank" rel="noopener noreferrer">${url}</a>`;
    });
}

/** Opens or closes "Other", the note of a choice and the details of a "yes". */
function refresh(question, { focus = false } = {}) {
    const chosen = question.querySelector('select, .lookup-value');
    const other = question.querySelector('.other-input');
    if (chosen && other) {
        const wasHidden = other.classList.contains('d-none');
        show(other, chosen.value === '__other__');
        if (focus && wasHidden && chosen.value === '__other__') other.querySelector('input').focus();
    }

    const note = question.querySelector('.select-note-container');
    if (note) {
        const value = chosen.selectedOptions[0]?.dataset.note?.trim() ?? '';
        note.querySelector('.select-note-text').innerHTML = linkify(value);
        show(note, value !== '');
    }

    const details = question.querySelector('.yes-details');
    if (details) show(details, question.querySelector('input[type=radio]:checked')?.value === 'yes');
}

/* ---------- Tables ---------- */

const rowsOf = (table) => [...table.tBodies[0].rows];

/** Numbered in order every time, so two rows never share a number. */
function numberRows(table) {
    const required = 'required' in questionOf(table).dataset;
    rowsOf(table).forEach((row, index) => {
        row.querySelectorAll('input').forEach((input, column) => {
            input.name = `${table.dataset.name}[${index}][${input.dataset.column}]`;
            input.required = required && index === 0 && column === 0;
        });
    });
}

function addRow(table) {
    const row = rowsOf(table)[0].cloneNode(true);
    row.querySelectorAll('input').forEach((input) => {
        input.value = '';
        input.removeAttribute('value');
    });
    table.tBodies[0].append(row);
    numberRows(table);
    return row;
}

function removeRow(row) {
    const table = row.closest('table');
    if (rowsOf(table).length > 1) {
        const next = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        numberRows(table);
        next.querySelector('input').focus();
    } else {
        row.querySelectorAll('input').forEach((input) => { input.value = ''; });
    }
}

/* ---------- Answers kept in this tab ---------- */

const draftKey = form.dataset.draftKey;
let sent = false;
const phones = [];

/** Phone numbers are kept with their country code, so the chosen country is not lost. */
function answers() {
    const data = new FormData(form);
    phones.forEach(({ input, picker }) => data.set(input.name, picker.getNumber() || input.value));
    return [...data].filter(([name]) => !NOT_ANSWERS.includes(name));
}

function saveDraft() {
    if (sent) return;
    try {
        sessionStorage.setItem(draftKey, JSON.stringify(answers()));
    } catch { /* Private mode or full: the form works without it. */ }
}

function readDraft() {
    try {
        return JSON.parse(sessionStorage.getItem(draftKey) ?? 'null');
    } catch {
        return null;
    }
}

function setLookup(hidden, value) {
    hidden.value = value;
    const picker = hidden.parentElement.querySelector('[data-vue-app]');
    // app.js mounts the list after this script, and it starts from this value.
    picker.dataset.value = value;
}

function restore(saved) {
    form.querySelectorAll('table[data-name]').forEach((table) => {
        const rows = saved.filter(([name]) => name.startsWith(`${table.dataset.name}[`)).map(([name]) => Number(name.match(/\[(\d+)\]/)?.[1] ?? 0));
        while (rowsOf(table).length <= Math.max(0, ...rows)) addRow(table);
    });

    const values = new Map();
    saved.forEach(([name, value]) => values.set(name, [...(values.get(name) ?? []), value]));
    form.querySelectorAll('input, select, textarea').forEach((field) => {
        if (NOT_ANSWERS.includes(field.name) || !field.name) return;
        const value = values.get(field.name);
        if (field.type === 'checkbox' || field.type === 'radio') field.checked = value?.includes(field.value) ?? false;
        else if (!value) return;
        else if (field.classList.contains('lookup-value')) setLookup(field, value[0]);
        else field.value = value[0];
    });
    questions.forEach((question) => refresh(question));
}

/* ---------- Checking ---------- */

/** The message for a question that cannot be sent yet, and the field to go to. */
function problemIn(question) {
    const required = 'required' in question.dataset;
    const choose = [text.choose, question.querySelector('input:not([type=hidden]), select, [data-select-trigger]')];

    if (question.dataset.type === 'checkbox') {
        return required && !question.querySelector('input:checked') ? choose : null;
    }
    const lookup = question.querySelector('.lookup-value');
    if (lookup && required && !lookup.value) return choose;

    const other = question.querySelector('.other-input:not(.d-none) input');
    if (other && required && !other.value.trim()) return [text.other, other];

    const invalid = [...question.querySelectorAll('input:not([type=hidden]), select, textarea')].find((field) => !field.checkValidity());
    if (!invalid) return null;
    if (invalid.validity.valueMissing) return [invalid.type === 'radio' || invalid.tagName === 'SELECT' ? text.choose : text.required, invalid];
    return [text[invalid.type] ?? invalid.validationMessage, invalid];
}

function setError(question, message) {
    question.classList.toggle('has-error', message !== '');
    question.querySelector('.question-error').textContent = message;
    question.querySelectorAll('input:not([type=hidden]), select, textarea').forEach((field) => {
        if (message) field.setAttribute('aria-invalid', 'true');
        else field.removeAttribute('aria-invalid');
    });
}

function checkAll() {
    const problems = questions.map((question) => {
        const problem = problemIn(question);
        setError(question, problem?.[0] ?? '');
        return problem && { question, field: problem[1] };
    }).filter(Boolean);

    summary.querySelector('ul').replaceChildren(...problems.map(({ question }) => {
        const item = document.createElement('li');
        const link = document.createElement('a');
        link.href = `#${question.id}`;
        link.textContent = question.dataset.label;
        item.append(link);
        return item;
    }));
    show(summary, problems.length > 0);

    if (problems.length) {
        const { question, field } = problems[0];
        question.scrollIntoView({ block: 'center' });
        field?.focus({ preventScroll: true });
    }
    return problems.length === 0;
}

/* ---------- Phone numbers ---------- */

function setUpPhones() {
    form.querySelectorAll('.phone-input').forEach((input) => {
        const picker = window.intlTelInput(input, {
            initialCountry: 'eg',
            separateDialCode: true,
            preferredCountries: ['eg', 'sa', 'ae', 'kw', 'qa'],
            utilsScript: 'https://cdn.jsdelivr.net/npm/intl-tel-input@23.0.4/build/js/utils.js',
        });
        phones.push({ input, picker });
    });
}

/** Send +20..., or exactly what was typed when the phone library has not fully loaded. */
function completePhones() {
    phones.forEach(({ input, picker }) => {
        input.value = picker.getNumber() || input.value;
    });
}

/* ---------- Sending ---------- */

function setSending(sending) {
    button.disabled = sending;
    buttonText.textContent = sending ? text.sending : buttonLabel;
    show(document.getElementById('btn-spinner'), sending);
}

/** A form open for longer than the session would be refused, so ask for a new token first. */
async function renewSession() {
    const minutesOpen = (Date.now() / 1000 - Number(form.dataset.renderedAt)) / 60;
    // Below zero: this device's clock is wrong, so the age is unknown.
    if (minutesOpen >= -1 && minutesOpen < Number(form.dataset.sessionMinutes) / 2) return;
    try {
        const response = await fetch(form.dataset.tokenUrl, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(8000) });
        const { token } = await response.json();
        if (token) form.elements._token.value = token;
    } catch { /* Send with the token we have. */ }
}

form.noValidate = true; // Our messages are beside the question, in the page's language.

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (button.disabled || !checkAll()) return;
    setSending(true);
    saveDraft(); // In case the connection drops; the thank-you page clears it.
    await renewSession();
    completePhones();
    sent = true;
    form.submit();
});

// Back button after sending: ready to be used again.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    sent = false;
    setSending(false);
});

let saving;
let touched = false;
function changed(target) {
    touched = true;
    const question = questionOf(target);
    if (question?.classList.contains('has-error') && !problemIn(question)) setError(question, '');
    clearTimeout(saving);
    saving = setTimeout(saveDraft, 400);
}

form.addEventListener('input', (event) => changed(event.target));
form.addEventListener('change', (event) => {
    const question = questionOf(event.target);
    if (question) refresh(question, { focus: true });
    changed(event.target);
});
window.addEventListener('pagehide', () => { if (touched) saveDraft(); });

// Chosen in a searchable list.
form.addEventListener('picker-change', (event) => {
    const question = questionOf(event.target);
    question.querySelector('.lookup-value').value = event.detail || '';
    refresh(question, { focus: true });
    changed(event.target);
});

form.addEventListener('click', (event) => {
    const add = event.target.closest('.add-table-row-btn');
    const remove = event.target.closest('.remove-table-row-btn');
    if (add) addRow(add.parentElement.querySelector('table')).querySelector('input').focus();
    if (remove) removeRow(remove.closest('tr'));
    if (add || remove) changed(event.target);
});

document.getElementById('draft-clear').addEventListener('click', () => {
    sent = true; // Do not save it again while leaving.
    try { sessionStorage.removeItem(draftKey); } catch { /* Nothing kept. */ }
    window.location.replace(window.location.pathname);
});

const draft = readDraft();
if ('hasErrors' in form.dataset) {
    // The server sent the answers back with the errors.
    summary.focus();
} else if (draft?.length) {
    restore(draft);
    const notice = document.getElementById('draft-notice');
    show(notice, true);
    notice.classList.add('d-flex');
}
// It can arrive after this script. If it never does, the phone fields stay plain ones.
if (window.intlTelInput) setUpPhones();
else document.getElementById('phone-library')?.addEventListener('load', setUpPhones);

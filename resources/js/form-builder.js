/**
 * The form builder (forms/partials/builder.blade.php): adds, moves, copies and
 * removes questions, and draws the preview. The page itself holds all the data,
 * so saving works the same whatever happens here.
 */
import { confirmAction } from './confirm.js';

const root = document.getElementById('form-builder');
const form = root.closest('form');
const texts = JSON.parse(root.dataset.texts);
const cardList = root.querySelector('[data-cards]');
const phoneSize = window.matchMedia('(max-width: 991.98px)');

const cards = () => [...cardList.children];
const field = (card, name) => card.querySelector(`[data-field="${name}"]`);
const typeOf = (card) => card.querySelector('[data-type-select]').value;
const fill = (text, values) => Object.entries(values).reduce((result, [key, value]) => result.replace(`:${key}`, value), text);
const fromTemplate = (id) => document.getElementById(id).content.firstElementChild.cloneNode(true);

/* ----- Names, numbers and what each type shows ----- */

function refresh() {
    const all = cards();
    all.forEach((card, index) => {
        card.querySelectorAll('[data-field]').forEach((input) => { input.name = `fields[${index}][${input.dataset.field}]`; });
        card.querySelectorAll('[data-choice]').forEach((row, place) => {
            row.querySelectorAll('[data-choice-field]').forEach((input) => { input.name = `fields[${index}][choices][${place}][${input.dataset.choiceField}]`; });
            row.querySelector('[data-action="choice-up"]').disabled = place === 0;
        });
        card.querySelector('[data-number]').textContent = index + 1;
        card.querySelector('[data-title]').textContent = field(card, 'label').value.trim() || texts.untitled;
        const select = card.querySelector('[data-type-select]');
        card.querySelector('[data-type-name]').textContent = select.selectedOptions[0]?.textContent ?? '';
        card.querySelector('[data-action="up"]').disabled = index === 0;
        card.querySelector('[data-action="down"]').disabled = index === all.length - 1;
    });
    root.querySelector('[data-empty]').hidden = all.length > 0;
    document.getElementById('icon-selector-group').hidden = document.getElementById('type').value === 'event_registration';
    const toggleAll = root.querySelector('[data-action="toggle-all"]');
    toggleAll.hidden = all.length < 2;
    toggleAll.textContent = all.some(isOpen) ? texts.collapse_all : texts.expand_all;
    drawPreview();
}

function applyType(card) {
    const type = typeOf(card);
    card.querySelectorAll('[data-show-for]').forEach((part) => { part.hidden = !part.dataset.showFor.split(' ').includes(type); });
    if (['select', 'checkbox', 'table'].includes(type) && !card.querySelector('[data-choice]')) addChoice(card);
}

const isOpen = (card) => !card.querySelector('[data-body]').hidden;

function open(card, yes = true) {
    card.querySelector('[data-body]').hidden = !yes;
    card.querySelector('[data-action="toggle"]').setAttribute('aria-expanded', yes);
}

/* ----- Questions ----- */

function showCard(card, focus = true) {
    open(card);
    card.scrollIntoView({ block: 'nearest' });
    if (focus) field(card, 'label').focus({ preventScroll: true });
}

function addCard(after = null) {
    const card = fromTemplate('builder-card');
    if (after) after.after(card);
    else cardList.append(card);
    applyType(card);
    refresh();
    showCard(card);
    return card;
}

/** A copy is a new question: no answers yet, so its type is free again. */
function duplicate(source) {
    const card = fromTemplate('builder-card');
    card.querySelector('[data-type-select]').value = typeOf(source);
    ['label', 'placeholder', 'description', 'align'].forEach((name) => { field(card, name).value = field(source, name).value; });
    ['required', 'bold', 'italic'].forEach((name) => { field(card, name).checked = field(source, name).checked; });
    source.querySelectorAll('[data-choice]').forEach((row) => {
        addChoice(card, row.querySelector('[data-choice-field="text"]').value, row.querySelector('[data-choice-field="note"]').value);
    });
    source.after(card);
    applyType(card);
    refresh();
    showCard(card);
}

async function remove(card) {
    const count = Number(card.dataset.answers);
    if (count > 0 && !await confirmAction({
        message: texts.remove_answered,
        details: fill(texts.remove_answered_details, { count }),
        confirmText: texts.delete,
    })) return;

    const id = field(card, 'id').value;
    if (id) {
        // The server deletes only what is named here.
        const input = Object.assign(document.createElement('input'), { type: 'hidden', name: 'removed[]', value: id });
        root.querySelector('[data-removed]').append(input);
    }
    const next = card.nextElementSibling ?? card.previousElementSibling;
    card.remove();
    refresh();
    (next?.querySelector('[data-action="toggle"]') ?? root.querySelector('[data-action="add"]'))?.focus();
}

function move(card, button, up) {
    const other = up ? card.previousElementSibling : card.nextElementSibling;
    if (!other) return;
    if (up) other.before(card);
    else other.after(card);
    refresh();
    card.scrollIntoView({ block: 'nearest' });
    (button.disabled ? card.querySelector(`[data-action="${up ? 'down' : 'up'}"]`) : button).focus({ preventScroll: true });
}

/* ----- Choices ----- */

function addChoice(card, text = '', note = '', after = null) {
    const row = fromTemplate('builder-choice');
    row.querySelector('[data-choice-field="text"]').value = text;
    const noteInput = row.querySelector('[data-choice-field="note"]');
    noteInput.value = note;
    noteInput.hidden = typeOf(card) !== 'select';
    if (after) after.after(row);
    else card.querySelector('[data-choices]').append(row);
    return row;
}

const focusChoice = (row) => row?.querySelector('[data-choice-field="text"]').focus();

/* ----- Events ----- */

const actions = {
    add: () => addCard(),
    insert: (card) => addCard(card),
    duplicate,
    remove,
    up: (card, button) => move(card, button, true),
    down: (card, button) => move(card, button, false),
    toggle: (card) => { open(card, !isOpen(card)); refresh(); },
    'toggle-all': () => {
        const yes = !cards().some(isOpen);
        cards().forEach((card) => open(card, yes));
        refresh();
    },
    'choice-add': (card) => { const row = addChoice(card); refresh(); focusChoice(row); },
    'choice-remove': (card, button) => {
        const row = button.closest('[data-choice]');
        const next = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        refresh();
        if (next) focusChoice(next);
        else card.querySelector('[data-action="choice-add"]').focus();
    },
    'choice-up': (card, button) => {
        const row = button.closest('[data-choice]');
        row.previousElementSibling?.before(row);
        refresh();
        focusChoice(row);
    },
    preview: () => showPreview(!root.classList.contains('fb-previewing')),
};

root.addEventListener('click', (event) => {
    const button = event.target.closest('[data-action]');
    if (button) actions[button.dataset.action]?.(button.closest('[data-card]'), button);
});

form.addEventListener('input', refresh);
form.addEventListener('change', (event) => {
    if (event.target.matches('[data-type-select]')) applyType(event.target.closest('[data-card]'));
    refresh();
});

cardList.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || event.isComposing || event.target.tagName !== 'INPUT') return;
    // Enter must not save a live form halfway through a question.
    event.preventDefault();
    const row = event.target.closest('[data-choice]');
    if (!row) return;
    const added = addChoice(row.closest('[data-card]'), '', '', row);
    refresh();
    focusChoice(added);
});

cardList.addEventListener('paste', (event) => {
    if (!event.target.matches('[data-choice-field="text"]')) return;
    const lines = (event.clipboardData?.getData('text') ?? '').split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
    if (lines.length < 2) return;
    event.preventDefault();
    const card = event.target.closest('[data-card]');
    let row = event.target.closest('[data-choice]');
    if (!event.target.value.trim()) event.target.value = lines.shift();
    lines.forEach((line) => { row = addChoice(card, line, '', row); });
    refresh();
    focusChoice(row);
});

// A field with a problem must be on screen for the browser to point at it.
form.addEventListener('invalid', (event) => {
    showPreview(false);
    const card = event.target.closest('[data-card]');
    if (card && !isOpen(card)) open(card);
}, true);

const saveButton = root.querySelector('[data-save]');
form.addEventListener('submit', (event) => {
    if (!event.defaultPrevented) setTimeout(() => { saveButton.disabled = true; });
});
window.addEventListener('pageshow', () => { saveButton.disabled = false; });

/* ----- Preview ----- */

function showPreview(yes) {
    if (root.classList.contains('fb-previewing') === yes) return;
    root.classList.toggle('fb-previewing', yes);
    const button = root.querySelector('[data-action="preview"]');
    button.textContent = yes ? texts.back_to_edit : texts.preview;
    button.setAttribute('aria-pressed', yes);
    if (yes) drawPreview();
    if (phoneSize.matches) root.scrollIntoView({ block: 'start' });
}

/** Text always goes in as text, never as HTML: other people's forms are shown here too. */
function el(tag, className = '', ...content) {
    const node = document.createElement(tag);
    node.className = className;
    node.append(...content);
    return node;
}

function withLinks(text) {
    return text.split(/((?:https?:\/\/|www\.)[^\s<]+)/i).map((part, index) => {
        if (index % 2 === 0) return part;
        const link = el('a', '', part);
        link.href = /^www\./i.test(part) ? `https://${part}` : part;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        return link;
    });
}

function box(tag, placeholder, type) {
    const input = el(tag, 'form-control');
    if (type) input.type = type;
    input.placeholder = placeholder;
    input.disabled = true;
    return input;
}

function option(text, type) {
    const input = el('input', 'form-check-input');
    input.type = type;
    input.disabled = true;
    return el('div', 'fb-preview-option', input, ' ', text);
}

function control(type, choices, placeholder) {
    if (type === 'textarea') return box('textarea', placeholder);
    if (type === 'select') {
        const select = el('select', 'form-select');
        select.setAttribute('aria-label', texts.preview);
        [placeholder || texts.choose, ...choices.map((choice) => choice.text), texts.other].forEach((text) => select.append(new Option(text)));
        const note = el('p', 'fb-preview-note');
        note.hidden = true;
        select.addEventListener('change', (event) => {
            event.stopPropagation(); // Trying the preview changes nothing in the form.
            const text = choices[select.selectedIndex - 1]?.note ?? '';
            note.replaceChildren(...withLinks(text));
            note.hidden = !text;
        });
        select.addEventListener('input', (event) => event.stopPropagation());
        return el('div', '', select, note);
    }
    if (type === 'checkbox') return el('div', '', ...(choices.length ? choices : [{ text: texts.check_item }]).map((choice) => option(choice.text, 'checkbox')));
    if (type === 'yes_no_textbox') return el('div', '', option(texts.yes, 'radio'), option(texts.no, 'radio'), box('textarea', placeholder || texts.details));
    if (type === 'table') {
        const columns = choices.length ? choices.map((choice) => choice.text) : texts.columns;
        const head = el('tr', '', ...columns.map((column) => el('th', 'small', column)));
        const row = el('tr', '', ...columns.map(() => el('td', '', box('input', ''))));
        return el('div', 'table-responsive', el('table', 'table table-sm table-bordered mb-1', el('thead', '', head), el('tbody', '', row)), el('span', 'small text-primary', `+ ${texts.addRow}`));
    }
    if (type === 'phone') {
        const input = box('input', placeholder || '123 456 7890', 'tel');
        input.dir = 'ltr';
        return input;
    }
    const plain = ['number', 'email', 'date'].includes(type) ? type : 'text';
    return box('input', placeholder || (plain === 'text' && type !== 'text' ? texts.choose : ''), plain);
}

function previewOf(card) {
    const type = typeOf(card);
    const label = field(card, 'label').value.trim() || texts.untitled;
    const help = field(card, 'description').value.trim();
    const helpNode = help ? [el('p', 'small text-secondary mb-1', ...withLinks(help))] : [];

    if (type === 'static_text') {
        const text = el('p', 'fb-preview-text', ...withLinks(label));
        const align = field(card, 'align').value;
        text.style.fontWeight = field(card, 'bold').checked ? 'bold' : 'normal';
        text.style.fontStyle = field(card, 'italic').checked ? 'italic' : 'normal';
        text.style.textAlign = align === 'left' ? 'start' : align; // As the public page shows it.
        return text;
    }
    if (type === 'section_header') return el('div', 'fb-preview-section', el('h6', 'fw-bold text-primary mb-1', label), ...helpNode);

    const choices = [...card.querySelectorAll('[data-choice]')].map((row) => ({
        text: row.querySelector('[data-choice-field="text"]').value.trim(),
        note: row.querySelector('[data-choice-field="note"]').value.trim(),
    })).filter((choice) => choice.text);
    const star = field(card, 'required').checked ? [el('span', 'text-danger', ' *')] : [];
    return el('div', 'mb-3', el('div', 'fw-semibold small mb-1', label, ...star), ...helpNode, control(type, choices, field(card, 'placeholder').value.trim()));
}

function drawPreview() {
    if (phoneSize.matches && !root.classList.contains('fb-previewing')) return;
    const part = (name) => root.querySelector(`[data-preview="${name}"]`);
    const type = document.getElementById('type');
    const hasIcon = type.value !== 'event_registration';
    part('icon').className = `bi ${document.getElementById('settings_icon').value}`;
    part('icon').hidden = !hasIcon;
    part('title').textContent = document.getElementById('title').value.trim() || texts.preview_title;
    part('subtitle').textContent = document.getElementById('settings_subtitle').value.trim();
    part('type').textContent = type.selectedOptions[0].textContent;
    const all = cards();
    part('fields').replaceChildren(...(all.length ? all.map(previewOf) : [el('p', 'text-center text-secondary', texts.preview_empty)]));
}
phoneSize.addEventListener('change', drawPreview);

/* ----- Start ----- */

refresh();
root.querySelector('[data-builder-errors]')?.focus();

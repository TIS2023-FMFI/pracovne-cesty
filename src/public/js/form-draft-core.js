/**
 * Form draft core: what of a form is worth remembering, how it is put back, and where it is kept.
 * It reads and writes only plain properties of the fields (name, type, value, checked, disabled, dataset,
 * options of a multiple choice),
 * so it runs the same on real form elements and in tests without a browser.
 */

// Not kept: files and passwords never, buttons and hidden fields are not typed in, fieldsets and outputs
// have no value of their own.
const SKIPPED_TYPES = new Set(['file', 'password', 'hidden', 'submit', 'button', 'reset', 'image', 'fieldset', 'output']);
const STORAGE_PREFIX = 'cesty-draft:';
const KEPT_FOR_MS = 14 * 24 * 60 * 60 * 1000;

// A page marks helper fields (e.g. "tick all breakfasts") with data-form-draft-skip: restoring them would
// make the page re-tick the fields they control and overwrite what the draft just put back.
const isMarkedToSkip = (field) => field.dataset?.formDraftSkip !== undefined;
const isRemembered = (field) => field.name && !field.disabled && !SKIPPED_TYPES.has(field.type) && !isMarkedToSkip(field);
const isTickable = (field) => field.type === 'checkbox' || field.type === 'radio';
const isMultipleChoice = (field) => field.type === 'select-multiple';
// options is an HTMLOptionsCollection in the browser, not an array
const optionsOf = (field) => Array.from(field.options);
const chosenOptions = (field) => optionsOf(field).filter((option) => option.selected).map((option) => option.value);

/**
 * Values of the remembered fields: text as a string, a checkbox group as the list of ticked values,
 * a multiple choice as the list of chosen values.
 */
export function captureFields(fields) {
    const values = {};
    for (const field of fields.filter(isRemembered)) {
        if (field.type === 'checkbox') {
            values[field.name] ??= [];
            if (field.checked) values[field.name].push(field.value);
        } else if (field.type === 'radio') {
            if (field.checked) values[field.name] = field.value;
        } else if (isMultipleChoice(field)) {
            values[field.name] = chosenOptions(field);
        } else {
            values[field.name] = field.value;
        }
    }
    return values;
}

/** The state a field would have with the draft applied, or undefined when the draft does not cover it. */
function draftedState(field, values) {
    if (!Object.hasOwn(values, field.name)) return undefined;
    const value = values[field.name];
    if (field.type === 'checkbox') return Array.isArray(value) && value.includes(field.value);
    if (field.type === 'radio') return value === field.value;
    if (isMultipleChoice(field)) return Array.isArray(value) ? value : [];
    return value;
}

function currentState(field) {
    if (isTickable(field)) return field.checked;
    if (isMultipleChoice(field)) return chosenOptions(field);
    return field.value;
}

/** Lists of chosen values are equal when they hold the same values, in whatever order. */
function sameState(first, second) {
    if (Array.isArray(first) && Array.isArray(second)) {
        return first.length === second.length && first.every((value) => second.includes(value));
    }
    return first === second;
}

function fieldsTheDraftChanges(fields, values) {
    return fields.filter(isRemembered).filter((field) => {
        const drafted = draftedState(field, values);
        return drafted !== undefined && !sameState(drafted, currentState(field));
    });
}

/** Puts the draft into the form; returns the changed fields so the caller can announce the change. */
export function applyFields(fields, values) {
    const changed = fieldsTheDraftChanges(fields, values);
    for (const field of changed) {
        const drafted = draftedState(field, values);
        if (isTickable(field)) field.checked = drafted;
        else if (isMultipleChoice(field)) optionsOf(field).forEach((option) => { option.selected = drafted.includes(option.value); });
        else field.value = drafted;
    }
    return changed;
}

export function differsFrom(fields, values) {
    return fieldsTheDraftChanges(fields, values).length > 0;
}

/**
 * Drafts in the browser's storage. Storage may be full, blocked or damaged (private windows,
 * cleared site data); a draft is a convenience, so every failure just means "no draft".
 */
export class DraftStore {
    constructor(storage, now = Date.now) {
        this.storage = storage;
        this.now = now;
    }

    save(key, values) {
        this.#attempt(() => this.storage.setItem(STORAGE_PREFIX + key, JSON.stringify({ values, savedAt: this.now() })));
    }

    load(key) {
        const draft = this.#attempt(() => JSON.parse(this.storage.getItem(STORAGE_PREFIX + key)));
        if (!draft || typeof draft.values !== 'object' || typeof draft.savedAt !== 'number') return null;
        if (this.now() - draft.savedAt > KEPT_FOR_MS) {
            this.remove(key);
            return null;
        }
        return draft;
    }

    remove(key) {
        this.#attempt(() => this.storage.removeItem(STORAGE_PREFIX + key));
    }

    /** On logout: the next person at a shared computer must not see what this one typed. */
    forgetAll() {
        this.#attempt(() => {
            const keys = [];
            for (let i = 0; i < this.storage.length; i++) keys.push(this.storage.key(i));
            keys.filter((key) => key?.startsWith(STORAGE_PREFIX)).forEach((key) => this.storage.removeItem(key));
        });
    }

    #attempt(action) {
        try {
            return action();
        } catch {
            return null;
        }
    }
}

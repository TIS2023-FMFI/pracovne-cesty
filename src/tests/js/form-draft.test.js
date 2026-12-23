import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

/**
 * The page side of the form draft on a minimal stand-in for the browser: what happens to a stored draft when the
 * form is submitted, saved and shown again. Every visit loads the script anew, as a browser does.
 */
const KEY = 'trip-427-5';
const STORED = `cesty-draft:${KEY}`;

let visits = 0;
let local;
let session;

beforeEach(() => {
    local = storage();
    session = storage();
});

function storage() {
    const items = new Map();
    return {
        get length() { return items.size; },
        key: (index) => [...items.keys()][index] ?? null,
        getItem: (key) => items.get(key) ?? null,
        setItem: (key, value) => items.set(key, value),
        removeItem: (key) => items.delete(key),
    };
}

/** Like a real field: disabled is only its own attribute, :disabled also sees a disabled fieldset around it. */
const conclusion = (value, { inDisabledFieldset = false } = {}) => ({
    name: 'conclusion', type: 'textarea', value, disabled: false, dataset: {},
    matches: (selector) => selector === ':disabled' && inDisabledFieldset,
    dispatchEvent: () => true,
});

async function visit(field, { saved = false } = {}) {
    const listeners = {};
    const page = { banner: null };
    const form = {
        elements: [field],
        dataset: { formDraft: KEY },
        addEventListener: (type, listener) => (listeners[type] ??= []).push(listener),
        before: (banner) => { page.banner = banner; },
    };
    const element = () => ({ setAttribute() {}, addEventListener() {}, append() {}, remove() {} });
    globalThis.window = { localStorage: local, sessionStorage: session, addEventListener() {} };
    globalThis.document = {
        readyState: 'complete',
        visibilityState: 'visible',
        body: { hasAttribute: (name) => saved && name === 'data-form-draft-saved' },
        createElement: element,
        addEventListener() {},
        querySelectorAll: (selector) => (selector === 'form[data-form-draft]' ? [form] : []),
    };

    await import(`../../public/js/form-draft.js?visit=${++visits}`);
    await new Promise((resolve) => setTimeout(resolve, 5));

    page.submit = () => (listeners.submit ?? []).forEach((listener) => listener());
    return page;
}

const storeDraft = (value) => local.setItem(STORED, JSON.stringify({ values: { conclusion: value }, savedAt: Date.now() }));

test('a saved form forgets its draft', async () => {
    const page = await visit(conclusion('Hotová správa'));
    page.submit();
    assert.notEqual(local.getItem(STORED), null);

    await visit(conclusion('Hotová správa'), { saved: true });

    assert.equal(local.getItem(STORED), null);
});

test('a form that was not saved keeps its draft', async () => {
    (await visit(conclusion('Rozpísaná správa'))).submit();

    const page = await visit(conclusion(''));

    assert.notEqual(page.banner, null);
    assert.notEqual(local.getItem(STORED), null);
});

test('a draft offered but neither restored nor discarded is forgotten once the form is saved', async () => {
    storeDraft('Rozpísaná správa');
    const page = await visit(conclusion('Napísané nanovo'));
    assert.notEqual(page.banner, null);
    page.submit();

    const next = await visit(conclusion('Napísané nanovo'), { saved: true });

    assert.equal(next.banner, null);
    assert.equal(local.getItem(STORED), null);
});

test('submitting without deciding does not overwrite the offered draft, the save may still fail', async () => {
    storeDraft('Rozpísaná správa');
    (await visit(conclusion('Napísané nanovo'))).submit();

    assert.equal(JSON.parse(local.getItem(STORED)).values.conclusion, 'Rozpísaná správa');
});

test('a draft is not offered to a form that is closed for changes', async () => {
    storeDraft('Rozpísaná správa');

    const page = await visit(conclusion('Podaná správa', { inDisabledFieldset: true }));

    assert.equal(page.banner, null);
});

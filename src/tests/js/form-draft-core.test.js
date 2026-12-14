import { test } from 'node:test';
import assert from 'node:assert/strict';
import { captureFields, applyFields, differsFrom, DraftStore } from '../../public/js/form-draft-core.js';

// Plain objects stand in for form elements: the core reads and writes only these properties.
const text = (name, value = '') => ({ name, type: 'text', value, disabled: false });
const box = (name, value, checked = false) => ({ name, type: 'checkbox', value, checked, disabled: false });
const radio = (name, value, checked = false) => ({ name, type: 'radio', value, checked, disabled: false });

test('captures what the user typed, ticked and chose', () => {
    const fields = [
        text('place', 'Brno'),
        { name: 'purpose_details', type: 'textarea', value: 'Konferencia', disabled: false },
        { name: 'country_id', type: 'select-one', value: '7', disabled: false },
        box('contributions[]', '1', true), box('contributions[]', '2'), box('contributions[]', '3', true),
        box('no_breakfast_1', 'on', true),
        radio('trip_type', '0'), radio('trip_type', '1', true),
    ];

    assert.deepEqual(captureFields(fields), {
        place: 'Brno',
        purpose_details: 'Konferencia',
        country_id: '7',
        'contributions[]': ['1', '3'],
        no_breakfast_1: ['on'],
        trip_type: '1',
    });
});

test('leaves out files, passwords, hidden and disabled fields and nameless ones', () => {
    const fields = [
        { name: 'upload_name', type: 'file', value: 'C:\\fakepath\\a.pdf', disabled: false },
        { name: 'password', type: 'password', value: 'secret', disabled: false },
        { name: '_token', type: 'hidden', value: 'csrf', disabled: false },
        { ...text('sofia_id', '2026/1'), disabled: true },
        text('', 'orphan'),
        { name: 'save', type: 'submit', value: '1', disabled: false },
        text('place', 'Brno'),
    ];

    assert.deepEqual(captureFields(fields), { place: 'Brno' });
});

test('leaves out elements without a value of their own: fieldsets and outputs', () => {
    const fields = [
        { name: 'section', type: 'fieldset', value: undefined, disabled: false },
        { name: 'total', type: 'output', value: '10', disabled: false },
        text('place', 'Brno'),
    ];

    assert.deepEqual(captureFields(fields), { place: 'Brno' });
});

const multiple = (name, chosen, all) => ({
    name, type: 'select-multiple', disabled: false,
    options: all.map((value) => ({ value, selected: chosen.includes(value) })),
});

test('a multiple choice (companions) is remembered as the list of chosen values', () => {
    assert.deepEqual(captureFields([multiple('companions[]', ['4', '9'], ['2', '4', '9'])]), { 'companions[]': ['4', '9'] });
    assert.deepEqual(captureFields([multiple('companions[]', [], ['2'])]), { 'companions[]': [] });
});

test('a draft that does not know a multiple choice leaves it alone', () => {
    const companions = multiple('companions[]', ['2'], ['2', '4']);

    assert.deepEqual(applyFields([companions], { place: 'Brno' }), []);
    assert.equal(companions.options[0].selected, true);
});

test('a multiple choice is restored option by option', () => {
    const companions = multiple('companions[]', ['2'], ['2', '4', '9']);

    assert.deepEqual(applyFields([companions], { 'companions[]': ['4', '9'] }), [companions]);
    assert.deepEqual(companions.options.map((option) => option.selected), [false, true, true]);
    assert.equal(differsFrom([companions], { 'companions[]': ['4', '9'] }), false);
});

test('leaves out helper fields the page marks as not worth remembering', () => {
    const allBreakfasts = { ...box('allBreakfast', 'allBreakfast', true), dataset: { formDraftSkip: '' } };

    assert.deepEqual(captureFields([allBreakfasts, box('b1', 'on', true)]), { b1: ['on'] });
    assert.deepEqual(applyFields([allBreakfasts], { allBreakfast: [] }), []);
});

test('an unticked checkbox group is remembered as empty, so restoring unticks it', () => {
    assert.deepEqual(captureFields([box('no_lunch_2', 'on')]), { no_lunch_2: [] });
});

test('applies a draft and reports which fields changed', () => {
    const place = text('place', 'Brno');
    const first = box('contributions[]', '1', true);
    const second = box('contributions[]', '2');
    const domestic = radio('trip_type', '0', true);
    const foreign = radio('trip_type', '1');
    const untouched = text('event_url', 'https://a.sk');

    const changed = applyFields([place, first, second, domestic, foreign, untouched], {
        place: 'Viedeň', 'contributions[]': ['2'], trip_type: '1', event_url: 'https://a.sk',
    });

    assert.equal(place.value, 'Viedeň');
    assert.deepEqual([first.checked, second.checked], [false, true]);
    assert.deepEqual([domestic.checked, foreign.checked], [false, true]);
    assert.deepEqual(changed, [place, first, second, domestic, foreign]);
});

test('a draft does not touch fields it does not know or the page has made read-only', () => {
    const later = text('purpose_details', 'z formulára');
    const locked = { ...text('sofia_id', '2026/1'), disabled: true };

    assert.deepEqual(applyFields([later, locked], { sofia_id: 'iné' }), []);
    assert.equal(later.value, 'z formulára');
    assert.equal(locked.value, '2026/1');
});

test('a draft differs from the form only when some remembered value differs', () => {
    const fields = [text('place', 'Brno'), box('no_dinner_1', 'on', true)];

    assert.equal(differsFrom(fields, { place: 'Brno', no_dinner_1: ['on'] }), false);
    assert.equal(differsFrom(fields, { place: 'Brno', no_dinner_1: [] }), true);
    assert.equal(differsFrom(fields, { place: 'Praha' }), true);
    assert.equal(differsFrom(fields, { gone: 'x' }), false);
});

class MemoryStorage {
    items = new Map();
    get length() { return this.items.size; }
    key(index) { return [...this.items.keys()][index] ?? null; }
    getItem(key) { return this.items.has(key) ? this.items.get(key) : null; }
    setItem(key, value) { this.items.set(key, String(value)); }
    removeItem(key) { this.items.delete(key); }
}

const DAY = 24 * 60 * 60 * 1000;

test('a saved draft is loaded back with the time it was written', () => {
    const store = new DraftStore(new MemoryStorage(), () => 1000);

    store.save('trip-new-5', { place: 'Brno' });

    assert.deepEqual(store.load('trip-new-5'), { values: { place: 'Brno' }, savedAt: 1000 });
    assert.equal(store.load('trip-new-6'), null);
});

test('a draft older than two weeks is forgotten', () => {
    const storage = new MemoryStorage();
    let now = 0;
    const store = new DraftStore(storage, () => now);
    store.save('trip-new-5', { place: 'Brno' });

    now = 14 * DAY + 1;

    assert.equal(store.load('trip-new-5'), null);
    assert.equal(storage.length, 0);
});

test('removing one draft keeps the others; forgetting all removes only drafts', () => {
    const storage = new MemoryStorage();
    storage.setItem('unrelated', 'keep');
    const store = new DraftStore(storage, () => 0);
    store.save('trip-new-5', { place: 'A' });
    store.save('trip-9-5', { place: 'B' });

    store.remove('trip-new-5');
    assert.equal(store.load('trip-new-5'), null);
    assert.notEqual(store.load('trip-9-5'), null);

    store.forgetAll();
    assert.equal(store.load('trip-9-5'), null);
    assert.equal(storage.getItem('unrelated'), 'keep');
});

test('a damaged or unavailable storage never breaks the form', () => {
    const damaged = new MemoryStorage();
    damaged.setItem('cesty-draft:trip-new-5', '{not json');
    assert.equal(new DraftStore(damaged, () => 0).load('trip-new-5'), null);

    const blocked = {
        get length() { throw new Error('SecurityError'); },
        key() { throw new Error('SecurityError'); },
        getItem() { throw new Error('SecurityError'); },
        setItem() { throw new Error('QuotaExceededError'); },
        removeItem() { throw new Error('SecurityError'); },
    };
    const store = new DraftStore(blocked, () => 0);
    assert.doesNotThrow(() => store.save('trip-new-5', { place: 'A' }));
    assert.equal(store.load('trip-new-5'), null);
    assert.doesNotThrow(() => store.remove('trip-new-5'));
    assert.doesNotThrow(() => store.forgetAll());
});

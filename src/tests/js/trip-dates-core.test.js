import { test } from 'node:test';
import assert from 'node:assert/strict';
import { EndDateSuggestion } from '../../public/js/trip-dates-core.js';

test('an empty end date gets the day of the start', () => {
    assert.equal(new EndDateSuggestion().endFor('2026-12-10', ''), '2026-12-10');
});

test('an end date the user chose stays', () => {
    assert.equal(new EndDateSuggestion().endFor('2026-12-10', '2026-12-12'), '2026-12-12');
});

test('a suggested end date the user did not touch follows a corrected start', () => {
    const suggestion = new EndDateSuggestion();
    const end = suggestion.endFor('2026-12-12', '');

    assert.equal(suggestion.endFor('2026-12-10', end), '2026-12-10');
});

test('a suggested end date the user changed no longer follows the start', () => {
    const suggestion = new EndDateSuggestion();
    suggestion.endFor('2026-12-12', '');

    assert.equal(suggestion.endFor('2026-12-10', '2026-12-15'), '2026-12-15');
});

test('an end date the user changed stays chosen even when the start later reaches the same day', () => {
    const suggestion = new EndDateSuggestion();
    suggestion.endFor('2026-12-12', '');
    suggestion.endFor('2026-12-10', '2026-12-15');

    assert.equal(suggestion.endFor('2026-12-11', '2026-12-12'), '2026-12-12');
});

test('a year still being typed (0002, 0020, 0202) or a cleared start suggests nothing', () => {
    const suggestion = new EndDateSuggestion();

    for (const start of ['0002-12-10', '0020-12-10', '0202-12-10', '']) {
        assert.equal(suggestion.endFor(start, ''), '');
    }
    assert.equal(suggestion.endFor('2026-12-10', ''), '2026-12-10');
});

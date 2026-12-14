/** New trip form: once the start date is filled in, an empty end date gets the same day. */
import { EndDateSuggestion } from './trip-dates-core.js';

const start = document.getElementById('datetime_start_date');
const end = document.getElementById('datetime_end_date');
const hint = document.querySelector('[data-end-date-hint]');
const suggestion = new EndDateSuggestion();

start.addEventListener('change', () => {
    const suggestedEnd = suggestion.endFor(start.value, end.value);
    if (suggestedEnd === end.value) return;

    end.value = suggestedEnd;
    hint.classList.remove('d-none');
    // Alpine (x-model) and the form draft learn about the value as if it was typed
    end.dispatchEvent(new Event('input', { bubbles: true }));
});

end.addEventListener('change', () => hint.classList.add('d-none'));

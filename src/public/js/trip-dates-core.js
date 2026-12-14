/** While the year is being typed the browser already reports 0002, 0020 and 0202. */
const EARLIEST_PLAUSIBLE_DATE = '2000-01-01';

const isCompleteDate = (date) => date >= EARLIEST_PLAUSIBLE_DATE;

/**
 * Suggests that a trip ends on the day it starts. A suggestion the user has not touched follows a corrected
 * start; a date the user chose is never changed. Dates are the "Y-m-d" values of date inputs.
 */
export class EndDateSuggestion {
    #suggested = null;

    endFor(start, end) {
        if (end !== '' && end !== this.#suggested) {
            this.#suggested = null;
            return end;
        }
        if (!isCompleteDate(start)) return end;

        this.#suggested = start;
        return start;
    }
}

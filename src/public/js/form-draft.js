/**
 * Keeps a half-filled trip form in the browser (UX 7.2, finding F8): a lost session, a too large upload
 * or a click away no longer throws the typing away. The page marks the form with data-form-draft="<key>",
 * the page after a successful save carries data-form-draft-saved, the logout form data-form-draft-logout.
 */
import { captureFields, applyFields, differsFrom, DraftStore } from './form-draft-core.js';

const SAVE_DELAY_MS = 500;
const SUBMITTED_KEY = 'cesty-draft-submitted';

const store = new DraftStore(safeStorage(() => window.localStorage));
const session = safeStorage(() => window.sessionStorage);

// Clicking "log out" blurs the field being typed in, which fires one more change and a save on the way out;
// once the user logs out nothing may be written again.
let loggingOut = false;

function safeStorage(open) {
    try {
        return open();
    } catch {
        return null;
    }
}

function attempt(action) {
    try {
        return action();
    } catch {
        return null;
    }
}

// A filed report is locked by disabled fieldsets; :disabled sees them, the field's own disabled property does not.
const fieldsOf = (form) => Array.from(form.elements).filter((field) => !field.matches(':disabled'));

/** After a submission the next page decides: saved means the draft is done, anything else keeps it. */
function settleLastSubmission() {
    const submittedKey = attempt(() => session.getItem(SUBMITTED_KEY));
    attempt(() => session.removeItem(SUBMITTED_KEY));
    if (submittedKey && document.body.hasAttribute('data-form-draft-saved')) {
        store.remove(submittedKey);
    }
}

function rememberWhileTyping(form, key) {
    let timer = null;
    const save = () => {
        clearTimeout(timer);
        timer = null;
        if (loggingOut) return;
        store.save(key, captureFields(fieldsOf(form)));
    };
    const saveSoon = () => {
        clearTimeout(timer);
        timer = setTimeout(save, SAVE_DELAY_MS);
    };
    const saveIfPending = () => {
        if (timer !== null) save();
    };

    form.addEventListener('input', saveSoon);
    form.addEventListener('change', saveSoon);
    // A phone may drop the page without a warning; write the last keystrokes before it goes.
    window.addEventListener('pagehide', saveIfPending);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') saveIfPending();
    });
    form.addEventListener('submit', save);
}

/** Also while a draft is only offered: once the form is saved, the draft nobody decided about is out of date. */
function rememberSubmission(form, key) {
    form.addEventListener('submit', () => attempt(() => session.setItem(SUBMITTED_KEY, key)));
}

function announce(fields) {
    // The page reacts to user input (sections that open, x-model); let it see the restored values.
    for (const field of fields) {
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function formatSavedAt(savedAt) {
    const moment = new Date(savedAt);
    const time = moment.toLocaleTimeString('sk-SK', { hour: '2-digit', minute: '2-digit' });
    return `${moment.getDate()}. ${moment.getMonth() + 1}. ${moment.getFullYear()} ${time}`;
}

/** The draft stays as it is until the user decides; then the form is remembered again from what it holds. */
function offerRestore(form, key, draft, onDecided) {
    const banner = document.createElement('div');
    banner.className = 'alert alert-warning d-flex flex-wrap align-items-center';
    banner.setAttribute('role', 'alert');

    const text = document.createElement('span');
    text.className = 'mr-3 mb-1';
    text.textContent = `Máte tu rozpísané neuložené údaje z ${formatSavedAt(draft.savedAt)}. `
        + 'Prílohu bude treba vybrať znova.';

    const restore = document.createElement('button');
    restore.type = 'button';
    restore.className = 'btn btn-sm btn-dark mr-2 mb-1';
    restore.textContent = 'Obnoviť rozpísané údaje';
    restore.addEventListener('click', () => {
        announce(applyFields(fieldsOf(form), draft.values));
        banner.remove();
        onDecided();
    });

    const discard = document.createElement('button');
    discard.type = 'button';
    discard.className = 'btn btn-sm btn-outline-dark mb-1';
    discard.textContent = 'Zahodiť';
    discard.addEventListener('click', () => {
        store.remove(key);
        banner.remove();
        onDecided();
    });

    banner.append(text, restore, discard);
    form.before(banner);
}

function watch(form) {
    const key = form.dataset.formDraft;
    rememberSubmission(form, key);
    const draft = store.load(key);
    if (draft && differsFrom(fieldsOf(form), draft.values)) {
        // Typing before choosing must not overwrite the offered draft with a nearly empty form.
        offerRestore(form, key, draft, () => rememberWhileTyping(form, key));
    } else {
        rememberWhileTyping(form, key);
    }
}

function start() {
    settleLastSubmission();
    document.querySelectorAll('form[data-form-draft]').forEach(watch);
    document.querySelectorAll('form[data-form-draft-logout]').forEach((form) => {
        form.addEventListener('submit', () => {
            loggingOut = true;
            store.forgetAll();
        });
    });
}

// Compare with the form only after the page's own scripts (Alpine) have set their initial values.
if (document.readyState === 'complete') {
    setTimeout(start, 0);
} else {
    window.addEventListener('load', () => setTimeout(start, 0));
}

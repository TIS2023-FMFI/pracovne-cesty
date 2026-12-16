/** What the uploads on the trip page (receipts, attachment) share: the request, its error text and a list item. */

import { t } from './translate.js';

const csrfToken = () => document.querySelector('input[name="_token"]')?.value ?? '';

export async function send(url, options) {
    const response = await fetch(url, {
        ...options,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), ...(options.headers ?? {}) },
        credentials: 'same-origin',
    });
    const body = response.status === 204 ? null : await response.json().catch(() => null);
    return { ok: response.ok, status: response.status, body };
}

/** The first validation message of the answer, or a general one. */
export function messageOf(answer, { forbidden, failed }) {
    const errors = answer.body?.errors;
    if (errors) return Object.values(errors).flat()[0];
    if (answer.status === 413) return t('Súbor je príliš veľký.');
    if (answer.status === 403) return forbidden;
    if ([401, 419].includes(answer.status)) return t('Platnosť prihlásenia vypršala. Obnovte stránku a skúste to znova.');
    return failed;
}

/** A line of a file list: a paper clip and a link to the file. */
export function fileItem({ url, name }) {
    const item = document.createElement('li');
    item.className = 'd-flex align-items-center mb-1';

    const icon = document.createElement('i');
    icon.className = 'fa fa-paperclip mr-2';
    icon.setAttribute('aria-hidden', 'true');

    const link = document.createElement('a');
    link.href = url;
    link.textContent = name;

    item.append(icon, link);
    return item;
}

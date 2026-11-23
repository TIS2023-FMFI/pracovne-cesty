/**
 * Expense receipts on the trip page (release 1.8): a chosen file is uploaded at once and added to the list of
 * its expense; "Odstrániť" removes it at once. The trip form is not sent, so nothing typed in it is lost and
 * the state of the trip does not change. Each block is marked data-expense-receipts by the page.
 */

const csrfToken = () => document.querySelector('input[name="_token"]')?.value ?? '';

async function send(url, options) {
    const response = await fetch(url, {
        ...options,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), ...(options.headers ?? {}) },
        credentials: 'same-origin',
    });
    const body = response.status === 204 ? null : await response.json().catch(() => null);
    return { ok: response.ok, status: response.status, body };
}

/** The first validation message of the answer, or a general one. */
function messageOf(answer) {
    const errors = answer.body?.errors;
    if (errors) return Object.values(errors).flat()[0];
    if (answer.status === 413) return 'Súbor je príliš veľký.';
    if (answer.status === 403) return 'Doklady k tejto ceste už meniť nemôžete.';
    if (answer.status === 419) return 'Platnosť prihlásenia vypršala. Obnovte stránku a skúste to znova.';
    return 'Doklad sa nepodarilo uložiť. Skúste to znova.';
}

function receiptItem(receipt, canManage) {
    const item = document.createElement('li');
    item.className = 'd-flex align-items-center mb-1';
    item.dataset.receipt = '';

    const icon = document.createElement('i');
    icon.className = 'fa fa-paperclip mr-2';
    icon.setAttribute('aria-hidden', 'true');

    const link = document.createElement('a');
    link.href = receipt.url;
    link.textContent = receipt.name;

    item.append(icon, link);
    if (canManage) {
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-link btn-sm text-danger p-0 ml-2';
        remove.dataset.deleteUrl = receipt.deleteUrl;
        remove.setAttribute('aria-label', `Odstrániť doklad ${receipt.name}`);
        remove.textContent = 'Odstrániť';
        item.append(remove);
    }
    return item;
}

function watch(block) {
    const list = block.querySelector('[data-receipt-list]');
    const input = block.querySelector('[data-receipt-input]');
    const status = block.querySelector('[data-receipt-status]');
    const error = block.querySelector('[data-receipt-error]');
    const canManage = block.dataset.canManage === '1';

    const showStatus = (text) => {
        if (!status) return;
        status.textContent = text;
        status.classList.toggle('d-none', text === '');
    };
    const showError = (text) => { if (error) error.textContent = text; };

    input?.addEventListener('change', async () => {
        if (input.files.length === 0) return;
        const data = new FormData();
        data.append('kind', block.dataset.kind);
        Array.from(input.files).forEach((file) => data.append('files[]', file));
        showError('');
        showStatus('Nahrávam…');
        input.disabled = true;

        const answer = await send(block.dataset.uploadUrl, { method: 'POST', body: data }).catch(() => ({ ok: false, status: 0 }));

        input.disabled = false;
        input.value = ''; // the next choice adds to the list instead of replacing this one
        showStatus('');
        if (!answer.ok) {
            showError(messageOf(answer));
            return;
        }
        list.replaceChildren(...answer.body.receipts.map((receipt) => receiptItem(receipt, canManage)));
    });

    list.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-delete-url]');
        if (!button || !window.confirm('Odstrániť doklad?')) return;
        button.disabled = true;
        showError('');

        const answer = await send(button.dataset.deleteUrl, { method: 'DELETE' }).catch(() => ({ ok: false, status: 0 }));

        if (!answer.ok) {
            button.disabled = false;
            showError(messageOf(answer));
            return;
        }
        button.closest('[data-receipt]').remove();
    });
}

document.querySelectorAll('[data-expense-receipts]').forEach(watch);

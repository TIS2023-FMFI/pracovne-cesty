/**
 * Expense receipts on the trip page (release 1.8): a chosen file is uploaded at once and added to the list of
 * its expense; "Odstrániť" removes it at once. The trip form is not sent, so nothing typed in it is lost and
 * the state of the trip does not change. Each block is marked data-expense-receipts by the page.
 */

import { t } from './translate.js';
import { send, messageOf, fileItem } from './file-upload.js';

const TEXTS = {
    forbidden: t('Doklady k tejto ceste už meniť nemôžete.'),
    failed: t('Doklad sa nepodarilo uložiť. Skúste to znova.'),
};

function receiptItem(receipt, canManage) {
    const item = fileItem(receipt);
    item.dataset.receipt = '';

    if (canManage) {
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-link btn-sm text-danger p-0 ml-2';
        remove.dataset.deleteUrl = receipt.deleteUrl;
        remove.setAttribute('aria-label', t('Odstrániť doklad :name', { name: receipt.name }));
        remove.textContent = t('Odstrániť');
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
        // Caught here like the attachment: a too large file would otherwise travel all the way to the server
        if (Array.from(input.files).some((file) => file.size > Number(block.dataset.maxBytes))) {
            showError(block.dataset.tooLarge);
            input.value = '';
            return;
        }
        const data = new FormData();
        data.append('kind', block.dataset.kind);
        Array.from(input.files).forEach((file) => data.append('files[]', file));
        showError('');
        showStatus(t('Nahrávam…'));
        input.disabled = true;

        const answer = await send(block.dataset.uploadUrl, { method: 'POST', body: data }).catch(() => ({ ok: false, status: 0 }));

        input.disabled = false;
        input.value = ''; // the next choice adds to the list instead of replacing this one
        showStatus('');
        if (!answer.ok) {
            showError(messageOf(answer, TEXTS));
            return;
        }
        list.replaceChildren(...answer.body.receipts.map((receipt) => receiptItem(receipt, canManage)));
    });

    list.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-delete-url]');
        if (!button || !window.confirm(t('Odstrániť doklad?'))) return;
        button.disabled = true;
        showError('');

        const answer = await send(button.dataset.deleteUrl, { method: 'DELETE' }).catch(() => ({ ok: false, status: 0 }));

        if (!answer.ok) {
            button.disabled = false;
            showError(messageOf(answer, TEXTS));
            return;
        }
        button.closest('[data-receipt]').remove();
    });
}

document.querySelectorAll('[data-expense-receipts]').forEach(watch);

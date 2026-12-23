/**
 * The attachment on the trip page: a chosen file is uploaded at once, like the receipts. A saved attachment is
 * not removed here, a new one takes its place (after a question, because the old file is deleted).
 */
import { t } from './translate.js';
import { send, messageOf, fileItem } from './file-upload.js';

const TEXTS = {
    forbidden: t('Prílohu k tejto ceste už meniť nemôžete.'),
    failed: t('Prílohu sa nepodarilo uložiť. Skúste to znova.'),
};

function watch(block) {
    const list = block.querySelector('[data-attachment-list]');
    const input = block.querySelector('[data-attachment-input]');
    const label = block.querySelector('[data-attachment-label]');
    const status = block.querySelector('[data-attachment-status]');
    const error = block.querySelector('[data-attachment-error]');
    const hasAttachment = () => list.querySelector('a') !== null;

    const showStatus = (text) => {
        status.textContent = text;
        status.classList.toggle('d-none', text === '');
    };

    async function upload(file) {
        const data = new FormData();
        data.append('_method', 'PUT');
        data.append('upload_name', file);
        showStatus(t('Nahrávam…'));
        input.disabled = true;

        const answer = await send(block.dataset.attachmentUrl, { method: 'POST', body: data }).catch(() => ({ ok: false, status: 0 }));

        input.disabled = false;
        showStatus('');
        if (!answer.ok) {
            error.textContent = messageOf(answer, TEXTS);
            return;
        }
        list.replaceChildren(fileItem(answer.body));
        label.textContent = block.dataset.replaceLabel;
        showStatus(t('Príloha bola uložená.'));
    }

    input.addEventListener('change', async () => {
        const file = input.files[0];
        if (!file) return;
        error.textContent = '';
        showStatus('');

        if (file.size > Number(block.dataset.maxBytes)) {
            error.textContent = block.dataset.tooLarge;
        } else if (!hasAttachment() || window.confirm(t('Nový súbor nahradí doterajšiu prílohu. Pokračovať?'))) {
            await upload(file);
        }
        input.value = '';
    });
}

document.querySelectorAll('[data-attachment-url]').forEach(watch);

import { uploadDemo } from './api.js';
import { addPendingRow } from './demo-status.js';

// The API answers 413 with this code; the form has one text for "too large".
const CODE_ALIASES = { payload_too_large: 'file_too_large' };

// 401: the guard saw no user. 403: the CSRF check failed first, which also happens after a re-login in another tab.
const SESSION_STATUSES = [401, 403];

function setup(form) {
    const input = form.querySelector('input[type="file"]');
    const button = form.querySelector('button[type="submit"]');
    const message = form.querySelector('[data-upload-message]');
    const maxBytes = Number(form.dataset.maxBytes);

    function show(text, isError) {
        message.textContent = text;
        message.classList.toggle('dropzone__message--error', isError);
        form.querySelector('.dropzone__error')?.remove();

        if (isError) {
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', message.id);
            message.focus();
        } else {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
    }

    function errorText(code) {
        const key = CODE_ALIASES[code] ?? code;

        return form.getAttribute(`data-error-${key}`) ?? form.getAttribute('data-error-unexpected') ?? '';
    }

    // Only what saves a 300 MB transfer. The PBDEMS2 header is deliberately left to the server:
    // one rule in one place, and a second copy here could drift from it.
    function checkBeforeSending(file) {
        if (!file.name.toLowerCase().endsWith('.dem')) {
            return 'bad_extension';
        }

        if (file.size === 0) {
            return 'file_empty';
        }

        return maxBytes > 0 && file.size > maxBytes ? 'file_too_large' : null;
    }

    async function send(file) {
        button.disabled = true;
        form.setAttribute('aria-busy', 'true');
        show(form.dataset.textSending, false);

        const result = await uploadDemo(file);

        button.disabled = false;
        form.removeAttribute('aria-busy');

        if (!result.ok) {
            show(errorText(SESSION_STATUSES.includes(result.status) ? 'session_expired' : result.code), true);

            return;
        }

        form.reset();
        input.focus();
        show(form.dataset.textQueued, false);
        addPendingRow(result.data.id);
    }

    form.addEventListener('submit', (event) => {
        const file = input.files[0];

        if (!file) {
            return;
        }

        event.preventDefault();

        const problem = checkBeforeSending(file);

        if (problem !== null) {
            show(errorText(problem), true);

            return;
        }

        send(file);
    });
}

const form = document.querySelector('[data-demo-upload]');

if (form) {
    setup(form);
}

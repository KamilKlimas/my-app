import { getDemoStatus } from './api.js';

const table = document.querySelector('[data-demo-table]');
const rowTemplate = document.querySelector('[data-demo-row-template]');
const notice = document.querySelector('[data-demo-notice]');

const POLL_DELAY_MS = 3000;
const RETRY_DELAY_MS = 10000;
const MAX_FAILURES_IN_A_ROW = 5;
const ACTIVE_STATUSES = ['pending', 'processing'];
const REQUEST_TIMEOUT_MS = 10000;

// Rows whose next request waits for the tab to become visible again, with their failure count.
const paused = new Map();
let stopped = false;

function text(name) {
    return table.getAttribute(`data-text-${name}`) ?? '';
}

function say(name) {
    if (notice) {
        notice.textContent = text(name);
    }
}

function statusLabel(state) {
    if (state.status === 'processing') {
        return text('processing').replace('{progress}', String(state.progress));
    }

    if (state.status === 'failed') {
        return text(`failed-${state.errorCode}`) || text('failed-other');
    }

    return text(state.status);
}

function failureDetail(state) {
    return text(`failed-${state.errorCode}-detail`) || text('failed-other-detail');
}

function renderStatus(cell, state) {
    const isActive = ACTIVE_STATUSES.includes(state.status);
    const label = document.createElement('strong');

    label.className = `status status--${isActive ? 'processing' : state.status}`;
    label.textContent = statusLabel(state);
    cell.replaceChildren(label);

    if (state.status === 'processing') {
        const bar = document.createElement('progress');
        bar.className = 'progress progress--inline';
        bar.max = 100;
        bar.value = state.progress;
        bar.textContent = `${state.progress}%`;
        cell.append(bar);
    }

    if (state.status === 'failed') {
        const detail = document.createElement('small');
        detail.className = 'table__detail';
        detail.textContent = failureDetail(state);
        cell.append(detail);
    }
}

function renderAction(cell, id, state) {
    cell.replaceChildren();

    if (state.status === 'ready') {
        const link = document.createElement('a');
        link.className = 'table__action';
        link.href = `/demos/${encodeURIComponent(id)}`;
        link.textContent = text('view');
        cell.append(link);
    } else if (ACTIVE_STATUSES.includes(state.status)) {
        const note = document.createElement('em');
        note.className = 'table__action table__action--muted';
        note.textContent = text('parsing');
        cell.append(note);
    }
}

function renderRow(row, state) {
    const map = row.querySelector('[data-cell="map"]');

    row.dataset.demoStatus = state.status;
    row.dataset.demoProgress = String(state.progress);
    row.className = `table__row table__row--${state.status}`;
    map.className = `map-name map-name--${state.status}`;
    map.textContent = state.map ?? '—';
    renderStatus(row.querySelector('[data-cell="status"]'), state);
    renderAction(row.querySelector('[data-cell="action"]'), row.dataset.demoId, state);
}

function isUnchanged(row, state) {
    return row.dataset.demoStatus === state.status && row.dataset.demoProgress === String(state.progress);
}

async function poll(row, failures) {
    const result = await getDemoStatus(row.dataset.demoId, AbortSignal.timeout(REQUEST_TIMEOUT_MS));

    if (stopped) {
        return;
    }

    if (result.status === 401 || result.status === 403) {
        stopped = true;
        say('session-expired');

        return;
    }

    if (result.status === 404) {
        return;
    }

    if (!result.ok) {
        retryOrGiveUp(row, failures + 1);

        return;
    }

    const state = { ...result.data, errorCode: result.data.errorCode ?? null };

    if (!isUnchanged(row, state)) {
        renderRow(row, state);
    }

    if (ACTIVE_STATUSES.includes(state.status)) {
        schedule(row, POLL_DELAY_MS, 0);
    } else {
        say(`done-${state.status}`);
    }
}

function retryOrGiveUp(row, failures) {
    if (failures >= MAX_FAILURES_IN_A_ROW) {
        say('network');

        return;
    }

    schedule(row, RETRY_DELAY_MS, failures);
}

// setTimeout after each answer, not setInterval: a slow answer must never overlap the next request.
function schedule(row, delay, failures) {
    setTimeout(() => {
        if (stopped) {
            return;
        }

        if (document.hidden) {
            paused.set(row, failures);

            return;
        }

        poll(row, failures);
    }, delay);
}

function watchDemo(row) {
    schedule(row, POLL_DELAY_MS, 0);
}

// The row comes from the server's own partial (a <template> with a placeholder demo), so its cells live in one place.
// The status and action cells are rebuilt by renderStatus/renderAction (deliberate duplication of demo-row.html.php).
export function addPendingRow(id) {
    if (!table || !rowTemplate) {
        return;
    }

    const body = table.tBodies[0];
    const row = rowTemplate.content.firstElementChild.cloneNode(true);

    row.dataset.demoId = String(id);
    renderRow(row, { status: 'pending', progress: 0, errorCode: null });
    body.querySelector('.table__empty')?.closest('tr')?.remove();
    body.prepend(row);
    watchDemo(row);
}

if (table) {
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            return;
        }

        const waiting = Array.from(paused);
        paused.clear();
        waiting.forEach(([row, failures]) => poll(row, failures));
    });

    table.querySelectorAll('tr[data-demo-status]').forEach((row) => {
        if (ACTIVE_STATUSES.includes(row.dataset.demoStatus)) {
            watchDemo(row);
        }
    });
}

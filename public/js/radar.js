import { getDuelRadar, getHotspotRadar } from './api.js';

// 401: the guard saw no user. 403: the CSRF or access check failed. Both read as "session expired".
const SESSION_STATUSES = [401, 403];
const REQUEST_TIMEOUT_MS = 10000;
const GRID_LINES = 8;

const root = document.querySelector('[data-radar]');

// Several pages may ask for the same picture (level switch back and forth), so each URL loads once.
const images = new Map();

function loadImage(url) {
    if (!images.has(url)) {
        images.set(url, new Promise((resolve) => {
            const image = new Image();
            image.onload = () => resolve(image);
            // A failed load is forgotten, so the next request tries again (e.g. after a server restart).
            image.onerror = () => {
                images.delete(url);
                resolve(null);
            };
            image.src = url;
        }));
    }

    return images.get(url);
}

function setup(root) {
    const canvas = root.querySelector('[data-radar-canvas]');
    const status = root.querySelector('[data-radar-status]');
    const levelGroup = root.querySelector('[data-radar-levels]');
    const levelButtons = Array.from(levelGroup.querySelectorAll('button[data-level]'));
    const state = { payload: null, level: 0, imageUrl: null, image: null, highlight: null, announcement: null };
    let requests = 0;

    function say(name, isError = false) {
        status.textContent = name === null ? (state.announcement ?? '') : (status.getAttribute(`data-text-${name}`) ?? '');
        status.classList.toggle('radar__status--error', isError);

        if (isError) {
            status.focus();
        }
    }

    function colourReader() {
        const style = getComputedStyle(root);

        return (name) => style.getPropertyValue(`--radar-${name}`).trim();
    }

    function draw() {
        const size = canvas.clientWidth;

        if (size === 0) {
            return;
        }

        // The backing store has one pixel per device pixel; drawing code works in CSS pixels.
        const pixels = Math.round(size * (window.devicePixelRatio || 1));

        if (canvas.width !== pixels) {
            canvas.width = pixels;
            canvas.height = pixels;
        }

        const context = canvas.getContext('2d');
        const colour = colourReader();

        context.setTransform(pixels / size, 0, 0, pixels / size, 0, 0);
        context.clearRect(0, 0, size, size);
        context.fillStyle = colour('bg');
        context.fillRect(0, 0, size, size);

        if (state.image) {
            context.drawImage(state.image, 0, 0, size, size);
        } else {
            drawGrid(context, size, colour('grid'));
        }

        if (state.payload === null) {
            return;
        }

        const scene = { context, size, colour, level: state.level };

        if (root.dataset.radar === 'duel') {
            drawDuel(scene, state.payload);
        } else {
            drawHotspots(scene, state.payload.spots, state.highlight);
        }
    }

    async function setLevel(level) {
        state.level = level;
        levelButtons.forEach((button) => button.setAttribute('aria-pressed', String(Number(button.dataset.level) === level)));

        const map = state.payload?.map ?? null;
        const url = map === null ? null : (level === 1 ? map.lowerImage : map.image);

        state.imageUrl = url;
        const image = url === null ? null : await loadImage(url);

        // A later switch (or a new duel) may have asked for another picture while this one loaded.
        if (state.imageUrl !== url) {
            return;
        }

        state.image = image;
        draw();
        say(image === null ? 'no-image' : null);
    }

    function fail(httpStatus, byUser) {
        state.payload = null;
        canvas.hidden = true;
        levelGroup.hidden = true;

        if (SESSION_STATUSES.includes(httpStatus)) {
            say('session-expired', byUser);
        } else if (httpStatus === 404) {
            say('not-found', byUser);
        } else {
            say(httpStatus === 0 ? 'network' : 'unexpected', byUser);
        }
    }

    // fetchPayload gets a timeout signal; level picks the level to open on from the payload;
    // announcement is the status text after a successful load, so a screen reader hears what the radar now shows.
    async function load(fetchPayload, { byUser = false, level = () => 0, onReady = () => {}, announcement = null } = {}) {
        const ticket = ++requests;

        state.announcement = announcement;
        say('loading');
        const result = await fetchPayload(AbortSignal.timeout(REQUEST_TIMEOUT_MS));

        // Only the answer to the newest request may draw: a slow older one is dropped.
        if (ticket !== requests) {
            return;
        }

        if (!result.ok) {
            fail(result.status, byUser);

            return;
        }

        state.payload = result.data;
        canvas.hidden = false;
        levelGroup.hidden = (result.data.map?.lowerImage ?? null) === null;
        onReady();
        await setLevel(level(result.data));
    }

    function highlight(spot) {
        state.highlight = spot;

        if (spot !== null && spot.level !== state.level && !levelGroup.hidden) {
            setLevel(spot.level);
        } else {
            draw();
        }
    }

    // Moving the window to a screen with another pixel ratio keeps the CSS size, so ResizeObserver does not fire.
    function watchPixelRatio() {
        matchMedia(`(resolution: ${window.devicePixelRatio}dppx)`).addEventListener('change', () => {
            draw();
            watchPixelRatio();
        }, { once: true });
    }

    levelButtons.forEach((button) => button.addEventListener('click', () => setLevel(Number(button.dataset.level))));
    new ResizeObserver(() => draw()).observe(canvas);
    watchPixelRatio();
    new MutationObserver(() => draw()).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    root.hidden = false;

    return { load, highlight, hasData: () => state.payload !== null };
}

function drawGrid(context, size, colour) {
    context.strokeStyle = colour;
    context.lineWidth = 1;
    context.beginPath();

    for (let index = 1; index < GRID_LINES; index += 1) {
        const offset = (size * index) / GRID_LINES;
        context.moveTo(offset, 0);
        context.lineTo(offset, size);
        context.moveTo(0, offset);
        context.lineTo(size, offset);
    }

    context.stroke();
}

function at(point, size) {
    return [point.x * size, point.y * size];
}

function dot(context, [x, y], radius, fill, outline) {
    context.beginPath();
    context.arc(x, y, radius, 0, Math.PI * 2);
    context.fillStyle = fill;
    context.fill();
    context.lineWidth = 2;
    context.strokeStyle = outline;
    context.stroke();
}

// A line drawn twice, wide in the outline colour and narrow on top, stays visible on light and dark parts of the image.
function line(context, from, to, stroke, outline, dashed = false) {
    context.setLineDash(dashed ? [6, 4] : []);
    context.lineCap = 'round';

    [[outline, 4], [stroke, 2]].forEach(([colour, width]) => {
        context.beginPath();
        context.moveTo(...from);
        context.lineTo(...to);
        context.strokeStyle = colour;
        context.lineWidth = width;
        context.stroke();
    });

    context.setLineDash([]);
}

function cross(context, [x, y], half, stroke, outline) {
    line(context, [x - half, y - half], [x + half, y + half], stroke, outline);
    line(context, [x - half, y + half], [x + half, y - half], stroke, outline);
}

function drawDuel({ context, size, colour, level }, duel) {
    const mark = Math.max(4, size * 0.012);
    const outline = colour('outline');
    const here = (point) => point !== null && point.level === level;
    const hadContact = duel.you.yaw !== null;

    duel.otherDeaths.filter(here).forEach((death) => {
        dot(context, at(death, size), mark * 0.6, colour(death.side === 'CT' ? 'ct' : 't'), outline);
    });

    if (hadContact && here(duel.you) && here(duel.killer)) {
        line(context, at(duel.you, size), at(duel.killer, size), colour('sight'), outline, true);
    }

    if (hadContact && here(duel.you)) {
        // Game yaw: 0 = +x (right), 90 = +y, which is up on the radar, so the canvas y goes the other way.
        const [x, y] = at(duel.you, size);
        const angle = (duel.you.yaw * Math.PI) / 180;
        const length = size * 0.08;
        line(context, [x, y], [x + Math.cos(angle) * length, y - Math.sin(angle) * length], colour('you'), outline);
    }

    if (here(duel.killer)) {
        dot(context, at(duel.killer, size), mark, colour('killer'), outline);
    }

    if (here(duel.you)) {
        dot(context, at(duel.you, size), mark, colour('you'), outline);
    }

    // Last, because without contact "you" stands exactly on the death spot and would cover the cross.
    if (here(duel.death)) {
        cross(context, at(duel.death, size), mark, colour('death'), outline);
    }
}

function drawHotspots({ context, size, colour, level }, spots, highlighted) {
    const maxDeaths = Math.max(1, ...spots.map((spot) => spot.deaths));
    // Area grows with the number of deaths, so the radius grows with its square root.
    const radius = (deaths) => Math.max(size * 0.008, size * 0.06 * Math.sqrt(deaths / maxDeaths));
    const outline = colour('outline');

    // The API sends the most deaths first, so smaller circles end up on top and stay visible.
    spots.filter((spot) => spot.level === level).forEach((spot) => {
        context.globalAlpha = 0.65;
        dot(context, at(spot, size), radius(spot.deaths), colour(`issue-${spot.mainIssue}`) || colour('neutral'), outline);
        context.globalAlpha = 1;
    });

    if (highlighted !== null && highlighted.level === level) {
        const [x, y] = at(highlighted, size);
        const ring = radius(highlighted.deaths) + 4;

        [[outline, 6], [colour('highlight'), 3]].forEach(([stroke, width]) => {
            context.beginPath();
            context.arc(x, y, ring, 0, Math.PI * 2);
            context.strokeStyle = stroke;
            context.lineWidth = width;
            context.stroke();
        });
    }
}

function setupDuelPage(radar) {
    const title = document.querySelector('[data-radar-title]');
    const weapons = document.querySelector('[data-radar-weapons]');
    const initialId = root.dataset.duelId;

    // The heading above the canvas copies the selected list item, so the server-rendered list stays the one source of these texts.
    function markSelected(id) {
        let announcement = null;

        document.querySelectorAll('li[data-duel]').forEach((item) => {
            if (item.dataset.duel !== id) {
                item.removeAttribute('aria-current');

                return;
            }

            item.setAttribute('aria-current', 'true');
            title.textContent = item.querySelector('[data-duel-link]').textContent.trim();
            weapons.textContent = item.querySelector('[data-duel-weapons]').textContent.replace(/\s+/g, ' ').trim();
            announcement = item.dataset.radarAnnouncement ?? null;
        });

        return announcement;
    }

    function showDuel(id, byUser) {
        root.dataset.duelId = id;
        const announcement = markSelected(id);
        radar.load((signal) => getDuelRadar(id, signal), { byUser, level: (duel) => duel.death.level, announcement });
    }

    document.querySelectorAll('[data-duel-link]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const id = new URL(link.href).searchParams.get('duel');

            // A modified click (new tab, new window) keeps the browser's own behaviour.
            if (id === null || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            event.preventDefault();

            const sameDuel = id === root.dataset.duelId;

            // The same duel again reloads only after a failed load.
            if (sameDuel && radar.hasData()) {
                return;
            }

            if (!sameDuel) {
                history.pushState({ duel: id }, '', link.href);
            }

            showDuel(id, true);

            if (title.getBoundingClientRect().top < 0) {
                title.scrollIntoView({ block: 'start' });
            }
        });
    });

    window.addEventListener('popstate', () => {
        showDuel(new URLSearchParams(window.location.search).get('duel') ?? initialId, false);
    });

    showDuel(initialId, false);
}

function setupHotspotPage(radar) {
    const buttons = Array.from(document.querySelectorAll('[data-radar-spot]'));
    let pinned = null;

    function spotOf(button) {
        if (button === null) {
            return null;
        }

        const { x, y, level, deaths } = button.dataset;

        return { x: Number(x), y: Number(y), level: Number(level), deaths: Number(deaths) };
    }

    buttons.forEach((button) => {
        const row = button.closest('[data-radar-row]');

        row.addEventListener('mouseenter', () => radar.highlight(spotOf(button)));
        row.addEventListener('mouseleave', () => radar.highlight(spotOf(pinned)));
        button.addEventListener('focus', () => radar.highlight(spotOf(button)));
        button.addEventListener('blur', () => radar.highlight(spotOf(pinned)));
        button.addEventListener('click', () => {
            pinned = pinned === button ? null : button;
            buttons.forEach((other) => other.setAttribute('aria-pressed', String(other === pinned)));
            radar.highlight(spotOf(pinned ?? button));
        });
    });

    radar.load((signal) => getHotspotRadar(window.location.search, signal), {
        onReady: () => buttons.forEach((button) => { button.disabled = false; }),
    });
}

if (root) {
    const radar = setup(root);

    if (root.dataset.radar === 'duel') {
        setupDuelPage(radar);
    } else {
        setupHotspotPage(radar);
    }
}

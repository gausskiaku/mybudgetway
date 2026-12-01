// Budget lines: drag and drop (mouse, finger, keyboard) and search.
// Markup: <ul data-lines data-move-url="…/__ID__/move"> with flat
// <li data-line="id" data-parent="parent id or empty"> rows; a sub-line
// follows its main line. Dropping on the middle of a main line nests.

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
const rows = (list) => [...list.querySelectorAll(':scope > li[data-line]')];
const groupOf = (list, li) => [li, ...rows(list).filter((r) => r.dataset.parent === li.dataset.line)];
const siblings = (list, parent) => rows(list).filter((r) => r.dataset.parent === parent);
const announce = (list, text) => {
    const live = list.parentElement.querySelector('[data-lines-live]');
    if (live) live.textContent = text;
};

async function save(list, li, parent, before) {
    const changesLevel = li.dataset.parent !== parent;
    const response = await fetch(list.dataset.moveUrl.replace('__ID__', li.dataset.line), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify({ parent: parent || null, before: before || null }),
    }).catch(() => null);
    if (!response || !response.ok) {
        const body = response ? await response.json().catch(() => ({})) : {};
        window.dispatchEvent(new CustomEvent('notify', { detail: { message: body.message || list.dataset.error, tone: 'error' } }));
        return;
    }
    // A new level changes amounts (they roll up on the server): show the fresh page.
    if (changesLevel) {
        sessionStorage.setItem('lines-scroll', String(window.scrollY));
        window.location.reload();
        return;
    }
    const moved = groupOf(list, li);
    const anchor = before ? list.querySelector(`:scope > li[data-line="${before}"]`) : null;
    if (anchor) {
        moved.forEach((r) => list.insertBefore(r, anchor));
    } else {
        const last = siblings(list, parent).filter((r) => r !== li).pop();
        if (last) groupOf(list, last).pop().after(...moved);
    }
    announce(list, list.dataset.movedText);
    li.querySelector('[data-grip]')?.focus({ preventScroll: true });
}

// Up or down among the visible lines of the same level.
function step(list, li, delta) {
    const sibs = siblings(list, li.dataset.parent).filter((r) => r.offsetParent !== null);
    const to = sibs.indexOf(li) + delta;
    if (to < 0 || to >= sibs.length) return;
    const before = delta < 0 ? sibs[to] : sibs[to + 1];
    save(list, li, li.dataset.parent, before?.dataset.line || null);
}

// Where a drop at (x, y) would put the line; null when it would change nothing.
function dropTarget(list, li, x, y) {
    const row = document.elementFromPoint(x, y)?.closest('li[data-line]');
    if (!row || row.parentElement !== list || groupOf(list, li).includes(row)) return null;
    const box = row.getBoundingClientRect();
    const f = (y - box.top) / box.height;
    const after = (parent) => {
        const sibs = siblings(list, parent).filter((r) => r !== li);
        return sibs[sibs.indexOf(row) + 1]?.dataset.line || null;
    };
    if (row.dataset.parent) {
        return f < 0.5
            ? { row, mode: 'before', parent: row.dataset.parent, before: row.dataset.line }
            : { row, mode: 'after', parent: row.dataset.parent, before: after(row.dataset.parent) };
    }
    if (f < 0.28) return { row, mode: 'before', parent: '', before: row.dataset.line };
    if (f <= 0.72) return { row, mode: 'into', parent: row.dataset.line, before: null };
    return { row, mode: 'after', parent: '', before: after('') };
}

function startDrag(e, grip) {
    const li = grip.closest('li[data-line]');
    const list = li.parentElement;
    const start = { x: e.clientX, y: e.clientY };
    let pointer = { ...start };
    let dragging = false;
    let drop = null;
    let ghost = null;
    let frame = null;
    const clear = () => rows(list).forEach((r) => delete r.dataset.drop);

    const mark = () => {
        clear();
        const box = list.getBoundingClientRect();
        drop = dropTarget(list, li, Math.min(Math.max(pointer.x, box.left + 8), box.right - 8), pointer.y);
        if (drop) drop.row.dataset.drop = drop.mode;
        ghost.style.transform = `translate(${Math.min(pointer.x + 14, window.innerWidth - 160)}px, ${pointer.y - 44}px)`;
        ghost.dataset.into = drop?.mode === 'into' ? '1' : '';
    };
    // Near the top or the bottom of the screen the page scrolls by itself.
    const tick = () => {
        const bottom = window.innerHeight - (window.innerWidth < 1024 ? 70 : 0);
        if (pointer.y < 110) window.scrollBy(0, -9);
        else if (pointer.y > bottom - 70) window.scrollBy(0, 9);
        mark();
        frame = requestAnimationFrame(tick);
    };
    const move = (ev) => {
        if (ev.pointerId !== e.pointerId) return;
        pointer = { x: ev.clientX, y: ev.clientY };
        if (!dragging && Math.hypot(pointer.x - start.x, pointer.y - start.y) > 6) {
            dragging = true;
            document.documentElement.classList.add('lines-dragging');
            groupOf(list, li).forEach((r) => r.classList.add('line-dragging'));
            ghost = document.createElement('div');
            ghost.className = 'line-ghost';
            ghost.textContent = li.dataset.name;
            document.body.appendChild(ghost);
            frame = requestAnimationFrame(tick);
        }
        if (dragging) ev.preventDefault();
    };
    const finish = (accept) => {
        ['pointermove', 'pointerup', 'pointercancel', 'keydown'].forEach((t) => window.removeEventListener(t, handlers[t]));
        cancelAnimationFrame(frame);
        if (!dragging) return;
        mark();
        ghost.remove();
        document.documentElement.classList.remove('lines-dragging');
        groupOf(list, li).forEach((r) => r.classList.remove('line-dragging'));
        clear();
        grip.dataset.justDragged = '1';
        setTimeout(() => delete grip.dataset.justDragged, 80);
        if (accept && drop) save(list, li, drop.parent, drop.before);
    };
    const handlers = {
        pointermove: move,
        pointerup: (ev) => ev.pointerId === e.pointerId && finish(true),
        pointercancel: () => finish(false),
        keydown: (ev) => ev.key === 'Escape' && finish(false),
    };
    window.addEventListener('pointermove', move, { passive: false });
    ['pointerup', 'pointercancel', 'keydown'].forEach((t) => window.addEventListener(t, handlers[t]));
}

const normalize = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

export function initLines(Alpine) {
    document.addEventListener('pointerdown', (e) => {
        const grip = e.target.closest?.('[data-grip]');
        if (grip && e.isPrimary && e.button === 0) startDrag(e, grip);
    });
    // A tap (no drag) opens the "Move" sheet: the same actions without dragging.
    document.addEventListener('click', (e) => {
        const grip = e.target.closest?.('[data-grip]');
        if (!grip || grip.dataset.justDragged) return;
        const li = grip.closest('li[data-line]');
        window.dispatchEvent(new CustomEvent('move-line', {
            detail: {
                id: li.dataset.line,
                name: li.dataset.name,
                parent: li.dataset.parent,
                url: li.parentElement.dataset.moveUrl.replace('__ID__', li.dataset.line),
            },
        }));
        window.dispatchEvent(new CustomEvent('open-sheet', { detail: 'move-line' }));
    });
    document.addEventListener('keydown', (e) => {
        const grip = e.target.closest?.('[data-grip]');
        if (!grip || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
        e.preventDefault();
        const li = grip.closest('li[data-line]');
        step(li.parentElement, li, e.key === 'ArrowUp' ? -1 : 1);
    });
    document.addEventListener('DOMContentLoaded', () => {
        const y = sessionStorage.getItem('lines-scroll');
        if (y === null) return;
        sessionStorage.removeItem('lines-scroll');
        requestAnimationFrame(() => window.scrollTo(0, Number(y)));
    });

    Alpine.data('moveLine', () => ({
        line: { id: '', name: '', parent: '', url: '' },
        init() {
            window.addEventListener('move-line', (e) => {
                this.line = e.detail;
                const select = this.$refs.parent;
                select.querySelectorAll('option').forEach((o) => (o.hidden = o.disabled = o.value !== '' && o.value === this.line.id));
                select.value = this.line.parent;
            });
        },
        step(delta) {
            const li = document.querySelector(`li[data-line="${this.line.id}"]`);
            if (li) step(li.parentElement, li, delta);
        },
    }));

    // Quick add: the 8 most recent lines, then all of them or the search.
    Alpine.data('categoryChips', () => ({
        q: '',
        all: false,
        visible(name, index, id) {
            if (this.q.trim() !== '') return normalize(name).includes(normalize(this.q));
            return this.all || index < 8 || this.$wire.category === id;
        },
    }));

    // Search: matches a line, its main line or its sub-lines; accents do not matter.
    Alpine.data('lineFilter', () => ({
        q: '',
        all: false,
        get none() {
            return normalize(this.q) !== '' && !rows(this.$root.querySelector('[data-lines]')).some((li) => this.matches(li));
        },
        matches(li) {
            return normalize(li.dataset.search).includes(normalize(this.q));
        },
        visible(li) {
            return normalize(this.q) === '' ? this.all || li.dataset.quiet === undefined : this.matches(li);
        },
    }));
}

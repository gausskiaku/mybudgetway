import './errors';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { evaluateAmountExpression } from './amount';
import { initLines } from './lines';
import { initOffline } from './offline';

// Small Alpine helpers shared by Blade components.
Alpine.data('sheet', (name) => ({
    open: false,
    name,
    init() {
        window.addEventListener('open-sheet', (e) => {
            if (e.detail === this.name) this.show();
        });
        window.addEventListener('close-sheets', () => this.hide());
    },
    show() {
        this.open = true;
        document.documentElement.classList.add('overflow-hidden');
        this.$nextTick(() => {
            const focusable =
                this.$el.querySelector('[autofocus]') ||
                this.$el.querySelector('input:not([type=hidden]):not([type=radio]):not([type=checkbox]), select, textarea, button:not([data-sheet-close])');
            // A menu without any field opens at its top, not at its last button.
            focusable?.focus({ preventScroll: focusable.matches('button') });
        });
    },
    hide() {
        this.open = false;
        document.documentElement.classList.remove('overflow-hidden');
    },
}));

// "Install the app" card (only rendered when the admin feature is on).
// The browser fires beforeinstallprompt only over HTTPS (or localhost).
let deferredInstall = null;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredInstall = e;
    window.dispatchEvent(new CustomEvent('install-available'));
});
Alpine.data('installPrompt', () => ({
    available: false,
    init() {
        if (localStorage.getItem('installDismissed') === '1') return;
        this.available = deferredInstall !== null;
        window.addEventListener('install-available', () => (this.available = true));
    },
    async install() {
        if (!deferredInstall) return;
        deferredInstall.prompt();
        await deferredInstall.userChoice;
        deferredInstall = null;
        this.available = false;
    },
    dismiss() {
        localStorage.setItem('installDismissed', '1');
        this.available = false;
    },
}));

// The part of the screen above the on-screen keyboard: sheets never go under
// it, so they scroll even while a field has the focus.
const fitKeyboard = () => {
    const vv = window.visualViewport;
    if (!vv) return;
    document.documentElement.style.setProperty('--vvh', `${Math.round(vv.height)}px`);
    document.documentElement.style.setProperty('--vvt', `${Math.max(0, Math.round(vv.offsetTop))}px`);
};
fitKeyboard();
window.visualViewport?.addEventListener('resize', fitKeyboard);
window.visualViewport?.addEventListener('scroll', fitKeyboard);

Alpine.data('toast', (timeout = 6000) => ({
    visible: true,
    init() {
        setTimeout(() => (this.visible = false), timeout);
    },
}));

// Amount field: accepts "12+8+30" (the old Excel habit) and shows the total.
Alpine.data('amountField', (initial = '') => ({
    raw: initial,
    get preview() {
        const v = evaluateAmountExpression(this.raw);
        return v === null || !/[+\-]/.test(this.raw.replace(/^\s*-/, '')) ? '' : v;
    },
    // Something typed that is not an amount: show an error instead of a stale total.
    get invalid() {
        return typeof this.raw === 'string' && this.raw.trim() !== '' && evaluateAmountExpression(this.raw) === null;
    },
}));

// Catalogue: checked lines without an amount are not created at 0 unless
// the person confirms it (the default button skips them).
Alpine.data('catalogueForm', () => ({
    asking: false,
    emptyCount: 0,
    check(e) {
        if (e.submitter && e.submitter.name === 'empty_lines') return;
        const isEmpty = (input) => {
            const v = evaluateAmountExpression((input && input.value) || '');
            return v === null || Number(v) <= 0;
        };
        let n = 0;
        this.$el.querySelectorAll('[data-line]').forEach((li) => {
            const box = li.querySelector('input[type=checkbox]');
            if (box && box.checked && !box.disabled && isEmpty(li.querySelector('[data-amount]'))) n++;
        });
        this.$el.querySelectorAll('[data-custom]').forEach((li) => {
            const name = li.querySelector('[data-name]');
            if (name && name.value.trim() !== '' && isEmpty(li.querySelector('[data-amount]'))) n++;
        });
        if (n > 0) {
            e.preventDefault();
            this.emptyCount = n;
            this.asking = true;
            this.$nextTick(() => this.$el.querySelector('[data-default-choice]')?.focus());
        }
    },
}));

initLines(Alpine);
initOffline(Alpine, Livewire);

// One sheet per page for the edit forms of long lists: the form is fetched
// when it is opened instead of being in the page once per row.
Alpine.data('lazySheet', () => ({
    loading: false,
    failed: false,
    init() {
        window.addEventListener('open-lazy', async (e) => {
            this.$refs.body.innerHTML = '';
            this.failed = false;
            this.loading = true;
            window.dispatchEvent(new CustomEvent('open-sheet', { detail: 'lazy' }));
            const res = await fetch(e.detail, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => null);
            this.loading = false;
            this.failed = !res || !res.ok || res.redirected;
            if (this.failed) return;
            this.$refs.body.innerHTML = await res.text();
            window.dispatchEvent(new CustomEvent('html-loaded'));
        });
    },
}));

// Pay day: the weekday, the weeks (even or odd) and the next dates, as typed.
Alpine.data('payDates', () => ({
    text: '',
    next: '',
    twice: false,
    init() {
        this.refresh();
    },
    refresh() {
        const raw = this.$root.querySelector('input[type=date]')?.value;
        const freq = this.$root.querySelector('select[name=frequency]')?.value;
        this.twice = freq === 'twice_monthly';
        const start = raw ? new Date(raw + 'T12:00:00') : null;
        this.text = this.next = '';
        if (!start || isNaN(start)) return;
        const lang = document.documentElement.lang || 'fr';
        const fmt = (d, o) => new Intl.DateTimeFormat(lang, o).format(d);
        const add = (n) => { const d = new Date(start); d.setDate(d.getDate() + n); return d; };
        const step = { weekly: 7, biweekly: 14 }[freq];
        if (!step) return;
        const day = fmt(start, { weekday: 'long' });
        if (freq === 'weekly') {
            this.text = lang === 'fr' ? `Chaque ${day}` : `Every ${day}`;
        } else {
            // ISO week number, as printed on calendars.
            const t = new Date(Date.UTC(start.getFullYear(), start.getMonth(), start.getDate()));
            t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7));
            const week = Math.ceil(((t - Date.UTC(t.getUTCFullYear(), 0, 1)) / 86400000 + 1) / 7);
            const even = week % 2 === 0;
            this.text = lang === 'fr'
                ? `Un ${day} sur deux (semaine ${week}, ${even ? 'paire' : 'impaire'})`
                : `Every other ${day} (week ${week}, ${even ? 'even' : 'odd'})`;
        }
        this.next = [0, 1, 2, 3].map((i) => fmt(add(i * step), { weekday: 'short', day: 'numeric', month: 'short' })).join(' · ');
    },
}));

// Messages of actions done without a page load.
Alpine.data('notices', () => ({
    items: [],
    init() {
        window.addEventListener('notify', (e) => {
            const item = { id: Date.now() + Math.random(), tone: 'success', ...e.detail };
            this.items.push(item);
            setTimeout(() => (this.items = this.items.filter((i) => i.id !== item.id)), 8000);
        });
    },
}));

window.Alpine = Alpine;

// The chart library is only downloaded on the pages that have a chart.
const initCharts = (root) => {
    if (root.querySelector('canvas[data-chart]')) import('./charts').then((m) => m.initCharts(root));
};

document.addEventListener('DOMContentLoaded', () => initCharts(document));
document.addEventListener('livewire:navigated', () => initCharts(document));
// Re-draw charts after every Livewire update (what-if builder updates as you type).
Livewire.hook('commit', ({ succeed }) => {
    succeed(() => queueMicrotask(() => initCharts(document)));
});

Livewire.start();

// PWA: the service worker keeps the app shell and the offline page (public/sw.js);
// the offline copy of figures is kept encrypted by resources/js/offline.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

// The browser's time zone, so activity times show in local time (not secret).
try {
    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (tz && !document.cookie.includes('tz=' + encodeURIComponent(tz))) {
        document.cookie = 'tz=' + encodeURIComponent(tz) + '; path=/; max-age=31536000; SameSite=Lax';
    }
} catch (e) {
    // Older browsers: the app default time zone is used.
}

// Amount fields: a prefilled zero ("0", "0.00", "0,00") is cleared on focus so
// the person types the amount directly. Left empty, it comes back on blur.
const isZeroAmount = (v) => /^\s*0+([.,]0*)?\s*$/.test(v || '');
const isAmountInput = (el) =>
    el instanceof HTMLInputElement &&
    !el.readOnly &&
    !el.disabled &&
    (el.inputMode === 'decimal' || el.type === 'number' || el.hasAttribute('data-amount'));
const setValue = (el, value) => {
    el.value = value;
    el.dispatchEvent(new Event('input', { bubbles: true }));
};
document.addEventListener('focusin', (e) => {
    const el = e.target;
    if (!isAmountInput(el) || !isZeroAmount(el.value)) return;
    el.dataset.zeroCleared = el.value;
    setValue(el, '');
});
document.addEventListener('focusout', (e) => {
    const el = e.target;
    if (!(el instanceof HTMLInputElement) || el.dataset.zeroCleared === undefined) return;
    const original = el.dataset.zeroCleared;
    delete el.dataset.zeroCleared;
    if (el.value.trim() === '') setValue(el, original);
});

// Confirmation dialog for forms marked data-confirm (deletions, sensitive
// actions): what will happen, Cancel first, the action named on its button.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed) return;
    const dialog = document.getElementById('confirm-dialog');
    if (!dialog?.showModal) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter;
    const danger = form.dataset.confirmTone !== 'neutral';
    const accept = dialog.querySelector('[data-confirm-accept]');
    dialog.querySelector('[data-confirm-title]').textContent = form.dataset.confirmTitle || dialog.dataset[danger ? 'deleteTitle' : 'neutralTitle'];
    dialog.querySelector('[data-confirm-text]').textContent = form.dataset.confirm;
    accept.textContent = form.dataset.confirmAction || dialog.dataset[danger ? 'deleteAction' : 'neutralAction'];
    dialog.dataset.tone = danger ? 'danger' : 'neutral';
    dialog.querySelector('[data-confirm-cancel]').onclick = () => dialog.close();
    dialog.onclick = (e) => e.target === dialog && dialog.close(); // tap outside
    accept.onclick = () => {
        dialog.close();
        form.dataset.confirmed = '1';
        form.requestSubmit(submitter && form.contains(submitter) ? submitter : undefined);
        delete form.dataset.confirmed;
    };
    dialog.showModal();
}, true);

// Forms: a one-time token (server-side duplicate guard) and no double submit:
// once sent, the submit buttons are disabled and show a spinner.
const newToken = () => (window.crypto?.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2));
const tokenize = (root) => {
    root.querySelectorAll('form[method="POST" i], form[method="post"]').forEach((form) => {
        if (form.hasAttribute('wire:submit') || form.querySelector('input[name="_idem"]')) return;
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = '_idem';
        input.value = newToken();
        form.appendChild(input);
    });
};
document.addEventListener('DOMContentLoaded', () => tokenize(document));
window.addEventListener('html-loaded', () => tokenize(document));
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.hasAttribute('wire:submit')) return;
    if (form.dataset.submitting === '1') {
        event.preventDefault();
        return;
    }
    // Let the browser start the submission first (the clicked button's value is kept).
    setTimeout(() => {
        if (event.defaultPrevented) return;
        form.dataset.submitting = '1';
        form.setAttribute('aria-busy', 'true');
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach((b) => {
            b.disabled = true;
            b.classList.add('is-submitting');
        });
        // A download leaves the page in place: the form becomes usable again.
        if (form.hasAttribute('data-download')) {
            setTimeout(() => {
                delete form.dataset.submitting;
                form.removeAttribute('aria-busy');
                form.querySelectorAll('.is-submitting').forEach((b) => {
                    b.disabled = false;
                    b.classList.remove('is-submitting');
                });
                form.querySelectorAll('input[name="_idem"]').forEach((i) => (i.value = newToken()));
                form.querySelectorAll('input[type=password]').forEach((i) => (i.value = ''));
            }, 20000);
        }
    }, 0);
});
// Back/forward cache: restore usable forms with a fresh token.
window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    // A sheet left open when leaving the page must not keep the page locked.
    window.dispatchEvent(new CustomEvent('close-sheets'));
    document.documentElement.classList.remove('overflow-hidden');
    document.querySelectorAll('form[data-submitting="1"]').forEach((form) => {
        delete form.dataset.submitting;
        form.removeAttribute('aria-busy');
        form.querySelectorAll('button').forEach((b) => { b.disabled = false; b.classList.remove('is-submitting'); });
        const t = form.querySelector('input[name="_idem"]');
        if (t) t.value = newToken();
    });
});

// Sections marked .reveal ease in the first time they scroll into view.
function initReveal(root) {
    const items = root.querySelectorAll('.reveal:not(.is-visible)');
    if (!items.length) return;
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        items.forEach((el) => el.classList.add('is-visible'));
        return;
    }
    // Only below-the-fold sections are hidden, so nothing flashes and no-JS visitors see everything.
    const fold = window.innerHeight;
    items.forEach((el) => { if (el.getBoundingClientRect().top < fold) el.classList.add('is-visible'); });
    document.documentElement.classList.add('reveal-on');
    const io = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                io.unobserve(entry.target);
            }
        });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    items.forEach((el) => io.observe(el));
}
document.addEventListener('DOMContentLoaded', () => initReveal(document));

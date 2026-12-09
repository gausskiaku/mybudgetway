// Offline mode: read the latest figures and add incomes or expenses without
// a connection. See store.js (what is kept, always encrypted), sync.js (how
// waiting entries are sent, once each) and public/sw.js (the offline page).
//
// Every page says what the device may do (meta "mbw-offline"):
//   user  logged in: keep a copy of the space's figures, send waiting entries;
//   off   logged in, offline mode switched off: erase the figures, still send;
//   guest seen logged out: erase the figures, keep waiting entries hidden;
//   page  the offline page itself (works from the service worker's cache).

import { evaluateAmountExpression } from '../amount';
import * as store from './store';
import { ATTENTION, REFUSED, syncQueue } from './sync';

const FRESH_FOR = 3 * 60 * 1000;

const ctx = { mode: null, account: null, ws: null, snapshotUrl: '', syncUrl: '', csrf: '', fresh: false };
let texts = {};
let state = null;
let pendingQuickAdd = null;
let markReady;
// Resolved once the device knows whose data it holds (components wait for it).
const ready = new Promise((resolve) => (markReady = resolve));

export function t(key, params = {}) {
    let v = texts[key];
    if (v && typeof v === 'object') v = params.count === 1 ? v.one : v.other;
    v = String(v ?? key);
    for (const [k, p] of Object.entries(params)) v = v.split(':' + k).join(String(p));
    return v;
}

const lang = () => (document.documentElement.lang || 'fr').slice(0, 2);

export function money(amount, currency) {
    try {
        let s = new Intl.NumberFormat(lang() === 'fr' ? 'fr-CA' : 'en-CA', { style: 'currency', currency }).format(Number(amount));
        if (currency === 'CAD' && !s.includes('CA')) s = lang() === 'fr' ? s.replace('$', '$ CA') : s.replace('$', 'CA$');
        if (currency === 'CDF') s = s.replace('CDF', 'FC').trim();
        return s;
    } catch (e) {
        return `${amount} ${currency || ''}`.trim();
    }
}

export function shortDate(ymd) {
    if (!ymd) return '';
    const d = new Date(ymd + 'T12:00:00');
    return isNaN(d) ? ymd : new Intl.DateTimeFormat(lang(), { day: 'numeric', month: 'short', year: 'numeric' }).format(d);
}

export function dateTime(ms) {
    return new Intl.DateTimeFormat(lang(), { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }).format(new Date(ms));
}

const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

function notify(message, tone = 'success') {
    window.dispatchEvent(new CustomEvent('notify', { detail: { message, tone } }));
}

function changed() {
    window.dispatchEvent(new CustomEvent('mbw-offline-changed'));
}

// ---- Counts shown in the status chip --------------------------------------

async function refreshCounts() {
    if (!state) return;
    state.online = navigator.onLine;
    if (!ctx.account || !store.supported()) return;
    try {
        const q = await store.readQueue(ctx.account);
        state.pending = q.filter((i) => !i.status).length;
        state.attention = q.filter((i) => i.status).length;
    } catch (e) {
        // Storage unavailable: nothing to show.
    }
}

// ---- Sending ------------------------------------------------------------------

export async function runSync() {
    if (!ctx.account || !ctx.syncUrl || !ctx.csrf || !navigator.onLine || state.syncing) return null;
    state.syncing = true;
    let report = null;
    try {
        report = await syncQueue(ctx.account, {
            csrf: ctx.csrf,
            url: (ws) => ctx.syncUrl.replace('__WS__', encodeURIComponent(ws)),
            texts: { invalid: t('invalid'), no_access: t('no_access') },
        });
    } catch (e) {
        report = null;
    }
    state.syncing = false;
    await refreshCounts();
    changed();
    if (!report) return null;
    if (report.sent) notify(t('sent', { count: report.sent }) + (report.created ? ' ' + t('sent_reload') : ''));
    for (const month of new Set(report.review)) notify(t('review', { month }));
    if (report.attention + report.refused) notify(t('need_fix', { count: report.attention + report.refused }), 'error');
    if (report.stopped === 'auth') notify(t('relogin'), 'error');
    if (report.created) await refreshSnapshot(true);
    return report;
}

// ---- Copy of the figures ----------------------------------------------------

async function refreshSnapshot(force = false) {
    if (ctx.mode !== 'user' || !ctx.snapshotUrl || !ctx.ws || !navigator.onLine) return;
    try {
        const index = await store.loadIndex(ctx.account);
        const at = index.spaces[ctx.ws]?.at;
        if (!force && at && Date.now() - at < FRESH_FOR) return;
        const res = await fetch(ctx.snapshotUrl, {
            credentials: 'same-origin',
            redirect: 'manual',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) return;
        const snap = await res.json();
        if (snap?.workspace?.id === ctx.ws) await store.saveSnapshot(ctx.account, snap);
    } catch (e) {
        // Next visit.
    }
}

// The offline page and the files it needs are refreshed in the service
// worker's cache after each new version, and every few hours.
function refreshShell() {
    if (!navigator.serviceWorker?.controller) return;
    const build = document.querySelector('script[type="module"][src*="/build/assets/"]')?.getAttribute('src') || '';
    let last = {};
    try {
        last = JSON.parse(localStorage.getItem('mbw-shell') || '{}');
    } catch (e) {
        last = {};
    }
    if (last.build === build && Date.now() - (last.at || 0) < 6 * 3600 * 1000) return;
    navigator.serviceWorker.ready.then((reg) => {
        reg.active?.postMessage({ type: 'refresh-shell' });
        localStorage.setItem('mbw-shell', JSON.stringify({ build, at: Date.now() }));
    }).catch(() => {});
}

// ---- Quick Add without a connection --------------------------------------------

function readQuickAdd(form) {
    const val = (sel) => form.querySelector(sel)?.value ?? null;
    const cat = form.querySelector('input[id^="qa_cat_"]:checked');
    const type = form.dataset.type || 'expense';
    const data = {
        type,
        amount_typed: val('#qa_amount') || '',
        occurred_on: val('#qa_date') || '',
        category: cat?.value || null,
        member: val('#qa_member'),
        description: val('#qa_description') || null,
        merchant: type === 'savings' ? null : val('#qa_merchant') || null,
        payment_method: val('#qa_payment') || null,
        notes: val('#qa_notes') || null,
    };
    if (type === 'expense' && form.querySelector('#qa_paid_by')) data.paid_by = val('#qa_paid_by');
    return { data, categoryName: cat?.getAttribute('aria-label') || '', ws: form.dataset.ws, currency: form.dataset.currency };
}

/** Checks an entry typed offline; returns the error text, or '' when it can be kept. */
export function checkEntry(data, { categoryRequired = true } = {}) {
    if (data.type !== 'expense' && data.type !== 'income') return t('savings_offline');
    const amount = evaluateAmountExpression(String(data.amount_typed ?? data.amount ?? ''));
    if (amount === null || Number(amount) <= 0) return t('amount_required');
    if (data.type === 'expense' && categoryRequired && !data.category) return t('category_required');
    if (!/^\d{4}-\d{2}-\d{2}$/.test(data.occurred_on || '')) return t('date_required');
    return '';
}

/** Puts an entry in the waiting list of this device. */
export async function keepEntry({ ws, currency, categoryName, data }) {
    const amount = evaluateAmountExpression(String(data.amount_typed));
    const clean = { ...data, amount };
    delete clean.amount_typed;
    const item = { id: store.newId(), ws, created: Date.now(), data: clean, view: { category: categoryName, currency, typed: data.amount_typed } };
    await store.updateQueue(ctx.account, (q) => [...q, item]);
    await refreshCounts();
    changed();
    return item;
}

function canKeep() {
    return store.supported() && !!ctx.account && ctx.mode === 'user';
}

function quickAddForm() {
    return {
        offlineError: '',
        submit() {
            const form = this.$root;
            this.offlineError = '';
            const typed = { amount: form.querySelector('#qa_amount')?.value ?? '', merchant: form.querySelector('#qa_merchant')?.value ?? null };
            if (!navigator.onLine) {
                this.keep();
                return;
            }
            pendingQuickAdd = this;
            this.$wire.save(typed);
        },
        async keep() {
            const form = this.$root;
            if (!canKeep()) {
                this.offlineError = t('unsupported');
                return;
            }
            const entry = readQuickAdd(form);
            const error = checkEntry(entry.data);
            if (error) {
                this.offlineError = error;
                return;
            }
            try {
                await keepEntry(entry);
            } catch (e) {
                this.offlineError = t('unsupported');
                return;
            }
            // Empty form for the next entry (local values only, nothing sent).
            for (const [sel, prop] of [['#qa_amount', 'amount'], ['#qa_description', 'description'], ['#qa_merchant', 'merchant'], ['#qa_notes', 'notes']]) {
                const el = form.querySelector(sel);
                if (el) {
                    el.value = '';
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                }
                this.$wire[prop] = '';
            }
            form.querySelectorAll('input[id^="qa_cat_"]:checked').forEach((r) => (r.checked = false));
            this.$wire.category = null;
            window.dispatchEvent(new CustomEvent('close-sheets'));
            notify(t('saved_device'));
        },
    };
}

// ---- Waiting list and offline form (app sheet and offline page) ------------------

function queueComponent(extra = {}) {
    return {
        isPage: false,
        items: [],
        spaces: {},
        editing: null,
        form: {},
        picker: null,
        error: '',
        confirmId: null,
        get store() {
            return state;
        },
        async init() {
            await ready;
            await this.load();
            window.addEventListener('mbw-offline-changed', () => this.load());
            if (extra.init) await extra.init.call(this);
        },
        async load() {
            if (!ctx.account || !store.supported()) return;
            try {
                this.items = await store.readQueue(ctx.account);
                if (ctx.mode !== 'guest') this.spaces = (await store.loadIndex(ctx.account)).spaces;
            } catch (e) {
                this.items = [];
            }
        },
        label(item) {
            return item.view?.category || t(item.data.type === 'income' ? 'income' : 'expense');
        },
        amount(item) {
            const v = money(item.data.amount, item.view?.currency || this.spaces[item.ws]?.currency || 'CAD');
            return item.data.type === 'income' ? '+' + v : '−' + v;
        },
        date(item) {
            return shortDate(item.data.occurred_on);
        },
        spaceName(item) {
            return this.spaces[item.ws]?.name || '';
        },
        isAttention(item) {
            return item.status === ATTENTION;
        },
        isRefused(item) {
            return item.status === REFUSED;
        },
        async openForm(ws, item = null) {
            this.error = '';
            const snap = ws ? await store.loadSnapshot(ctx.account, ws) : null;
            this.picker = snap?.form || null;
            const d = item?.data || {};
            this.form = {
                ws,
                type: d.type || 'expense',
                amount: item ? item.view?.typed || String(d.amount || '') : '',
                category: d.category || '',
                member: d.member ?? this.picker?.member ?? 'shared',
                paid_by: d.paid_by ?? this.picker?.payer ?? 'joint',
                occurred_on: d.occurred_on || today(),
                description: d.description || '',
                currency: item?.view?.currency || snap?.workspace?.currency || this.spaces[ws]?.currency || 'CAD',
            };
            this.editing = item ? item.id : 'new';
            this.$nextTick(() => this.$root.querySelector('[data-offline-amount]')?.focus());
        },
        closeForm() {
            this.editing = null;
            this.error = '';
        },
        categories() {
            return (this.picker && this.picker[this.form.type === 'income' ? 'income' : 'expense']) || [];
        },
        async saveForm() {
            const f = this.form;
            const original = this.editing === 'new' ? null : this.items.find((i) => i.id === this.editing);
            const data = {
                ...(original?.data || {}),
                type: f.type,
                amount_typed: f.amount,
                occurred_on: f.occurred_on,
                category: f.category || null,
                description: f.description || null,
            };
            if (this.picker?.shared) data.member = f.member;
            if (this.picker?.split && f.type === 'expense') data.paid_by = f.paid_by;
            else delete data.paid_by;
            // A category is required for an expense, unless the device has no list to choose from.
            this.error = checkEntry(data, { categoryRequired: this.categories().length > 0 });
            if (this.error) return;
            const categoryName = this.categories().find((c) => c.id === data.category)?.name || '';
            try {
                if (!original) {
                    await keepEntry({ ws: f.ws, currency: f.currency, categoryName, data });
                } else {
                    const amount = evaluateAmountExpression(String(data.amount_typed));
                    delete data.amount_typed;
                    await store.updateQueue(ctx.account, (q) =>
                        q.map((i) => (i.id === original.id ? { ...i, status: undefined, error: undefined, data: { ...data, amount }, view: { ...i.view, category: categoryName, typed: f.amount } } : i)),
                    );
                    await refreshCounts();
                    changed();
                }
            } catch (e) {
                this.error = t('unsupported');
                return;
            }
            this.editing = null;
            await this.load();
            if (ctx.mode === 'user' || ctx.mode === 'off') runSync();
        },
        async remove(item) {
            if (this.confirmId !== item.id) {
                this.confirmId = item.id;
                return;
            }
            this.confirmId = null;
            await store.updateQueue(ctx.account, (q) => q.filter((i) => i.id !== item.id));
            await refreshCounts();
            changed();
        },
        syncNow() {
            return runSync();
        },
        ...extra.methods,
    };
}

// The offline page: the copy of the figures, and the form to add without a connection.
function offlinePage() {
    return queueComponent({
        async init() {
            this.view = 'loading';
            if (!store.supported() || !ctx.account) {
                this.view = 'empty';
                return;
            }
            if (await store.isLocked()) {
                this.view = 'locked';
                return;
            }
            const index = await store.loadIndex(ctx.account);
            const ids = Object.keys(index.spaces);
            const fromUrl = (location.pathname.match(/^\/w\/([0-9A-Za-z]{26})/) || [])[1];
            const ws = ids.includes(fromUrl) ? fromUrl : ids.includes(index.last) ? index.last : ids[0];
            if (!ws) {
                this.view = this.items.length ? 'queue' : 'empty';
                return;
            }
            await this.show(ws);
            window.addEventListener('online', () => {
                this.backOnline = true;
                // Back to the page that was asked for: it sends what waits and shows fresh figures.
                setTimeout(() => {
                    if (!this.editing && navigator.onLine) location.reload();
                }, 1500);
            });
        },
        methods: {
            isPage: true,
            view: 'loading',
            snap: null,
            backOnline: false,
            async show(ws) {
                this.snap = await store.loadSnapshot(ctx.account, ws);
                this.view = this.snap ? 'ready' : 'empty';
            },
            spaceList() {
                return Object.values(this.spaces).sort((a, b) => a.name.localeCompare(b.name));
            },
            figuresOf() {
                return this.snap ? dateTime(Date.parse(this.snap.generated_at)) : '';
            },
            reload() {
                location.reload();
            },
        },
    });
}

// ---- Logging out erases the device's copy -------------------------------------------

function isLogout(form) {
    try {
        return form instanceof HTMLFormElement && new URL(form.action, location.href).pathname === '/logout';
    } catch (e) {
        return false;
    }
}

async function eraseAndSubmit(form) {
    try {
        await store.wipe();
    } catch (e) {
        // Logging out goes on.
    }
    form.dataset.offlineErased = '1';
    form.submit();
}

function askBeforeLogout(form, count) {
    const dialog = document.getElementById('confirm-dialog');
    const text = t('logout_text', { count });
    if (!dialog?.showModal) {
        if (window.confirm(text)) eraseAndSubmit(form);
        return;
    }
    dialog.querySelector('[data-confirm-title]').textContent = t('logout_title');
    dialog.querySelector('[data-confirm-text]').textContent = text;
    const accept = dialog.querySelector('[data-confirm-accept]');
    accept.textContent = t('logout_action');
    dialog.dataset.tone = 'danger';
    dialog.querySelector('[data-confirm-cancel]').onclick = () => dialog.close();
    dialog.onclick = (e) => e.target === dialog && dialog.close();
    accept.onclick = () => {
        dialog.close();
        eraseAndSubmit(form);
    };
    dialog.showModal();
}

function guardLogout() {
    document.addEventListener(
        'submit',
        (event) => {
            const form = event.target;
            if (!isLogout(form) || form.dataset.offlineErased) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            (async () => {
                let waiting = 0;
                if (ctx.account && store.supported()) {
                    try {
                        // Last chance to send what waits.
                        if (navigator.onLine) await Promise.race([runSync(), new Promise((r) => setTimeout(r, 6000))]);
                        waiting = (await store.readQueue(ctx.account)).length;
                    } catch (e) {
                        waiting = 0;
                    }
                }
                if (waiting > 0) askBeforeLogout(form, waiting);
                else eraseAndSubmit(form);
            })();
        },
        true,
    );
}

// ---- Start -------------------------------------------------------------------------

export function initOffline(Alpine, Livewire) {
    const el = document.getElementById('mbw-offline-text');
    try {
        texts = el ? JSON.parse(el.textContent) : {};
    } catch (e) {
        texts = {};
    }
    const meta = document.querySelector('meta[name="mbw-offline"]');
    ctx.mode = meta?.content || null;
    if (meta) {
        ctx.account = meta.dataset.owner || null;
        ctx.ws = meta.dataset.ws || null;
        ctx.snapshotUrl = meta.dataset.snapshot || '';
        ctx.syncUrl = meta.dataset.sync || '';
        ctx.fresh = meta.dataset.fresh === '1';
    }
    ctx.csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    Alpine.store('offline', {
        supported: store.supported(),
        online: navigator.onLine,
        pending: 0,
        attention: 0,
        syncing: false,
        enabled: ctx.mode === 'user',
        get visible() {
            return !this.online || this.pending + this.attention > 0;
        },
        // The status chip: offline, entries waiting, entries to correct.
        chip() {
            const parts = [];
            if (!this.online) parts.push(t('offline'));
            if (this.pending) parts.push(t('pending', { count: this.pending }));
            if (this.attention) parts.push(t('attention', { count: this.attention }));
            if (parts.length === 1 && !this.online) parts.push(t('offline_hint'));
            return parts.join(' · ');
        },
    });
    state = Alpine.store('offline');

    Alpine.data('quickAddForm', quickAddForm);
    Alpine.data('offlineQueue', () => queueComponent());
    Alpine.data('offlinePage', offlinePage);

    // A Quick Add sent while the network fails half-way is kept on the device instead.
    Livewire?.hook('request', ({ fail, succeed }) => {
        const component = pendingQuickAdd;
        pendingQuickAdd = null;
        if (!component) return;
        fail(({ content }) => {
            if (content === null) component.keep();
        });
        succeed(() => {});
    });

    guardLogout();
    window.addEventListener('online', () => {
        state.online = true;
        if (ctx.mode === 'user' || ctx.mode === 'off') runSync().then(() => refreshSnapshot());
    });
    window.addEventListener('offline', () => (state.online = false));

    if (!store.supported() || !ctx.mode) {
        markReady();
        return;
    }

    const boot = async () => {
        if (ctx.mode === 'guest') {
            await store.lock();
            return;
        }
        if (ctx.mode === 'page') {
            ctx.account = (await store.owner()) || null;
            await refreshCounts();
            return;
        }
        if (!ctx.account) return;
        await store.enter(ctx.account);
        if (ctx.mode === 'off') await store.dropFigures();
        else if (meta.dataset.spaces !== undefined) await store.keepSpaces(ctx.account, meta.dataset.spaces.split(',').filter(Boolean));
        await refreshCounts();
        markReady();
        changed();
        await runSync();
        await refreshSnapshot(ctx.fresh);
        if (ctx.mode === 'user') refreshShell();
    };
    boot().catch(() => {}).finally(() => markReady());
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && ctx.mode === 'user') refreshSnapshot();
    });
}

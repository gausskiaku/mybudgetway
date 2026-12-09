/*
 * End-to-end check of the offline mode in a real browser (Chromium):
 * copy of figures, offline page, entries kept on the device (encrypted),
 * sending once back online, erasing at logout.
 *
 *   1. a server on a database that holds ONLY the demo data
 *      (php artisan migrate:fresh --seed on a scratch database, never the app's)
 *   2. node scripts/offline-check.cjs http://127.0.0.1:8123
 *
 * Exits with code 1 at the first check that fails.
 */
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');

const base = process.argv[2] || 'http://127.0.0.1:8123';
let failures = 0;
const check = (ok, label) => {
    console.log((ok ? '  ok   ' : '  FAIL ') + label);
    if (!ok) failures++;
};

(async () => {
    const browser = await chromium.launch();
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'fr-CA', serviceWorkers: 'allow' });
    const p = await ctx.newPage();
    p.on('pageerror', (e) => console.log('  page error:', e.message));
    await p.addInitScript(() => localStorage.setItem('guideCard', '1'));

    await p.goto(base + '/login');
    await p.fill('input[name=email]', 'alex@demo.test');
    await p.fill('input[name=password]', 'demo-password-1');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);

    await Promise.all([p.waitForNavigation(), p.evaluate(() => {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = '/locale/fr';
        f.innerHTML = '<input name="_token" value="' + document.querySelector('meta[name=csrf-token]').content + '">';
        document.body.append(f);
        f.submit();
    })]);
    await p.waitForLoadState('networkidle');

    const ids = await p.$$eval('[data-menu-item=workspace]', (as) => as.map((a) => a.getAttribute('href').match(/\/w\/([^/]+)/)[1]));
    let shared = null;
    for (const id of ids) if ((await p.request.get(`${base}/w/${id}/household`)).ok()) shared = id;
    check(!!shared, 'a shared space exists in the demo data');

    // 1. Online visit: the copy of figures is saved, the service worker keeps the offline page.
    await p.goto(`${base}/w/${shared}`);
    const hasSnap = () => p.evaluate((id) => new Promise((r) => { const q = indexedDB.open('mbw-offline'); q.onsuccess = () => { const k = q.result.transaction('kv').objectStore('kv').getAllKeys(); k.onsuccess = () => { q.result.close(); r(k.result.includes('snap:' + id)); }; }; q.onerror = () => r(false); }), shared);
    let saved = false;
    for (let i = 0; i < 30 && !saved; i++) { saved = await hasSnap(); if (!saved) await p.waitForTimeout(500); }
    check(saved, 'the dashboard saves a copy of the figures');
    await p.evaluate(() => navigator.serviceWorker.ready);
    await p.reload();
    await p.waitForFunction(async () => !!(await caches.match('/offline')) && !!navigator.serviceWorker.controller, null, { timeout: 15000 });
    check(true, 'the service worker controls the page and keeps the offline page');
    const name = (await p.textContent('[data-testid=workspace-pill]')).trim();

    // The device stores nothing in clear.
    const stored = await p.evaluate(
        () =>
            new Promise((resolve) => {
                const req = indexedDB.open('mbw-offline');
                req.onsuccess = () => {
                    const t = req.result.transaction('kv').objectStore('kv');
                    const all = t.getAll();
                    const keys = t.getAllKeys();
                    all.onsuccess = () => keys.onsuccess = () => resolve({ keys: keys.result.map(String), values: all.result.map((v) => (v instanceof CryptoKey ? 'KEY:' + v.extractable : typeof v === 'object' && v && v.iv ? 'BOX' : JSON.stringify(v))) });
                };
            }),
    );
    check(stored.keys.includes('snap:' + shared) && stored.keys.includes('index'), 'figures and index are stored');
    check(stored.values.includes('KEY:false'), 'the key cannot be read out (non-extractable)');
    check(!stored.values.some((v) => v.includes(name.split(' ')[0])), 'no name or figure stored in clear');

    // 2. Offline: any page shows the offline page with the copy.
    await ctx.setOffline(true);
    await p.goto(`${base}/w/${shared}/planning`).catch(() => {});
    await p.waitForSelector('[data-testid=offline-snapshot]', { timeout: 10000 }).catch(async (e) => { console.log(p.url(), (await p.textContent('body')).replace(/s+/g, ' ').slice(0, 600)); throw e; });
    check((await p.textContent('h1')).includes(name.split(' ')[0]), 'offline page shows the space of the URL');
    check(/\d/.test(await p.textContent('[data-testid=offline-headline]')), 'offline page shows the headline figure');

    // 3. Add an expense offline.
    await p.click('[data-testid=offline-add]');
    await p.fill('#off_amount', '12+8');
    await p.selectOption('#off_category', { index: 1 });
    await p.click('[data-testid=offline-form-save]');
    await p.waitForSelector('[data-testid=offline-item]');
    check((await p.textContent('[data-testid=offline-item]')).includes('20,00'), 'the expense waits on the device (20,00)');

    // 4. Quick Add on an app page while the connection drops.
    await ctx.setOffline(false);
    await p.route('**/offline/transactions', (route) => route.abort()); // keep it waiting for now
    await p.goto(`${base}/w/${shared}`);
    await ctx.setOffline(true);
    await p.click('[data-testid=quick-add-button]');
    await p.fill('#qa_amount', '7,5');
    await p.locator('[data-testid=qa-categories] input[id^=qa_cat_]').first().check({ force: true });
    await p.click('[data-testid=qa-save]');
    await p.waitForFunction(() => Alpine.store('offline').pending === 2, null, { timeout: 8000 }).catch(async (e) => { console.log(await p.evaluate(() => JSON.stringify({ s: Alpine.store('offline'), err: document.querySelector('[data-testid=qa-offline-error]')?.textContent, on: navigator.onLine, type: document.querySelector('[data-testid=quick-add-form]').dataset.type, cat: document.querySelector('input[id^=qa_cat_]:checked')?.value }))); throw e; });
    check((await p.textContent('[data-testid=offline-status]')).includes('2'), 'status chip: 2 entries waiting');

    // 5. Back online: both are sent, once.
    await p.unroute('**/offline/transactions');
    const before = await (await p.request.get(`${base}/w/${shared}/transactions`)).text();
    await ctx.setOffline(false);
    await p.waitForFunction(() => Alpine.store('offline').pending === 0 && !Alpine.store('offline').syncing, null, { timeout: 15000 });
    await p.evaluate(() => window.dispatchEvent(new Event('online'))); // a second "online": nothing sent twice
    await p.waitForTimeout(1500);
    const after = await (await p.request.get(`${base}/w/${shared}/transactions`)).text();
    const count = (html, amount) => (html.match(new RegExp(amount.replace(',', '[,.]'), 'g')) || []).length;
    check(count(after, '20,00') === count(before, '20,00') + 1, 'the offline-page expense was saved once');
    check(count(after, '7,50') === count(before, '7,50') + 1, 'the Quick Add expense was saved once');
    check(!(await p.isVisible('[data-testid=offline-status]')), 'status chip gone once everything is sent');

    // 6. Logout with an entry still waiting: asked first, then everything is erased.
    await p.route('**/offline/transactions', (route) => route.abort());
    await ctx.setOffline(true);
    await p.click('[data-testid=quick-add-button]');
    await p.fill('#qa_amount', '3');
    await p.locator('[data-testid=qa-categories] input[id^=qa_cat_]').first().check({ force: true });
    await p.click('[data-testid=qa-save]');
    await p.waitForFunction(() => Alpine.store('offline').pending === 1, null, { timeout: 8000 });
    await ctx.setOffline(false);
    await p.evaluate(() => document.querySelector('form[action$="/logout"]').requestSubmit());
    await p.waitForSelector('#confirm-dialog[open]', { timeout: 10000 });
    check((await p.textContent('#confirm-dialog')).includes('1 ajout'), 'logout warns about the entry not sent');
    await Promise.all([p.waitForNavigation(), p.click('#confirm-dialog [data-confirm-accept]')]);
    const dbs = await p.evaluate(async () => (await indexedDB.databases()).map((d) => d.name));
    check(!dbs.includes('mbw-offline') || (await p.evaluate(() => new Promise((r) => { const q = indexedDB.open('mbw-offline'); q.onsuccess = () => { const t = q.result.transaction('kv').objectStore('kv').getAllKeys(); t.onsuccess = () => r(t.result.length === 0 || t.result.every((k) => k === 'owner' || k === 'locked' || k === 'key')); }; q.onerror = () => r(true); }))), 'logout erased the offline data');

    await ctx.setOffline(true);
    await p.goto(`${base}/w/${shared}`).catch(() => {});
    await p.waitForSelector('[data-testid=offline-empty]', { state: 'visible', timeout: 10000 });
    check(!(await p.isVisible('[data-testid=offline-snapshot]')), 'after logout the offline page shows no figure');

    await browser.close();
    console.log(failures ? `${failures} check(s) failed` : 'all offline checks passed');
    process.exit(failures ? 1 : 0);
})().catch((e) => {
    console.error(e);
    process.exit(1);
});

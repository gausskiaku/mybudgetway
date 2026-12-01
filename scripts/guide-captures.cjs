/*
 * Pictures of the user guide (public/guide-images/{fr,en}/*.webp), taken on a phone
 * screen with the demo data. Run after a visible change:
 *
 *   1. a server on a database that holds ONLY the demo data
 *      (php artisan migrate:fresh --seed on a scratch database, never the app's)
 *   2. npm i --no-save playwright && node scripts/guide-captures.cjs http://127.0.0.1:8123
 *
 * Playwright writes PNG files in storage/app/guide-captures; GD (PHP) turns
 * them into WebP.
 */
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const base = process.argv[2] || 'http://127.0.0.1:8123';
const root = path.join(__dirname, '..');
const tmp = path.join(root, 'storage/app/guide-captures');

const php = `
$in = $argv[1]; $out = $argv[2];
$img = imagecreatefrompng($in); imagepalettetotruecolor($img);
$small = imagescale($img, 600); imagewebp($small, $out, 80);
`;

(async () => {
    fs.mkdirSync(tmp, { recursive: true });
    const browser = await chromium.launch();
    for (const locale of ['fr', 'en']) {
        const out = path.join(root, 'public/guide-images', locale);
        fs.mkdirSync(out, { recursive: true });
        const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, hasTouch: true, isMobile: true, locale: locale === 'fr' ? 'fr-CA' : 'en-CA' });
        const p = await ctx.newPage();
        await p.addInitScript(() => localStorage.setItem('guideCard', '1'));
        await p.goto(base + '/login');
        await p.fill('input[name=email]', 'alex@demo.test');
        await p.fill('input[name=password]', 'demo-password-1');
        await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
        // The interface language belongs to the account: switch it first.
        await p.evaluate((l) => {
            const f = document.createElement('form');
            f.method = 'POST';
            f.action = '/locale/' + l;
            f.innerHTML = `<input name="_token" value="${document.querySelector('meta[name=csrf-token]').content}">`;
            document.body.append(f);
            f.submit();
        }, locale);
        await p.waitForTimeout(1500);

        const ids = await p.$$eval('[data-menu-item=workspace]', (as) => as.map((a) => a.getAttribute('href').match(/\/w\/[^/]+/)[0]));
        let ws = null;
        for (const id of ids) {
            const r = await p.request.get(base + id + '/household');
            if (r.ok()) ws = id; // the shared space is the only one with a household page
        }
        const go = async (url) => { await p.goto(base + url); await p.waitForTimeout(900); };
        const sheet = async (name) => { await p.evaluate((n) => window.dispatchEvent(new CustomEvent('open-sheet', { detail: n })), name); await p.waitForTimeout(600); };
        const shot = async (name) => {
            await p.evaluate(() => { document.activeElement?.blur(); document.querySelectorAll('[role=status]').forEach((e) => e.remove()); });
            const png = path.join(tmp, `${locale}-${name}.png`);
            await p.screenshot({ path: png });
            execFileSync('php', ['-r', php, png, path.join(out, name + '.webp')]);
            console.log(locale, name, Math.round(fs.statSync(path.join(out, name + '.webp')).size / 1024) + ' Ko');
        };
        const top = (selector, offset = 90) => p.evaluate(([s, o]) => { const e = document.querySelector(s); if (e) window.scrollTo(0, e.getBoundingClientRect().top + scrollY - o); }, [selector, offset]);

        await go(ws + '/welcome'); await shot('start');
        await go(ws + '/'); await shot('overview');
        await go(ws + '/planning?view=monthly'); await shot('planning');
        await top('[data-testid=line-search]', 150);
        {
            // A line held above another one.
            const grips = await p.$$('ul[data-lines] li[data-parent=""] [data-grip]');
            const a = await grips[2].boundingBox();
            const row = await p.$('ul[data-lines] li[data-line]');
            const b = await row.boundingBox();
            await p.mouse.move(a.x + a.width / 2, a.y + a.height / 2);
            await p.mouse.down();
            await p.mouse.move(a.x + 60, (a.y + b.y) / 2);
            await p.mouse.move(a.x + 60, b.y + b.height / 2);
            await p.waitForTimeout(300);
            await shot('lines');
            await p.keyboard.press('Escape');
            await p.mouse.up();
        }
        await go(ws + '/planning?view=monthly');
        await p.evaluate(() => document.querySelector('[data-testid=category-row]').click());
        await p.waitForTimeout(500);
        await p.evaluate(() => { const d = document.querySelector('[data-testid=fixed-expense]'); d.open = true; d.scrollIntoView({ block: 'center' }); });
        await p.waitForTimeout(300); await shot('recurring');
        await go(ws + '/income');
        await p.evaluate(() => document.querySelector('[data-testid=income-schedule]').click());
        await p.waitForTimeout(600); await shot('income');
        await go(ws + '/transactions'); await sheet('quick-add'); await shot('transactions');
        await go(ws + '/goals');
        await p.evaluate(() => { const d = document.querySelector('[data-testid=goal-legend]'); if (d) d.open = true; });
        await shot('goals');
        await go(ws + '/circles');
        const card = await p.$('[data-testid=circle-card]');
        if (card) { await card.click(); await p.waitForTimeout(900); }
        await shot('circles');
        await go(ws + '/debts'); await shot('debts');
        await go(ws + '/wealth'); await shot('wealth');
        await go(ws + '/household'); await shot('household');
        await go(ws + '/reports'); await shot('reports');
        await go(ws + '/what-if').catch(() => {});
        const scenario = await p.$('main a[href*="/what-if/"], main a[href*="/whatif/"]');
        if (scenario) { await scenario.click(); await p.waitForTimeout(1200); }
        await shot('whatif');
        await go(ws + '/members'); await shot('members');
        await go('/settings'); await shot('settings');
        await ctx.close();
    }
    await browser.close();
    fs.rmSync(tmp, { recursive: true, force: true });
})();

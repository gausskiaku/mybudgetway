/*
 * Pictures of the "closing" guide topic (month-end closing of a shared budget):
 * public/guide-images/{fr,en}/closing.webp and closing-surplus.webp.
 *
 *   1. a scratch database (never the app's): php artisan migrate, then the data of
 *      the guide's example (Noah 3 000, Ines 2 000, personal allowance 400 in equal
 *      parts; November: Noah pays 1 800 + 300, Ines 500; cash box kept by Noah),
 *      users noah-fr@demo.test and noah-en@demo.test
 *   2. node scripts/guide-captures-closing.cjs http://127.0.0.1:8123
 */
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const base = process.argv[2] || 'http://127.0.0.1:8123';
const month = process.argv[3] || '2026-11';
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
        const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, hasTouch: true, isMobile: true, locale: locale === 'fr' ? 'fr-CA' : 'en-CA' });
        const p = await ctx.newPage();
        await p.addInitScript(() => localStorage.setItem('guideCard', '1'));
        await p.goto(base + '/login');
        await p.fill('input[name=email]', `noah-${locale}@demo.test`);
        await p.fill('input[name=password]', 'demo-password-1');
        await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);

        const ids = await p.$$eval('[data-menu-item=workspace]', (as) => as.map((a) => a.getAttribute('href').match(/\/w\/[^/]+/)[0]));
        let ws = null;
        for (const id of ids) {
            const r = await p.request.get(base + id + '/household');
            if (r.ok()) ws = id;
        }
        const shot = async (name) => {
            await p.evaluate(() => { document.activeElement?.blur(); document.querySelectorAll('[role=status]').forEach((e) => e.remove()); });
            const png = path.join(tmp, `${locale}-${name}.png`);
            await p.screenshot({ path: png });
            execFileSync('php', ['-r', php, png, path.join(out, name + '.webp')]);
            console.log(locale, name, Math.round(fs.statSync(path.join(out, name + '.webp')).size / 1024) + ' Ko');
        };

        await p.goto(`${base}${ws}/household/closing?month=${month}`);
        await p.waitForTimeout(900);
        await p.evaluate(() => { const e = document.querySelector('[data-testid=settlement-summary]'); window.scrollTo(0, e.getBoundingClientRect().top + scrollY - 70); });
        await shot('closing');

        // The surplus window: 500 into the goal, 500 shared 50/50.
        await p.click('[data-testid=close-open]');
        await p.waitForTimeout(600);
        const sheet = p.locator('form:has(input[name=month][type=hidden]):has([data-testid=close])');
        await sheet.getByRole('button', { name: locale === 'fr' ? '+ Objectif' : '+ Goal' }).click();
        await sheet.getByRole('button', { name: locale === 'fr' ? '+ Partage' : '+ Share' }).click();
        await sheet.locator('input[name="hand_out[0][amount]"]').fill(locale === 'fr' ? '500,00' : '500.00');
        await sheet.locator('select[name="hand_out[0][goal]"]').selectOption({ index: 1 });
        await sheet.locator('input[name="hand_out[1][amount]"]').fill(locale === 'fr' ? '500,00' : '500.00');
        await p.waitForTimeout(400);
        await shot('closing-surplus');
        await ctx.close();
    }
    await browser.close();
})();

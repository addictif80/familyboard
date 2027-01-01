// Menu en 6 univers (Playwright) : FB_URL ; compte de l'instance d'essai.
const { chromium } = require('playwright');
const BASE = process.env.FB_URL || 'https://board.test';
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0;
  const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  for (const [w, h, name] of [[1280, 800, 'desktop'], [390, 800, 'mobile']]) {
    const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: w, height: h } });
    const p = await ctx.newPage();
    await p.goto(BASE + '/login'); await p.fill('input[name=email]', 'alice@famille-a.test'); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    await p.evaluate(() => document.querySelectorAll('.modal-overlay').forEach(m => m.remove()));
    if (name === 'mobile') { const plus = p.locator('text=Plus').last(); if (await plus.count()) await plus.click().catch(() => {}); await p.waitForTimeout(500); }
    const labels = await p.locator('.nav-section-label').allInnerTexts();
    console.log(name, labels.map(x => x.trim()).join(' | '));
    const want = ['Famille', 'Coparentalité', 'Maison', 'Enfants', 'Finances', 'Documents'];
    t(name + ' : 6 univers', want.every(x => labels.some(l => l.toLowerCase().includes(x.toLowerCase()))));
    t(name + ' : plus d\'ancienne section', !labels.some(l => /quotidien|échanges|démarches|souvenirs/i.test(l)));
    t(name + ' : pas de débordement', !(await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2)));
    await p.screenshot({ path: `/tmp/menu_univers_${name}.png` });
    await ctx.close();
  }
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();

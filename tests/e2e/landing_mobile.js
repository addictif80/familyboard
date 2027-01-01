// En-tête de la page d'accueil publique, de 320 à 1280 px (Playwright) : FB_URL, FB_SHOT.
const { chromium } = require('playwright');
const BASE = process.env.FB_URL || 'https://board.test';
const sh = process.env.FB_SHOT || '/tmp';
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0;
  const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  for (const w of [320, 390, 768, 1280]) {
    const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: w, height: 800 } });
    const p = await ctx.newPage();
    await p.goto(BASE + '/'); await p.waitForTimeout(500);
    const vis = sel => p.evaluate(s => { const e = document.querySelector(s); return !!e && getComputedStyle(e).display !== 'none' && e.getBoundingClientRect().width > 0; }, sel);
    t(w + ' : pas de débordement horizontal', !(await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2)));
    const cta = await p.evaluate(() => { const r = document.querySelector('.landing-nav-cta').getBoundingClientRect(); return r.right <= innerWidth && r.left >= 0; });
    t(w + ' : bouton d\'inscription entièrement visible', cta);
    if (w <= 860) {
      t(w + ' : bouton ☰ visible', await vis('#landing-burger'));
      t(w + ' : liens masqués fermé', !(await vis('.landing-nav-link')));
      await p.screenshot({ path: `${sh}/landing_${w}_ferme.png`, clip: { x: 0, y: 0, width: w, height: 130 } });
      await p.click('#landing-burger'); await p.waitForTimeout(250);
      t(w + ' : menu ouvert, liens visibles', await vis('.landing-nav-link'));
      t(w + ' : aria-expanded=true', (await p.getAttribute('#landing-burger', 'aria-expanded')) === 'true');
      await p.screenshot({ path: `${sh}/landing_${w}_ouvert.png`, clip: { x: 0, y: 0, width: w, height: 420 } });
      await p.click('.landing-nav-link >> text=Fonctionnalités'); await p.waitForTimeout(300);
      t(w + ' : menu refermé après un lien', !(await vis('.landing-nav-link')));
      await p.click('#landing-burger'); await p.keyboard.press('Escape');
      t(w + ' : Échap referme', !(await vis('.landing-nav-link')));
    } else {
      t(w + ' : ☰ caché, liens visibles', !(await vis('#landing-burger')) && await vis('.landing-nav-link'));
    }
    await ctx.close();
  }
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();

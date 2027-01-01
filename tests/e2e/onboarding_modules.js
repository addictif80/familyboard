// Essai navigateur (Playwright) : FB_URL ; comptes de l'instance d'essai (voir docs/TESTS.md). Écrit dans la base : ne pas lancer en production.
const { chromium } = require('playwright');
const BASE = process.env.FB_URL || 'https://board.test';
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0;
  const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  for (const [email, label] of [['bruno@famille-b.test', 'gratuit'], ['alice@famille-a.test', 'premium']]) {
    const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 390, height: 800 } });
    const p = await ctx.newPage();
    await p.goto(BASE + '/login'); await p.fill('input[name=email]', email); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    await p.goto(BASE + '/onboarding/modules');
    await p.evaluate(() => document.querySelectorAll('.modal-overlay').forEach(m => m.remove()));
    const n = await p.locator('input[name="modules[]"]').count();
    const vals = await p.locator('input[name="modules[]"]').evaluateAll(e => e.map(x => x.value));
    console.log(label, n, 'modules proposés');
    if (label === 'gratuit') { t('gratuit : seulement l\'offre gratuite', n <= 10 && !vals.includes('budget')); t('mention Premium', (await p.content()).includes('inclus avec Premium') || (await p.content()).includes('sont inclus avec Premium')); }
    else { t('premium : tous', n >= 40); }
    const ov = await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2); t(label + ' : pas de débordement mobile', !ov);
    await p.screenshot({ path: `/tmp/onboarding_modules_${label}.png`, fullPage: false });
    if (label === 'gratuit') {
      // tentative de contournement : on envoie un module Premium dans le formulaire
      await p.evaluate(() => { const f = document.getElementById('ob-modules-form'); const i = document.createElement('input'); i.type='hidden'; i.name='modules[]'; i.value='budget'; f.appendChild(i); });
      await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
      t('redirigé vers le configurateur', p.url().endsWith('/onboarding'));
    }
    await ctx.close();
  }
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();

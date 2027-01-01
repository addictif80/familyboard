// Essai navigateur (Playwright) : FB_URL ; comptes de l'instance d'essai (voir docs/TESTS.md). Écrit dans la base : ne pas lancer en production.
const { chromium } = require('playwright');
const BASE = process.env.FB_URL || 'https://board.test';
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0;
  const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1200, height: 900 } });
  const p = await ctx.newPage();
  await p.goto(BASE + '/login'); await p.fill('input[name=email]', 'alice@famille-a.test'); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  const kill = () => p.evaluate(() => document.querySelectorAll('.modal-overlay').forEach(m => m.remove()));
  await p.goto(BASE + '/onboarding/modules'); await kill();
  await p.click('[data-profile=essential]');
  const checked = await p.locator('input[name="modules[]"]:checked').evaluateAll(e => e.map(x => x.value));
  t('profil Essentiel : 6 modules cochés', checked.length === 6 && checked.includes('calendar') && !checked.includes('budget'));
  await Promise.all([p.waitForNavigation(), p.click('#ob-modules-form button[type=submit]')]);
  t('suite : configurateur', p.url().endsWith('/onboarding'));
  await kill();
  t('étape Budget masquée', !(await p.locator('button[data-step=budget]').isVisible()));
  t('étape Scolarité masquée', !(await p.locator('button[data-step=school]').isVisible()));
  await p.click('button:has-text("Suivant")'); // enfants -> membres
  await p.click('#ob-step-next, .onboarding-step-panel[data-step=members] .btn-primary');
  const vis = await p.evaluate(() => Array.from(document.querySelectorAll('.onboarding-step-panel')).find(x => x.style.display !== 'none').dataset.step);
  t('Membres → saute scolarité/pro/budget → Terminé', vis === 'done');
  await p.goto(BASE + '/budget'); t('Budget désactivé répond (module désactivé)', /désactiv/i.test(await p.content()));
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();

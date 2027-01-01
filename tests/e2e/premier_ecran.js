// Premier écran après connexion (Playwright) : FB_URL, FB_SHOT (dossier des captures) ; compte de l'instance d'essai, vide tours_seen avant.
const { chromium } = require('playwright');
const BASE = process.env.FB_URL || 'https://board.test';
const sh = process.env.FB_SHOT || '/tmp';
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0;
  const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 390, height: 800 } });
  const p = await ctx.newPage();
  const banner = () => p.evaluate(() => { const e = document.getElementById('pwa-onboarding-banner'); return !!e && getComputedStyle(e).display !== 'none'; });
  const tour = () => p.evaluate(() => { const e = document.getElementById('tour-modal'); return !!e && getComputedStyle(e).display !== 'none'; });
  await p.goto(BASE + '/login'); await p.fill('input[name=email]', 'alice@famille-a.test'); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await p.waitForTimeout(800);
  // 1re page après connexion, visite guidée jamais vue : fenêtre d'aide seule, pas de bandeau
  t('page 1 : visite guidée affichée (jamais vue)', await tour());
  t('page 1 : pas de bandeau d\'installation', !(await banner()));
  await p.screenshot({ path: sh + '/premier_ecran_1.png' });
  await p.evaluate(() => Tour.close()); await p.waitForTimeout(600);
  await p.goto(BASE + '/calendar'); await p.waitForTimeout(600);
  await p.evaluate(() => document.getElementById('tour-modal') && Tour.close && Tour.close()); await p.waitForTimeout(600);
  t('page 2 : toujours pas de bandeau', !(await banner()));
  await p.goto(BASE + '/calendar'); await p.waitForTimeout(800);   // visite déjà vue : rien ne s'ouvre
  t('page 3 : bandeau affiché', await banner());
  await p.screenshot({ path: sh + '/premier_ecran_3.png' });
  await p.click('#pwa-onboarding-close'); await p.waitForTimeout(200);
  t('✕ masque le bandeau', !(await banner()));
  await p.goto(BASE + '/calendar'); await p.waitForTimeout(800);
  t('masqué sur la page suivante', !(await banner()));
  t('pas de débordement mobile', !(await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2)));
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();

// Page « Croissance » de l'admin : l'entonnoir s'affiche sans erreur JS (Playwright, instance d'essai, compte superadmin de l'instance).
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch({ args: ['--ignore-certificate-errors', '--no-proxy-server'] });
  const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } }); const p = await ctx.newPage();
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto('https://board.test/admin/login'); await p.fill('input[name=username]', 'superadmin'); await p.fill('input[name=password]', 'Adm1n-Test-2026!xx');
  await Promise.all([p.waitForNavigation().catch(() => {}), p.click('form button[type=submit]')]);
  await p.goto('https://board.test/admin/statistiques/croissance?period=90d', { waitUntil: 'networkidle' });
  const html = await p.content(); const body = (await p.innerText('body')).replace(/\s+/g, ' ');
  const i = body.indexOf('Entonnoir'); console.log('url', p.url().replace('https://board.test', ''), '| entonnoir présent:', i >= 0, '| erreurs JS:', errs.length);
  console.log(i >= 0 ? body.slice(i, i + 700) : body.slice(0, 200));
  await (await p.$('figure.viz-wide:has-text("Entonnoir")'))?.screenshot({ path: '/tmp/claude-0/s/897193120784/scratchpad/funnel.png' });
  await b.close();
})();

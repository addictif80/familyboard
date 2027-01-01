// Budget : carte « échéances des 30 prochains jours » (bureau + mobile 390 px), sans débordement ni erreur JS. Instance d'essai, compte alice.
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch({ args: ['--ignore-certificate-errors', '--no-proxy-server'] });
  let ok = 0, ko = 0; const t = (l, c) => { console.log((c ? 'OK     ' : 'ÉCHEC  ') + l); c ? ok++ : ko++; };
  for (const [vw, name] of [[1280, 'bureau'], [390, 'mobile']]) {
    const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: vw, height: 900 } }); const p = await ctx.newPage();
    const errs = []; p.on('pageerror', e => { errs.push(e.message); console.log('   erreur JS :', e.message.slice(0,200)); });
    await p.goto('https://board.test/login'); await p.fill('input[name=email]', 'alice@famille-a.test'); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
    await Promise.all([p.waitForNavigation().catch(() => {}), p.click('form button[type=submit]')]);
    await p.goto('https://board.test/budget', { waitUntil: 'networkidle' });
    await p.keyboard.press('Escape'); await p.waitForTimeout(400);
    const card = await p.$('#budget-upcoming'); t(name + ' : carte « échéances » présente', !!card);
    const txt = card ? (await card.innerText()).replace(/\s+/g, ' ') : '';
    t(name + ' : titre « prochains jours »', /prochains jours/.test(txt));
    t(name + ' : totaux « À payer » et « À recevoir » ou état vide', /À payer.*À recevoir/.test(txt) || /Aucune échéance/.test(txt));
    t(name + ' : pas de débordement horizontal', await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    t(name + ' : aucune erreur JS', errs.length === 0);
    if (card) await card.screenshot({ path: `/tmp/claude-0/s/897193120784/scratchpad/upcoming-${name}.png` });
    console.log('   ', txt.slice(0, 260));
    await ctx.close();
  }
  console.log(`${ok} ok, ${ko} échec(s)`); await b.close();
})();

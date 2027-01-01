const { chromium } = require('playwright');
const fs = require('fs');
const routes = fs.readFileSync('/tmp/claude-0/s/897193120784/scratchpad/routes.txt', 'utf8').split('\n').filter(Boolean)
  .filter(r => !/logout|delete|export|download|feed|webhook|callback|oauth|sso|\.ics|\.json|\.xml|sw\.js|manifest/.test(r));
(async () => {
  const b = await chromium.launch({ args: ['--ignore-certificate-errors', '--no-proxy-server'] });
  const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } });
  const p = await ctx.newPage();
  const viol = {}; const jserr = {}; let cur = '';
  p.on('console', m => { const t = m.text(); if (/Content Security Policy|Refused to/i.test(t)) (viol[cur] ||= []).push(t.slice(0, 200)); });
  p.on('pageerror', e => (jserr[cur] ||= []).push(e.message.slice(0, 140)));
  await p.goto('https://board.test/login'); await p.fill('input[name=email]', 'alice@famille-a.test'); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
  await Promise.all([p.waitForNavigation().catch(() => {}), p.click('form button[type=submit]')]);
  let n = 0;
  for (const r of ['/', ...routes]) { cur = r; n++;
    try { await p.goto('https://board.test' + r, { waitUntil: 'load', timeout: 20000 }); await p.waitForTimeout(250); } catch (e) {} }
  console.log('pages visitées :', n);
  const keys = Object.keys(viol);
  console.log('pages avec violation CSP :', keys.length);
  const uniq = {}; keys.forEach(k => viol[k].forEach(m => { const s = m.replace(/nonce-[\w-]+/, 'nonce-X'); (uniq[s] ||= []).push(k); }));
  Object.entries(uniq).slice(0, 12).forEach(([m, ks]) => console.log(' -', m, '\n    pages:', [...new Set(ks)].slice(0, 5).join(' ')));
  const je = Object.keys(jserr); console.log('pages avec erreur JS :', je.length); je.slice(0, 12).forEach(k => console.log(' -', k, jserr[k][0]));
  await b.close();
})();

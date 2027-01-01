// Chaîne d'empreintes du journal parental sur l'instance (Playwright) : envoi, scellement, vérification, export, falsification en base. FB_URL, compte de l'instance d'essai ; nettoie ses messages.
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const BASE = process.env.FB_URL || 'https://board.test';
const sql = q => execSync(`mariadb -uroot familyboard -N -e "${q}"`).toString().trim();
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0; const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  const ctx = await b.newContext({ ignoreHTTPSErrors: true }); const p = await ctx.newPage();
  await p.goto(BASE + '/login'); await p.fill('input[name=email]', 'alice@famille-a.test'); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  const hdr = { 'X-Requested-With': 'XMLHttpRequest' };
  const send = async txt => (await ctx.request.post(BASE + '/api/comm-log/send', { data: { content: txt }, headers: hdr })).json();
  const a = await send('CHAIN-E2E message 1'), c = await send('CHAIN-E2E message 2');
  t('envois acceptés', a.success && c.success);
  const rows = sql("select id, chain_kind, length(chain_hash) from comm_log_messages where content like 'CHAIN-E2E%' order by id");
  t('messages scellés à l\'envoi (live, 64 car.)', rows.split('\n').every(l => /live\t64$/.test(l)) && rows.split('\n').length === 2);
  let v = await (await ctx.request.get(BASE + '/api/comm-log/integrity', { headers: hdr })).json();
  t('API : chaîne intacte', v.ok === true && v.sealed >= 2 && v.head && v.head.length === 64);
  // interface : bouton de vérification
  await p.goto(BASE + '/comm-log'); await p.evaluate(() => document.querySelectorAll('.modal-overlay').forEach(e => e.remove()));
  await p.click('#cl-verify'); await p.waitForTimeout(800);
  const msg = await p.textContent('#cl-verify-result'); t('interface : « Chaîne intacte » ' + msg, /intacte/.test(msg));
  // export PDF : en-tête honnête
  const r = await ctx.request.get(BASE + '/comm-log/export'); t('export PDF 200', r.status() === 200 && (r.headers()['content-type'] || '').includes('pdf'));
  // falsification directe en base -> détectée
  const id = a.message.id; sql(`update comm_log_messages set content='FALSIFIE' where id=${id}`);
  v = await (await ctx.request.get(BASE + '/api/comm-log/integrity', { headers: hdr })).json();
  t('falsification détectée sur le bon message', v.ok === false && v.problems.some(x => x.type === 'modifie' && x.id === id));
  await p.click('#cl-verify'); await p.waitForTimeout(800);
  const msg2 = await p.textContent('#cl-verify-result'); t('interface : anomalie affichée ' + msg2, /anomalie/.test(msg2));
  // nettoyage
  sql("delete from comm_log_messages where content in ('FALSIFIE') or content like 'CHAIN-E2E%'");
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();

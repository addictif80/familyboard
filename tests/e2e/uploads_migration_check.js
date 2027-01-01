// Contrôles APRÈS migration des images legacy (Playwright) : FB_URL, FB_ALBUM_TOKEN (jeton d'un album public) ; ids /files/8-11 = données d'essai, à adapter.
const { chromium } = require('playwright');
const BASE = process.env.FB_URL || 'https://board.test';
const TOKEN = process.env.FB_ALBUM_TOKEN;
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0;
  const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  const login = async (email) => { const c = await b.newContext({ ignoreHTTPSErrors: true }); const p = await c.newPage();
    await p.goto(BASE + '/login'); await p.fill('input[name=email]', email); await p.fill('input[name=password]', 'Test-Passw0rd!2026');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]); return c; };
  const type = async (c, path) => { const r = await c.request.get(BASE + path); return [r.status(), r.headers()['content-type'] || '']; };
  const A = await login('alice@famille-a.test'), B = await login('bruno@famille-b.test'), anon = await b.newContext({ ignoreHTTPSErrors: true });
  const isImg = ([s, ct]) => s === 200 && ct.startsWith('image/');
  // familles : A voit ses 3 images (avatar 8, post 10, album 11), B voit la sienne (9) et pas celles de A
  for (const id of [8, 10, 11]) t(`A lit /files/${id}`, isImg(await type(A, '/files/' + id)));
  for (const id of [8, 10, 11]) t(`B ne lit pas /files/${id} (famille A)`, (await type(B, '/files/' + id))[0] === 404);
  t('B lit son avatar /files/9', isImg(await type(B, '/files/9')));
  t('A ne lit pas /files/9 (famille B)', (await type(A, '/files/9'))[0] === 404);
  for (const id of [8, 9, 10, 11]) { const [s, ct] = await type(anon, '/files/' + id); t(`anonyme refusé sur /files/${id}`, !(s === 200 && ct.startsWith('image/'))); }
  // pages réelles : l'image s'affiche (naturalWidth > 0)
  const pa = await A.newPage(); await pa.goto(BASE + '/wall'); await pa.waitForTimeout(800);
  const wallImg = await pa.evaluate(() => Array.from(document.querySelectorAll('img')).filter(i => /\/files\/10/.test(i.src)).map(i => i.complete && i.naturalWidth > 0));
  t('mur : image du post affichée', wallImg.length > 0 && wallImg.every(Boolean));
  // album public : jeton valide -> image visible sans session ; autre jeton / autre album -> 404
  const pp = await anon.newPage(); await pp.goto(BASE + '/album/' + TOKEN); await pp.waitForTimeout(800);
  const pub = await pp.evaluate(() => Array.from(document.querySelectorAll('img[onclick^=apViewPhoto]')).map(i => [i.getAttribute('src'), i.complete && i.naturalWidth > 0]));
  console.log('album public', JSON.stringify(pub));
  t('album public : image affichée sans session', pub.length > 0 && pub.every(x => x[1]));
  t('album public : jeton bidon refusé', (await anon.request.get(BASE + '/album/jetonbidon/photo/3')).status() === 404);
  t('album public : photo d\'un autre album refusée', (await anon.request.get(BASE + `/album/${TOKEN}/photo/1`)).status() === 404);
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();

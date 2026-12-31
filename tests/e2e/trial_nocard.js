// Essai sans carte sur l'instance (Playwright) : inscription avec carte exigée (défaut) puis sans carte, essai local, accès Premium, expiration, choix Premium/Gratuit. Crée puis supprime ses familles « Famille Essai ». Jamais en production.
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const BASE = process.env.FB_URL || 'https://board.test';
const sql = q => execSync('mariadb -uroot familyboard -N', { input: q }).toString().trim();
(async () => {
  const b = await chromium.launch(); let ok = 0, ko = 0; const t = (l, c) => { if (c) ok++; else { ko++; console.log('ÉCHEC', l); } };
  const register = async (tag) => {
    const ctx = await b.newContext({ ignoreHTTPSErrors: true }); const p = await ctx.newPage();
    await p.goto(BASE + '/register');
    await p.fill('input[name=name]', 'Essai ' + tag); await p.fill('input[name=email]', `essai-${tag}@famille-z.test`);
    await p.fill('input[name=password]', 'Test-Passw0rd!2026'); await p.fill('input[name=family_name]', 'Famille Essai ' + tag);
    await p.check('input[name=accept_terms]');
    await Promise.all([p.waitForNavigation({ timeout: 20000 }), p.click('form button[type=submit]')]);
    return { ctx, p };
  };
  // 1) défaut (carte exigée) : redirection vers l'abonnement, aucun essai local
  sql("delete from app_settings where `key`='sub_trial_requires_card'");
  let r = await register('A' + Date.now() % 100000);
  t('défaut : redirigé vers /abonnement (carte exigée) ' + r.p.url(), /\/abonnement|\/settings\/offre/.test(r.p.url()));
  const fidA = sql("select family_id from users where email like 'essai-A%@famille-z.test' order by id desc limit 1");
  t('défaut : aucun essai local', ['', 'none'].includes(sql(`select status from family_subscriptions where family_id=${fidA}`)));
  // 2) sans carte : onboarding des modules, essai local, accès Premium
  sql("insert into app_settings (`key`, value) values ('sub_trial_requires_card','0') on duplicate key update value='0'");
  r = await register('B' + Date.now() % 100000);
  t('sans carte : onboarding des modules ' + r.p.url(), /\/onboarding\/modules/.test(r.p.url()));
  const fidB = sql("select family_id from users where email like 'essai-B%@famille-z.test' order by id desc limit 1");
  const row = sql(`select status, trial_used, datediff(trial_ends_at, now()), stripe_subscription_id is null from family_subscriptions where family_id=${fidB}`).split('\t');
  t('essai local : trialing, trial_used=1, ~14 j, sans Stripe ' + row.join('|'), row[0] === 'trialing' && row[1] === '1' && ['13', '14'].includes(row[2]) && row[3] === '1');
  const cards = await r.p.locator('.mod-choice, [data-module], input[name="modules[]"], input[type=checkbox][name*=module]').count();
  t('catalogue Premium complet proposé (' + cards + ' modules)', cards > 30);
  // 3) l'accès Premium fonctionne vraiment (module non gratuit)
  const rs = await r.ctx.request.get(BASE + '/budget'); const html = await rs.text();
  t('module Premium (budget) accessible pendant l\'essai', rs.status() === 200 && !/abonnement\/choix|Passez Premium|fonctionnalité Premium/i.test(html.slice(0, 4000)));
  // 4) fin d'essai : le cron fait basculer, puis choix Premium/Gratuit
  sql(`update family_subscriptions set trial_ends_at = now() - interval 1 hour where family_id=${fidB}`);
  execSync("cd /home/user/fbenv/app && runuser -u www-data -- php -r \"chdir('/home/user/fbenv/app'); require 'config/config.php'; require 'vendor/autoload.php'; spl_autoload_register(function(\\$c){\\$f='/home/user/fbenv/app/src/'.str_replace(['App\\\\\\\\','\\\\\\\\'],['','/'],\\$c).'.php'; if(is_file(\\$f)) require \\$f;}); App\\\\Models\\\\FamilySubscription::expireUnconvertedTrials();\"");
  t('après expiration : annulé', sql(`select status from family_subscriptions where family_id=${fidB}`) === 'canceled');
  await r.p.goto(BASE + '/'); await r.p.waitForTimeout(800);
  t('après expiration : choix Premium / Gratuit proposé ' + r.p.url(), /abonnement\/choix/.test(r.p.url()));
  // nettoyage
  sql("delete from app_settings where `key`='sub_trial_requires_card'");
  for (const f of [fidA, fidB]) sql(`delete from families where id=${f}`);
  sql("delete from users where email like 'essai-%@famille-z.test'");
  await b.close(); console.log(ok, 'ok,', ko, 'échec(s)'); process.exit(ko ? 1 : 0);
})();

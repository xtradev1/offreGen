// Recette par l'interface du lot 13 (compte gratuit), sur le serveur local : le commercial prépare, le client crée son
// compte, le ruban compte, le plafond mène aux formules. Les dictées sont posées dans la base locale, sans IA.
// Usage : node lot13-parcours.js <dossier des captures>   (MK_PLAYWRIGHT et MK_CHROMIUM posés, serveur sur 8012)
const fs = require('fs');
const { execFileSync } = require('child_process');
const pw = require(process.env.MK_PLAYWRIGHT);
const BASE = 'http://localhost:8012';
const dir = process.argv[2];
const DICTEES = '/home/xavie/offreGen-onboarding/docs/plans/2026-11-21_onboarding/_controle/lot13-dictees.php';
const compte = fs.readFileSync('//wsl.localhost/Ubuntu/home/xavie/.offregen-dev-lot12-admin-compte', 'utf8');
const motAdmin = (compte.match(/Mot de passe[^:]*:\s*(\S+)/) || [])[1];
const erreurs = [];
function ecoute(p, qui) {
  p.on('pageerror', e => erreurs.push(qui + ' pageerror ' + e));
  // Le 422 de l'écran de création est voulu : le parcours y tape un courriel déjà pris.
  p.on('console', m => { if (m.type() === 'error' && !m.text().includes('422')) { erreurs.push(qui + ' console ' + m.text().replace(/\/d\/\S+/, '/d/<jeton>')); } });
  p.on('response', r => { if (r.status() >= 400 && !(r.status() === 422 && r.url().includes('/d/'))) { erreurs.push(qui + ' HTTP ' + r.status() + ' ' + r.url().replace(/\/d\/.*/, '/d/<jeton>')); } });
}
const net = t => t.replace(/\s+/g, ' ').trim();
(async () => {
  fs.mkdirSync(dir, { recursive: true });
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const tel = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 };
  const prise = async (p, nom) => { await p.waitForTimeout(250); await p.screenshot({ path: `${dir}/${nom}.png` }); };

  // 1. Le commercial (ici l'administrateur local) prépare le compte.
  const p = await (await b.newContext(tel)).newPage(); ecoute(p, 'equipe');
  await p.goto(BASE + '/connexion');
  await p.fill('#courriel', 'lot12-admin@exemple.ch'); await p.fill('#mot_de_passe', motAdmin);
  await p.click('button[form="connexion"]');
  await p.waitForURL(u => !String(u).includes('/connexion'), { timeout: 15000 });
  await p.goto(BASE + '/admin/demos/nouvelle');
  console.log('1. préparer :', net(await p.locator('.admin-tete').innerText()), '| champ :', net(await p.locator('label[for="courriel"]').innerText()), '| bouton :', net(await p.locator('.actionbar button').innerText()));
  await p.check('input[name="metier"][value="peintre"]'); await p.fill('#entreprise', 'Peinture Morel');
  await p.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight)); await prise(p, '1-preparer');
  await p.click('.actionbar button[type="submit"]'); await p.waitForSelector('.qr');
  const id = (p.url().match(/artisans\/(\d+)/) || [])[1];
  console.log('2. code QR :', net(await p.locator('.admin-tete').innerText()), '| lien en clair sur la page :', await p.locator('a[href*="/d/"]').count());
  await prise(p, '2-code');
  await p.click('form[action$="/message"] button'); await p.waitForTimeout(600);
  const lien = ((await p.content()).match(/https?:\/\/[^"'<\s]+\/d\/[A-Za-z0-9_-]{20,}/) || [])[0];
  if (!lien) { throw new Error('lien du message introuvable sur ' + p.url()); }
  console.log('   message :', net(await p.locator('main').innerText()).replace(/https?:\/\/\S+/g, '<lien>').slice(0, 260));
  await prise(p, '2b-message');

  // 2. Le client crée son compte, sur son téléphone.
  const c = await (await b.newContext(tel)).newPage(); ecoute(c, 'client');
  await c.goto(lien.replace(/^https?:\/\/[^/]+/, BASE));
  console.log('3. écran du client :', net(await c.locator('main').innerText()), '| bouton :', net(await c.locator('.actionbar button').innerText()));
  await prise(c, '3-creer');
  // Un courriel déjà pris est refusé.
  await c.fill('#courriel', 'lot12-admin@exemple.ch'); await c.click('.actionbar button[type="submit"]'); await c.waitForTimeout(400);
  console.log('   courriel déjà pris :', net(await c.locator('[role="alert"]').innerText()));
  const courriel = 'luc.' + Date.now() + '@peinture-morel.example';
  await c.fill('#courriel', courriel); await c.click('.actionbar button[type="submit"]');
  await c.waitForURL(u => !String(u).includes('/d/'), { timeout: 15000 }); await c.waitForTimeout(500);
  console.log('4. après la création :', new URL(c.url()).pathname.replace(/[A-Za-z0-9_-]{20,}/, '<jeton>'), '|', net(await c.locator('main').innerText()).slice(0, 200));
  await prise(c, '4-apres-creation');
  await c.goto(BASE + '/'); await c.waitForTimeout(500);
  console.log('5. ruban :', net(await c.locator('.ruban-demo').first().innerText()));
  await prise(c, '5-offres');
  await c.click('.ruban-demo a.btn'); await c.waitForTimeout(400);
  console.log('6. formules, par le ruban :', new URL(c.url()).pathname, '|', net(await c.locator('main').innerText()));
  await prise(c, '6-formules');

  // 3. Les 5 offres sont utilisées (dictées posées dans la base locale).
  console.log('   ' + execFileSync('wsl', ['-d', 'Ubuntu', '-e', 'php', DICTEES, id, '5']).toString().trim());
  await c.goto(BASE + '/'); await c.waitForTimeout(500);
  console.log('7. ruban au plafond :', net(await c.locator('.ruban-demo').first().innerText()));
  await prise(c, '7-plafond');
  console.log('   micro :', await c.evaluate(() => Array.from(document.querySelectorAll('.micro-central')).map(m => m.tagName + (m.getAttribute('href') || '') + (m.offsetParent ? ' visible' : ' caché')).join(' ; ')),
    '| guide à l\'écran :', await c.evaluate(() => Array.from(document.querySelectorAll('[class*="guide"]')).filter(e => e.offsetParent).map(e => e.className).join(' ; ') || 'non'));
  await c.locator('.micro-central').first().click(); await c.waitForTimeout(800);
  if (new URL(c.url()).pathname !== '/formules') {
    console.log('   le premier toucher du micro reste sur', new URL(c.url()).pathname, ': second toucher');
    await c.locator('.micro-central').first().click(); await c.waitForTimeout(800);
  }
  console.log('8. le micro au plafond mène à :', new URL(c.url()).pathname, '|', net(await c.locator('main').innerText()).slice(0, 330));
  await prise(c, '8-formules-fin');

  // 4. Le commercial retrouve le compte dans son suivi et sur sa fiche.
  await p.goto(BASE + '/admin/suivi'); await p.waitForTimeout(300);
  console.log('9. suivi :', net(await p.locator('main').innerText()).replace(courriel, '<courriel>').slice(0, 420));
  await prise(p, '9-suivi');
  await p.goto(BASE + '/admin/artisans/' + id); await p.waitForTimeout(300);
  console.log('10. fiche :', net(await p.locator('main').innerText()).replace(courriel, '<courriel>').slice(0, 330));
  await prise(p, '10-fiche');

  console.log('erreurs relevées :', JSON.stringify(erreurs));
  await b.close();
})().catch(e => { console.error('ÉCHEC', String(e).slice(0, 600)); process.exit(1); });

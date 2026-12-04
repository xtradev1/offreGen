// Recette par l'interface du lot 13 b (retouches du 30.11), sur le serveur local : création sans offre d'exemple, mot de
// passe en un champ, courriel de bienvenue avec la première offre, fenêtre de la dernière offre, cartes des formules.
// Offres et dictées posées dans la base locale, sans IA ; courriels écrits dans var/courriels.
// Usage : node lot13b-parcours.js <dossier des captures>   (MK_PLAYWRIGHT et MK_CHROMIUM posés, serveur sur 8012)
const fs = require('fs');
const { execFileSync } = require('child_process');
const pw = require(process.env.MK_PLAYWRIGHT);
const BASE = 'http://localhost:8012';
const dir = process.argv[2];
const C = '/home/xavie/offreGen-onboarding/docs/plans/2026-11-21_onboarding/_controle/';
const COURRIELS = '//wsl.localhost/Ubuntu/home/xavie/offreGen-onboarding/var/courriels';
const php = (...a) => execFileSync('wsl', ['-d', 'Ubuntu', '-e', 'php', ...a]).toString().trim();
const compte = fs.readFileSync('//wsl.localhost/Ubuntu/home/xavie/.offregen-dev-lot12-admin-compte', 'utf8');
const motAdmin = (compte.match(/Mot de passe[^:]*:\s*(\S+)/) || [])[1];
const erreurs = [];
function ecoute(p, qui) {
  p.on('pageerror', e => erreurs.push(qui + ' pageerror ' + e));
  p.on('console', m => { if (m.type() === 'error') { erreurs.push(qui + ' console ' + m.text()); } });
  p.on('response', r => { if (r.status() >= 400) { erreurs.push(qui + ' HTTP ' + r.status() + ' ' + r.url().replace(/[A-Za-z0-9_-]{40,}/, '<jeton>')); } });
}
const net = t => t.replace(/\s+/g, ' ').trim();
const chemin = u => new URL(u).pathname.replace(/[A-Za-z0-9_-]{40,}/, '<jeton>');
(async () => {
  fs.mkdirSync(dir, { recursive: true });
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const tel = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 };
  const prise = async (p, nom, plein = false) => { await p.waitForTimeout(250); await p.screenshot({ path: `${dir}/${nom}.png`, fullPage: plein }); };
  const deborde = p => p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);

  // 1. Le commercial (ici l'administrateur local) prépare le compte.
  const p = await (await b.newContext(tel)).newPage(); ecoute(p, 'equipe');
  await p.goto(BASE + '/connexion');
  await p.fill('#courriel', 'lot12-admin@exemple.ch'); await p.fill('#mot_de_passe', motAdmin);
  await p.click('button[form="connexion"]');
  await p.waitForURL(u => !String(u).includes('/connexion'), { timeout: 15000 });
  await p.goto(BASE + '/admin/demos/nouvelle');
  await p.check('input[name="metier"][value="peintre"]'); await p.fill('#entreprise', 'Peinture Morel');
  await p.click('.actionbar button[type="submit"]'); await p.waitForSelector('.qr');
  const id = (p.url().match(/artisans\/(\d+)/) || [])[1];
  await p.click('form[action$="/message"] button'); await p.waitForTimeout(600);
  const lien = ((await p.content()).match(/https?:\/\/[^"'<\s]+\/d\/[A-Za-z0-9_-]{20,}/) || [])[0];
  if (!lien) { throw new Error('lien du message introuvable'); }

  // 2. Le client crée son compte : l'écran, puis le mot de passe en un champ, sans offre.
  const c = await (await b.newContext(tel)).newPage(); ecoute(c, 'client');
  await c.goto(lien.replace(/^https?:\/\/[^/]+/, BASE));
  console.log('1. écran de création :', net(await c.locator('main').innerText()).slice(0, 330));
  await prise(c, '1-creer');
  await c.fill('#courriel', 'luc.' + Date.now() + '@peinture-morel.example'); await c.click('.actionbar button[type="submit"]');
  await c.waitForURL(u => !String(u).includes('/d/'), { timeout: 15000 }); await c.waitForTimeout(400);
  const mdp = c.url();
  console.log('2. après la création :', chemin(mdp), '| titre :', net(await c.locator('h1').innerText()), '| champs mot de passe :', await c.locator('input[type="password"]').count(),
    '| étiquette :', net(await c.locator('label[for="mot_de_passe"]').innerText()), '| bouton :', net(await c.locator('.actionbar button').innerText()), '| débordement :', await deborde(c));
  await prise(c, '2-mot-de-passe-sans-offre');
  await c.goto(BASE + '/'); await c.waitForTimeout(400);
  console.log('3. ses offres :', net(await c.locator('main').innerText()).slice(0, 200));
  await prise(c, '3-liste');

  // 3. Sa première offre est prête : la passe de chaque minute envoie le courriel qui la nomme.
  console.log('   ' + php(C + 'lot13b-offre.php', id));
  const avant = new Set(fs.readdirSync(COURRIELS));
  console.log('   ' + php(C + 'lot13b-courriels.php', 'passe'));
  const nouveaux = fs.readdirSync(COURRIELS).filter(f => !avant.has(f));
  console.log('4. courriels écrits :', nouveaux.length);
  const ecrit = fs.readFileSync(COURRIELS + '/' + nouveaux[0], 'utf8');
  const objet = Buffer.from((ecrit.match(/^Subject: =\?UTF-8\?B\?([A-Za-z0-9+/=]+)\?=/m) || [])[1] || '', 'base64').toString('utf8');
  const texte = ecrit.split('Content-Transfer-Encoding: 8bit\r\n\r\n')[1].split('\r\n--')[0];
  console.log('   objet :', objet.replace(/ /g, ' '));
  console.log('   texte :\n' + texte.replace(/ /g, ' ').replace(/\/mot-de-passe\/\S+/, '/mot-de-passe/<jeton>'));
  const html = ecrit.slice(ecrit.indexOf('<!doctype'), ecrit.lastIndexOf('</html>') + 7);
  const m = await (await b.newContext(tel)).newPage();
  await m.setContent(html); await prise(m, '4-courriel-offre', true);
  await m.setContent(php(C + 'lot13b-courriels.php', 'vide')); await prise(m, '4b-courriel-sans-offre', true);

  // 4. Le soir : le lien ouvre l'écran du mot de passe, qui mène à l'offre.
  await c.goto(mdp); await c.waitForTimeout(300);
  console.log('5. mot de passe, offre prête : bouton', net(await c.locator('.actionbar button').innerText()));
  await prise(c, '5-mot-de-passe-avec-offre');
  await c.fill('#mot_de_passe', 'une phrase facile à retenir'); await c.click('.actionbar button[type="submit"]');
  await c.waitForURL(u => String(u).includes('/offres/'), { timeout: 15000 }); await c.waitForTimeout(400);
  const offre = c.url();
  console.log('6. après le mot de passe :', chemin(offre), '| fenêtre :', await c.locator('[data-fin-gratuite]').count());
  await prise(c, '6-offre');

  // 5. Les 5 offres sont utilisées : la fenêtre s'ouvre une fois.
  console.log('   ' + php(C + 'lot13-dictees.php', id, '5'));
  await c.goto(offre); await c.waitForTimeout(500);
  console.log('7. fenêtre :', net(await c.locator('[data-fin-gratuite]').innerText()), '| débordement :', await deborde(c));
  await prise(c, '7-fenetre-tel');
  await c.click('[data-fin-gratuite] a:has-text("Plus tard")'); await c.waitForTimeout(500);
  console.log('   « Plus tard » :', chemin(c.url()), '| fenêtre encore là :', await c.locator('[data-fin-gratuite]').count());
  await c.goto(offre); await c.waitForTimeout(300);
  console.log('   rouverte :', await c.locator('[data-fin-gratuite]').count());
  console.log('   ' + php(C + 'lot13b-offre.php', id, 'revoir'));
  await c.setViewportSize({ width: 1280, height: 900 });
  await c.goto(offre); await c.waitForTimeout(500);
  await prise(c, '7b-fenetre-pc');
  await c.click('[data-fin-gratuite] a:has-text("Voir les formules")'); await c.waitForTimeout(500);
  console.log('8. « Voir les formules » :', chemin(c.url()), '| débordement 1280 :', await deborde(c));
  await prise(c, '8-formules-pc', true);
  await c.setViewportSize({ width: 390, height: 844 }); await c.goto(BASE + '/formules'); await c.waitForTimeout(400);
  console.log('   formules, 390 :', net(await c.locator('main').innerText()), '| débordement :', await deborde(c));
  await prise(c, '8b-formules-tel', true);

  console.log('erreurs relevées :', JSON.stringify(erreurs));
  await b.close();
})().catch(e => { console.error('ÉCHEC', String(e).slice(0, 600)); process.exit(1); });

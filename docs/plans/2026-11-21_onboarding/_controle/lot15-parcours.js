// Parcours du lot 15 (la mise en route par le registre) au navigateur, sur le serveur local, comme un artisan : compte
// gratuit neuf et sa première offre, la carte, « + TVA », l'envoi refusé, les cinq étapes avec le vrai registre du
// commerce (REGISTRE_COMMERCE=lindas : quelques recherches, à la main), la saisie hors registre, l'envoi permis.
// Usage : node lot15-parcours.js <dossier des images>   (MK_PLAYWRIGHT et MK_CHROMIUM posés, serveur local sur 8012)
const fs = require('fs');
const { execFileSync } = require('child_process');
const pw = require(process.env.MK_PLAYWRIGHT);
const BASE = 'http://localhost:8012';
const dir = process.argv[2];
const C = '/home/xavie/offreGen-onboarding/docs/plans/2026-11-21_onboarding/_controle/';
const php = (...a) => execFileSync('wsl', ['-d', 'Ubuntu', '-e', 'php', ...a]).toString().trim();
const compte = fs.readFileSync('//wsl.localhost/Ubuntu/home/xavie/.offregen-dev-lot12-admin-compte', 'utf8');
const motAdmin = (compte.match(/Mot de passe[^:]*:\s*(\S+)/) || [])[1];
const erreurs = [];
const constats = [];
function ecoute(p, qui) {
  p.on('pageerror', e => erreurs.push(qui + ' pageerror ' + e));
  p.on('console', m => { if (m.type() === 'error') { erreurs.push(qui + ' console ' + m.text()); } });
  p.on('response', r => { if (r.status() >= 400) { erreurs.push(qui + ' HTTP ' + r.status() + ' ' + r.url().replace(/[A-Za-z0-9_-]{40,}/, '<jeton>')); } });
}
function constat(ok, texte) { constats.push((ok ? 'OK    ' : 'ÉCHEC ') + texte); }
async function prise(p, nom, largeur = 390) {
  await p.setViewportSize({ width: largeur, height: largeur > 600 ? 900 : 844 });
  await p.waitForTimeout(300);
  const d = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  if (d > 0) { erreurs.push(nom + ' : débordement de ' + d + ' px'); }
  await p.screenshot({ path: `${dir}/${nom}.jpg`, type: 'jpeg', quality: 80 });
}
const texte = p => p.locator('body').innerText();

(async () => {
  fs.mkdirSync(dir, { recursive: true });
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const tel = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 };

  // 1. Le compte gratuit, préparé au rendez-vous (« Peinture Morel »), créé par le client, avec sa première offre.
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
  const ctx = await b.newContext({ ...tel, acceptDownloads: true });
  const c = await ctx.newPage(); ecoute(c, 'client');
  await c.goto(lien.replace(/^https?:\/\/[^/]+/, BASE));
  await c.fill('#courriel', 'luc.' + Date.now() + '@peinture-morel.example'); await c.click('.actionbar button[type="submit"]');
  await c.waitForURL(u => !String(u).includes('/d/'), { timeout: 15000 });
  console.log('   ' + php(C + 'lot13b-offre.php', id));
  await c.fill('#mot_de_passe', 'une phrase facile à retenir'); await c.click('.actionbar button[type="submit"]');
  await c.waitForURL(u => String(u).includes('/offres/'), { timeout: 15000 });
  const offre = new URL(c.url()).pathname;
  console.log('offre :', offre);

  // 2. L'offre : la carte et la TVA non définie.
  await c.goto(BASE + offre); await c.waitForTimeout(400);
  let t = await texte(c);
  constat(t.includes("Votre entreprise n'est pas sur vos offres."), 'carte en tête de l\'offre');
  constat(t.includes('Entreprise non définie, pas de TVA'), 'ligne « Entreprise non définie, pas de TVA »');
  await prise(c, '01-offre-carte');
  await prise(c, '01-offre-carte-pc', 1280);
  await c.setViewportSize({ width: 390, height: 844 });

  // 3. « + TVA » : la feuille, puis 8,1 %.
  await c.click('a.lien.plus[href$="/tva"]'); await c.waitForSelector('[data-feuille-page]:not([hidden]) input[name="tva"]');
  await prise(c, '02-feuille-tva');
  await c.click('[data-feuille-page] label.puce:has(input[value="810"])');
  await c.click('[data-feuille-page] button[type="submit"]'); await c.waitForTimeout(800);
  await c.goto(BASE + offre); await c.waitForTimeout(300);
  t = await texte(c);
  constat(!t.includes('Entreprise non définie') && /TVA 8,1\s%/.test(t), '« + TVA » : la ligne devient TVA 8,1 %');
  constat(t.includes("Votre entreprise n'est pas sur vos offres."), 'la carte reste (adresse manquante)');

  // 4. L'aperçu : « Envoyer » ouvre « Votre entreprise d'abord ».
  await c.goto(BASE + offre + '/apercu'); await c.waitForTimeout(2500);
  await c.click('.actionbar [data-partager]'); await c.waitForTimeout(300);
  constat(await c.locator('[data-envoi-bloque]').isVisible(), 'envoi refusé : la feuille s\'ouvre');
  await prise(c, '03-envoi-refuse');
  await c.click('[data-envoi-bloque] [data-revenir]');
  constat(!(await c.locator('[data-envoi-bloque]').isVisible()), '« Revenir à l\'aperçu » ferme la feuille');
  await c.click('.actionbar [data-partager]'); await c.waitForTimeout(200);
  await c.click('[data-envoi-bloque] a.btn.primary');

  // 5. Étape 1 : la recherche part à l'ouverture, avec le nom du rendez-vous, au vrai registre.
  await c.waitForURL(u => String(u).includes('/bienvenue/entreprise'), { timeout: 10000 });
  await c.waitForSelector('[data-registre-resultats]:not([hidden]) li, [data-registre-aucune]:not([hidden])', { timeout: 8000 });
  await prise(c, '04-etape1-recherche');
  await prise(c, '04-etape1-recherche-pc', 1280);
  await c.setViewportSize({ width: 390, height: 844 });
  const premiers = await c.locator('[data-registre-resultats] li b').allInnerTexts();
  console.log('registre, « Peinture Morel » :', premiers.join(' | '));
  // Une recherche tapée : trois lettres, puis la pause.
  await c.fill('#q', 'mor'); await c.waitForTimeout(1500);
  const morel = await c.locator('[data-registre-resultats] li b').allInnerTexts();
  console.log('registre, « mor » :', morel.slice(0, 4).join(' | '));
  await c.fill('#q', 'Peinture Morel'); await c.waitForTimeout(1500);
  await c.locator('[data-registre-resultats] li button').first().click();
  await c.waitForURL(u => String(u).endsWith('/bienvenue/entreprise'), { timeout: 10000 }); await c.waitForTimeout(300);
  constat(await c.locator('#entreprise[readonly]').count() === 1 && await c.locator('#ide[readonly]').count() === 1, 'repris : nom et IDE en lecture seule');
  await prise(c, '05-etape1-reprise');
  await c.click('.actionbar button.primary');
  await c.waitForURL(u => String(u).includes('/bienvenue/joindre'), { timeout: 10000 });
  if (await c.locator('.alerte.bad').count()) { constat(false, 'étape 1 refusée : ' + (await c.locator('.err').allInnerTexts()).join(' ; ')); }

  // 6. Étape 2 : coordonnées, TVA (8,1 % déjà choisie), numéro de TVA repris.
  await c.fill('#telephone', '079 123 45 67'); await c.fill('#courriel_contact', 'luc@peinture-morel.example'); await c.fill('#contact_nom', 'Luc Morel');
  constat(await c.locator('.si-taux').isVisible(), 'numéro de TVA visible avec un taux');
  await prise(c, '06-etape2');
  await c.click('label.puce:has(input[value="0"])');
  constat(!(await c.locator('.si-taux').isVisible()), 'numéro de TVA caché pour « Non assujetti »');
  await prise(c, '06-etape2-non-assujetti');
  await c.click('label.puce:has(input[value="810"])');
  await c.click('.actionbar button.primary');
  await c.waitForURL(u => String(u).includes('/bienvenue/logo'), { timeout: 10000 });
  await prise(c, '07-etape3-logo');
  await c.click('.actionbar button.primary');
  await c.waitForURL(u => String(u).includes('/bienvenue/marque'), { timeout: 10000 }); await c.waitForTimeout(600);
  await prise(c, '08-etape4-marque');
  await c.click('.actionbar button.primary');
  await c.waitForURL(u => String(u).includes('/bienvenue/catalogue'), { timeout: 10000 });
  await prise(c, '09-etape5-catalogue');
  await c.click('.actionbar button.primary');
  await c.waitForURL(u => String(u).endsWith(offre + '/apercu'), { timeout: 10000 });
  constat(true, '« Terminer » ramène à l\'aperçu d\'où l\'artisan venait');

  // 7. L'envoi est permis : pas de feuille, le PDF part (téléchargé : pas de partage dans Chromium sans écran).
  await c.waitForTimeout(2000);
  constat(await c.locator('[data-envoi-bloque]').count() === 0, 'envoi permis : plus de feuille');
  await c.goto(BASE + offre); await c.waitForTimeout(300);
  constat(!(await texte(c)).includes("Votre entreprise n'est pas sur vos offres."), 'la carte a disparu');
  await prise(c, '10-offre-complete');

  // 8. Hors registre : depuis les réglages, chercher à nouveau, « Elle n'est pas au registre », puis « Plus tard ».
  await c.goto(BASE + '/reglages/entreprise'); await c.waitForTimeout(300);
  await prise(c, '11-reglages-repris');
  await c.click('a[href*="chercher=1"]');
  await c.waitForURL(u => String(u).includes('chercher=1'), { timeout: 10000 }); await c.waitForTimeout(1500);
  await c.click('a[href="/bienvenue/entreprise?saisie=main"]');
  await c.waitForURL(u => String(u).includes('saisie=main'), { timeout: 10000 });
  constat(await c.locator('#entreprise[readonly]').count() === 0, 'à la main : le nom se modifie');
  await prise(c, '12-etape1-main');
  await c.click('.actionbar button:not(.primary)');
  await c.waitForURL(u => String(u).endsWith('/reglages/entreprise'), { timeout: 10000 });
  constat(true, '« Plus tard » ramène aux réglages');

  await b.close();
  console.log(constats.join('\n'));
  console.log(erreurs.length ? 'ERREURS :\n' + erreurs.join('\n') : '0 erreur, 0 débordement');
})().catch(e => { console.error(e); console.log(constats.join('\n')); console.log(erreurs.join('\n')); process.exit(1); });

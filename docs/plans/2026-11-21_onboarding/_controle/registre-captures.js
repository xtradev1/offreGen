// Captures avant / après de MAQUETTE-mise-en-route-registre.html (chantier onboarding, 2026-11-30), sur le serveur local.
// Avant : les vrais écrans d'un compte gratuit neuf qui a sa première offre (l'offre, « Votre entreprise », « La TVA »).
// Après : les mêmes pages, leur contenu remplacé par le HTML proposé (registre-retouches.json, écrit par
// registre-assembler.py), avec la feuille de style de l'application. Rien n'est codé : c'est une proposition.
// Aucun formulaire n'est envoyé, aucun champ de l'offre n'est touché (app.js enregistre au change).
// Usage : node registre-captures.js <dossier des images> [<fichier où écrire le HTML de main>]
//         (MK_PLAYWRIGHT et MK_CHROMIUM posés, serveur local sur 8012)
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const pw = require(process.env.MK_PLAYWRIGHT);
const BASE = 'http://localhost:8012';
const dir = process.argv[2];
const dump = process.argv[3];
const C = '/home/xavie/offreGen-onboarding/docs/plans/2026-11-21_onboarding/_controle/';
const RET = path.join(__dirname, 'registre-retouches.json');
const T = fs.existsSync(RET) ? JSON.parse(fs.readFileSync(RET, 'utf8')) : {};
const php = (...a) => execFileSync('wsl', ['-d', 'Ubuntu', '-e', 'php', ...a]).toString().trim();
const compte = fs.readFileSync('//wsl.localhost/Ubuntu/home/xavie/.offregen-dev-lot12-admin-compte', 'utf8');
const motAdmin = (compte.match(/Mot de passe[^:]*:\s*(\S+)/) || [])[1];
const erreurs = [];
function ecoute(p, qui) {
  p.on('pageerror', e => erreurs.push(qui + ' pageerror ' + e));
  p.on('console', m => { if (m.type() === 'error') { erreurs.push(qui + ' console ' + m.text()); } });
  p.on('response', r => { if (r.status() >= 400) { erreurs.push(qui + ' HTTP ' + r.status() + ' ' + r.url().replace(/[A-Za-z0-9_-]{40,}/, '<jeton>')); } });
}
const deborde = p => p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
// Page entière : la fenêtre prend la hauteur de la page, pour que la barre d'actions fixe reste en bas de l'image.
// Écran seul (plein = false) : une feuille posée sur la page, telle que le téléphone la montre.
async function prise(p, nom, plein = true) {
  await p.waitForTimeout(250);
  const d = await deborde(p);
  if (d > 0) { erreurs.push(nom + ' : débordement de ' + d + ' px'); }
  if (plein) {
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, document.body.scrollHeight));
    await p.setViewportSize({ width: 390, height: Math.max(844, h) }); await p.waitForTimeout(200);
  }
  await p.screenshot({ path: `${dir}/${nom}.jpg`, type: 'jpeg', quality: 82 });
  await p.setViewportSize({ width: 390, height: 844 });
}
// Une retouche : { main: html } remplace le contenu de <main> ; { haut: html } le pose en tête de <main> ;
// { titre: texte } remplace le h1 ; { barre: html } remplace la barre d'actions ; { sheet: html } ouvre une feuille.
async function retoucher(p, cle) {
  const r = T[cle];
  if (!r) { erreurs.push('retouche absente : ' + cle); return; }
  await p.evaluate(r => {
    // Les champs et les formulaires retouchés ne partent nulle part.
    document.querySelectorAll('[data-envoi-change]').forEach(e => e.removeAttribute('data-envoi-change'));
    const main = document.querySelector('main');
    if (r.titre !== undefined) { const h = document.querySelector('h1'); if (h) { h.innerHTML = r.titre; } }
    if (r.main !== undefined) { main.innerHTML = r.main; }
    if (r.haut !== undefined) { main.insertAdjacentHTML('afterbegin', r.haut); }
    if (r.barre !== undefined) { const b = document.querySelector('.actionbar'); if (b) { b.innerHTML = r.barre; } }
    if (r.retirer) { r.retirer.forEach(s => document.querySelectorAll(s).forEach(e => e.remove())); }
    if (r.remplacer) { r.remplacer.forEach(([s, html]) => { const e = document.querySelector(s); if (e) { e.outerHTML = html; } }); }
    if (r.avant) { r.avant.forEach(([s, html]) => { const e = document.querySelector(s); if (e) { e.insertAdjacentHTML('beforebegin', html); } }); }
    if (r.fin !== undefined) { document.body.insertAdjacentHTML('beforeend', r.fin); }
    document.querySelectorAll('form').forEach(f => f.addEventListener('submit', e => e.preventDefault()));
  }, r);
}
(async () => {
  fs.mkdirSync(dir, { recursive: true });
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const tel = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 };

  // 1. Un compte gratuit neuf, préparé par l'administrateur local, créé par le client, avec sa première offre.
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
  // bypassCSP : les retouches portent des styles en ligne, que la CSP de l'application refuse (le lot utilisera des classes).
  const c = await (await b.newContext({ ...tel, bypassCSP: true })).newPage(); ecoute(c, 'client');
  await c.goto(lien.replace(/^https?:\/\/[^/]+/, BASE));
  await c.fill('#courriel', 'luc.' + Date.now() + '@peinture-morel.example'); await c.click('.actionbar button[type="submit"]');
  await c.waitForURL(u => !String(u).includes('/d/'), { timeout: 15000 });
  console.log('   ' + php(C + 'lot13b-offre.php', id));
  await c.fill('#mot_de_passe', 'une phrase facile à retenir'); await c.click('.actionbar button[type="submit"]');
  await c.waitForURL(u => String(u).includes('/offres/'), { timeout: 15000 }); await c.waitForTimeout(400);
  const offre = c.url();
  console.log('offre :', new URL(offre).pathname);

  // 2. Avant : l'offre, puis les deux premières étapes de la mise en route d'aujourd'hui.
  await c.goto(offre); await c.waitForTimeout(400); // sans le message « Mot de passe enregistré »
  await prise(c, 'o-avant');
  await c.goto(BASE + '/bienvenue/entreprise'); await c.waitForTimeout(300);
  await prise(c, 'e-avant');
  const html = {};
  html.entreprise = await c.locator('body').innerHTML();
  await c.goto(BASE + '/bienvenue/tva'); await c.waitForTimeout(300);
  await prise(c, 't-avant');
  await c.goto(BASE + '/bienvenue/logo'); await c.waitForTimeout(300);
  await prise(c, 'l-avant');
  html.logo = await c.locator('main').innerHTML();
  await c.goto(BASE + '/bienvenue/marque'); await c.waitForTimeout(600);
  await prise(c, 'm-avant');
  html.marque = await c.locator('main').innerHTML();
  // L'aperçu de l'offre : l'en-tête que son client recevra aujourd'hui.
  await c.goto(offre + '/apercu'); await c.waitForTimeout(2500);
  await prise(c, 'a-avant', false);
  html.apercu = await c.locator('body').innerHTML();
  await c.goto(offre); await c.waitForTimeout(300);
  html.offre = await c.locator('body').innerHTML();
  if (dump) { fs.writeFileSync(dump, JSON.stringify(html, null, 1)); }

  // 3. Après : chaque écran proposé, posé sur la vraie page qui le portera ({offre} : l'adresse de l'offre).
  for (const cle of Object.keys(T)) {
    const page = (T[cle].page || '/bienvenue/entreprise').replace('{offre}', new URL(offre).pathname);
    await c.goto(BASE + page); await c.waitForTimeout(T[cle].attente || 300);
    await retoucher(c, cle);
    if (T[cle].focus) { await c.focus(T[cle].focus); }
    await prise(c, cle, T[cle].plein !== false);
  }
  await b.close();
  console.log(erreurs.length ? 'ERREURS :\n' + erreurs.join('\n') : '0 erreur, 0 débordement');
})().catch(e => { console.error(e); process.exit(1); });

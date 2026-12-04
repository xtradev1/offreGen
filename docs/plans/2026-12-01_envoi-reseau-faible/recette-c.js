// Recette de la partie C (envoi pendant la dictée) sur le site de test, par l'interface.
// Usage : WAV=<fichier .wav> node recette-c.js
// L'artisan (démo chrono-claude) dicte au micro trois fois :
//   1. 60 s bridées à 10 Ko/s en montée dès le début : des paquets partent pendant la dictée, l'attente après
//      « Terminer » reste courte, /import part sans fichier (progressif) ;
//   2. 20 s, route des tranches refusée (500) : « Terminer » envoie le fichier entier ;
//   3. 40 s, réseau coupé 15 s au milieu : les paquets reprennent, l'offre arrive une seule fois.
// Les octets et le débit gardés se lisent ensuite en base (script SSH à part).
'use strict';
const fs = require('fs');
const path = require('path');
const pw = require('C:/Users/xavie/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright');

const CHROMIUM = 'C:/Users/xavie/AppData/Local/ms-playwright/chromium-1243/chrome-win64/chrome.exe';
const BASE = 'https://easy-offres.xtradev.ch';
const CAP = path.join(__dirname, 'captures');
fs.mkdirSync(CAP, { recursive: true });
const WAV = (process.env.WAV || '').replace(/\\/g, '/');
if (!fs.existsSync(WAV)) throw new Error('WAV introuvable : ' + WAV);
const note = (...a) => console.log(a.join(' '));
const cap = (page, nom) => page.screenshot({ path: path.join(CAP, nom + '.png') });
const TEL = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-CH' };
const KO = 1024;
// Variante (MONTEE_KO=2 DUREE_S=40 SEUL=1) : le message « Réseau lent » pendant la dictée, quand l'envoi ne suit plus.
const MONTEE = Number(process.env.MONTEE_KO || 10);
const DUREE = Number(process.env.DUREE_S || 60);

function lireCompte(nom) {
  const t = fs.readFileSync('\\\\wsl.localhost\\Ubuntu\\home\\xavie\\.offregen-test-' + nom + '-compte', 'utf8').split(/\r?\n/);
  const courriel = t.find((l) => /@/.test(l)).match(/[\w.+-]+@[\w.-]+\.[a-z]{2,}/)[0];
  const mdp = t.find((l) => l.startsWith('Mot de passe')).split(' : ').pop().trim();
  return { courriel, mdp };
}
async function connecter(page, nom) {
  const c = lireCompte(nom);
  await page.goto(BASE + '/connexion');
  await page.fill('#courriel', c.courriel);
  await page.fill('#mot_de_passe', c.mdp);
  await page.click('button[form="connexion"]');
  await page.waitForURL((u) => !u.pathname.startsWith('/connexion'), { timeout: 20000 });
  note('connecté', nom);
}

// Bride la page (montée en octets par seconde, -1 : sans limite ; hors ligne si demandé).
async function reseau(cdp, montee, horsLigne = false) {
  await cdp.send('Network.emulateNetworkConditions', { offline: horsLigne, latency: montee > 0 ? 150 : 0, downloadThroughput: montee > 0 ? 200 * KO : -1, uploadThroughput: montee });
}

// Journal des requêtes d'une dictée : paquets (heure, statut, tranches) et /import (heure, statut, progressif ou fichier).
function journal(page, t0) {
  const j = { paquets: [], imports: [], echecs: [] };
  page.on('request', (r) => {
    if (/\/import$/.test(r.url()) && r.method() === 'POST') {
      const corps = r.postData() || '';
      j.imports.push({ t: Date.now() - t0(), progressif: /name="progressif"\r\n\r\n1/.test(corps), fichier: /name="audio"; filename=/.test(corps) });
    }
  });
  page.on('response', (r) => {
    if (/\/tranches$/.test(r.url())) {
      const corps = r.request().postData() || '';
      const m = corps.match(/name="tailles"\r\n\r\n([\d,]+)/);
      j.paquets.push({ t: Date.now() - t0(), statut: r.status(), tranches: m ? m[1].split(',').length : null, octets: m ? m[1].split(',').reduce((s, x) => s + Number(x), 0) : null });
    }
    if (/\/import$/.test(r.url())) j.imports.push({ t: Date.now() - t0(), reponse: r.status() });
  });
  page.on('requestfailed', (r) => { if (/\/tranches$/.test(r.url())) j.echecs.push(Date.now() - t0()); });
  return j;
}

async function commencer(page) {
  await page.goto(BASE + '/clients', { waitUntil: 'load' });
  await page.waitForTimeout(800);
  await page.locator('[data-enregistrer]:visible').first().click();
  await page.waitForSelector('[data-terminer]:visible', { timeout: 15000 });
}

// « Terminer », puis l'attente jusqu'au bouton « Mettre en arrière-plan » (l'audio est au serveur).
async function terminer(page, nom) {
  const t = Date.now();
  await page.locator('[data-terminer]:visible').first().click();
  await page.locator('[data-arriere-plan]').waitFor({ state: 'visible', timeout: 120000 }).catch(() => {});
  const attente = Date.now() - t;
  await cap(page, nom + '-apres');
  return attente;
}

(async () => {
  const browser = await pw.chromium.launch({ executablePath: CHROMIUM, headless: true,
    args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', `--use-file-for-fake-audio-capture=${WAV}%noloop`] });
  const erreurs = [];
  const tel = await browser.newContext(TEL);
  await tel.grantPermissions(['microphone'], { origin: BASE });
  const page = await tel.newPage();
  page.on('pageerror', (e) => erreurs.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') erreurs.push(m.text()); });
  page.on('dialog', (d) => { note('dialogue :', d.message()); d.accept(); });
  await connecter(page, 'chrono-claude');
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Network.enable');
  const resultats = {};

  // 1. 60 s bridées à 10 Ko/s.
  {
    let t0 = Date.now();
    const j = journal(page, () => t0);
    await commencer(page);
    t0 = Date.now();
    await reseau(cdp, MONTEE * KO);
    let lentVu = false;
    for (let s = 0; s < DUREE; s++) {
      await page.waitForTimeout(1000);
      if (!lentVu && await page.locator('[data-reseau-lent-dictee]').isVisible().catch(() => false)) { lentVu = s; await cap(page, '13-lent-pendant-dictee'); }
      if (s === 30) await cap(page, '11-pendant-dictee');
    }
    const pendant = j.paquets.length;
    const attente = await terminer(page, '12-bride');
    await reseau(cdp, -1);
    resultats.bride = { pendant, paquets: j.paquets, imports: j.imports, attente, lentVu };
    note('1. bridée : paquets pendant la dictée', pendant, ', attente après Terminer', attente, 'ms, imports', JSON.stringify(j.imports), ', réseau lent pendant la dictée :', lentVu);
    note('   paquets :', JSON.stringify(j.paquets));
    page.removeAllListeners('request'); page.removeAllListeners('response'); page.removeAllListeners('requestfailed');
    await page.waitForTimeout(15000);
  }
  if (process.env.SEUL) {
    note('erreurs de la page :', erreurs.length ? erreurs.join(' | ') : 'aucune');
    note(resultats.bride.lentVu !== false ? 'RÉSEAU LENT VU à ' + resultats.bride.lentVu + ' s' : 'RÉSEAU LENT JAMAIS VU');
    await browser.close();
    return;
  }

  // 2. Route des tranches refusée : le fichier entier prend le relais.
  {
    let t0 = Date.now();
    const j = journal(page, () => t0);
    await page.route('**/tranches', (r) => r.fulfill({ status: 500, contentType: 'application/json', body: '{"erreur":"refus de la recette"}' }));
    await commencer(page);
    t0 = Date.now();
    await page.waitForTimeout(20000);
    const attente = await terminer(page, '21-refus');
    await page.unroute('**/tranches');
    resultats.refus = { paquets: j.paquets, imports: j.imports, attente };
    note('2. route refusée : paquets', JSON.stringify(j.paquets), ', imports', JSON.stringify(j.imports), ', attente', attente, 'ms');
    page.removeAllListeners('request'); page.removeAllListeners('response'); page.removeAllListeners('requestfailed');
    await page.waitForTimeout(15000);
  }

  // 3. Réseau coupé 15 s au milieu d'une dictée de 40 s.
  {
    let t0 = Date.now();
    const j = journal(page, () => t0);
    await commencer(page);
    t0 = Date.now();
    await page.waitForTimeout(12000);
    await reseau(cdp, -1, true);
    await page.waitForTimeout(15000);
    await reseau(cdp, -1, false);
    await page.waitForTimeout(13000);
    const attente = await terminer(page, '31-coupure');
    resultats.coupure = { paquets: j.paquets, echecs: j.echecs, imports: j.imports, attente };
    note('3. coupure : paquets', JSON.stringify(j.paquets), ', échecs', JSON.stringify(j.echecs), ', imports', JSON.stringify(j.imports), ', attente', attente, 'ms');
    await page.waitForTimeout(15000);
  }

  note('erreurs de la page :', erreurs.length ? erreurs.join(' | ') : 'aucune');
  const b = resultats.bride;
  const r = resultats.refus;
  const c = resultats.coupure;
  const verdicts = {
    'paquets pendant la dictée bridée': b.pendant >= 5 && b.paquets.every((p) => p.statut === 200),
    '/import bridé sans fichier': b.imports.some((i) => i.progressif && !i.fichier) && b.imports.some((i) => [200, 303].includes(i.reponse)),
    'attente bridée sous 5 s': b.attente < 5000,
    'refus : fichier entier': r.imports.some((i) => i.fichier && !i.progressif) && r.imports.some((i) => [200, 303].includes(i.reponse)),
    'coupure : paquets repris et un seul import': c.paquets.some((p) => p.statut === 200 && p.t > 27000) && c.imports.filter((i) => 'progressif' in i).length === 1,
  };
  for (const [k, v] of Object.entries(verdicts)) note(v ? 'OK  ' : 'ÉCHEC', k);
  note(Object.values(verdicts).every(Boolean) ? 'RECETTE VERTE' : 'RECETTE ROUGE');
  fs.writeFileSync(path.join(__dirname, 'captures', 'recette-c.json'), JSON.stringify(resultats, null, 2));
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });

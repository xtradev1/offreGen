// Recette de la partie A et B sur le site de test, par l'interface. Usage : WAV=<fichier .wav> node recette.js
// L'artisan (démo chrono-claude) dicte au micro deux fois : envoi bridé à 10 Ko/s (« Réseau lent » attendu), puis sans
// bridage (aucun message). L'administrateur (recette-e1) lit ensuite la page des dictées.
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
const cap = (page, nom, plein = false) => page.screenshot({ path: path.join(CAP, nom + '.png'), fullPage: plein });
const TEL = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-CH' };
const KO = 1024;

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

// Bride la page et le service worker (piège du 2026-11-23 : le service worker n'est pas bridé avec la page).
async function brider(page, montee) {
  const cond = { offline: false, latency: 150, downloadThroughput: 200 * KO, uploadThroughput: montee };
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Network.enable');
  await cdp.send('Network.emulateNetworkConditions', cond);
  const b = await page.context().browser().newBrowserCDPSession();
  const { targetInfos } = await b.send('Target.getTargets');
  let n = 0;
  for (const t of targetInfos.filter((x) => x.type === 'service_worker')) {
    const { sessionId } = await b.send('Target.attachToTarget', { targetId: t.targetId, flatten: false });
    const msg = (id, method, params) => b.send('Target.sendMessageToTarget', { sessionId, message: JSON.stringify({ id, method, params }) });
    await msg(1, 'Network.enable', {});
    await msg(2, 'Network.emulateNetworkConditions', cond);
    n++;
  }
  note('bridé à', montee / KO, 'Ko/s en montée, service workers bridés :', n);
  return cdp;
}

// Une dictée de 25 s au micro ; renvoie le moment où « Terminer » est touché.
async function dicter(page) {
  await page.goto(BASE + '/clients', { waitUntil: 'load' });
  await page.waitForTimeout(800);
  await page.locator('[data-enregistrer]:visible').first().click();
  await page.waitForSelector('[data-terminer]:visible', { timeout: 15000 });
  await page.waitForTimeout(25000);
}

// Suit le message toutes les 100 ms, de « Terminer » à l'offre en préparation.
async function suivreEnvoi(page, nom) {
  const t0 = Date.now();
  await page.locator('[data-terminer]:visible').first().click();
  let vuA = null;
  let cacheA = null;
  let capture = false;
  let posts = [];
  page.on('response', (r) => { if (/\/import$/.test(r.url())) posts.push(Date.now() - t0); });
  while (Date.now() - t0 < 90000) {
    const visible = await page.locator('[data-reseau-lent]').isVisible().catch(() => false);
    if (visible && vuA === null) vuA = Date.now() - t0;
    if (visible && !capture && Date.now() - t0 > vuA + 300) { await cap(page, nom + '-message'); capture = true; }
    if (vuA !== null && !visible && cacheA === null) cacheA = Date.now() - t0;
    const pret = await page.locator('[data-arriere-plan]').isVisible().catch(() => false);
    if (pret) { if (vuA !== null && cacheA === null && !visible) cacheA = Date.now() - t0; break; }
    await page.waitForTimeout(100);
  }
  const garde = await page.locator('[data-reseau-lent-garde]').isHidden().then((h) => !h).catch(() => null);
  await cap(page, nom + '-apres');
  note(nom, ': message vu à', vuA, 'ms, caché à', cacheA, 'ms, réponse /import à', posts.join(','), 'ms, phrase « gardée » visible :', garde);
  return { vuA, cacheA };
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

  // 1. Réseau faible : 10 Ko/s en montée.
  await dicter(page);
  const cdp = await brider(page, 10 * KO);
  const lent = await suivreEnvoi(page, '01-bride');
  await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  await brider(page, -1);
  await page.waitForTimeout(20000);

  // 2. Réseau normal : aucun message.
  await dicter(page);
  const normal = await suivreEnvoi(page, '02-normal');
  await page.waitForTimeout(20000);

  // 3. La page des dictées, au PC.
  const pc = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-CH' });
  const admin = await pc.newPage();
  await connecter(admin, 'recette-e1');
  await admin.goto(BASE + '/admin/dictees', { waitUntil: 'load' });
  await cap(admin, '03-dictees-pc', true);
  const ligne = await admin.locator('.dictees-liste tbody tr').first().innerText();
  const debit = await admin.locator('.dictees-debit').innerText();
  note('première ligne :', ligne.replace(/\s+/g, ' '));
  note('statistiques :', debit);
  const lien = await admin.locator('.dictees-liste tbody tr').nth(1).locator('a').first().getAttribute('href');
  await admin.goto(BASE + lien, { waitUntil: 'load' });
  await cap(admin, '04-rapport-bridee', true);
  note('rapport de la dictée bridée :', lien);

  note('erreurs de la page :', erreurs.length ? erreurs.join(' | ') : 'aucune');
  const ok = lent.vuA !== null && lent.vuA >= 3000 && lent.vuA < 4000 && lent.cacheA !== null && normal.vuA === null;
  note(ok ? 'RECETTE VERTE' : 'RECETTE ROUGE');
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });

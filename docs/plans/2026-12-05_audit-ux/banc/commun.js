// Commun aux parcours des retours du 06.12 (lancés depuis Windows, node de Windows) : Playwright, Chromium, une seule
// connexion par lancement. Compte de la base de vue locale : courriel et mot de passe dans ~/.offregen-auditretours-compte
// (WSL), jamais dans le dépôt ; la session gardée va dans le dossier temporaire, hors du dépôt.
const fs = require('fs');
const os = require('os');
const path = require('path');
const pw = require(process.env.MK_PLAYWRIGHT || 'C:/Users/xavie/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright');
const CHROME = process.env.MK_CHROMIUM || 'C:/Users/xavie/AppData/Local/ms-playwright/chromium-1243/chrome-win64/chrome.exe';
const BASE = process.env.BASE || 'http://localhost:8163';
const ETAT = path.join(os.tmpdir(), 'offregen-auditretours-session.json');

const TELEPHONE = { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, deviceScaleFactor: 2 };
const PC = { viewport: { width: 1440, height: 900 } };

async function navigateur() {
  return pw.chromium.launch({ executablePath: CHROME });
}

// Une seule connexion par script : l'état est gardé et repris.
async function contexte(browser, gabarit) {
  if (!fs.existsSync(ETAT)) {
    const lignes = fs.readFileSync('//wsl.localhost/Ubuntu/home/xavie/.offregen-auditretours-compte', 'utf8').trim().split('\n');
    const c = await browser.newContext(PC);
    const p = await c.newPage();
    await p.goto(BASE + '/connexion');
    await p.fill('#courriel', lignes[0]);
    await p.fill('#mot_de_passe', lignes[1]);
    await p.click('button[form=connexion]');
    await p.waitForURL((u) => !String(u).includes('/connexion'), { timeout: 15000 });
    await c.storageState({ path: ETAT });
    await c.close();
  }
  const ctx = await browser.newContext({ ...gabarit, storageState: ETAT });
  return ctx;
}

function surveiller(page, erreurs) {
  page.on('pageerror', (e) => erreurs.push('JS: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') erreurs.push('console: ' + m.text()); });
  page.on('response', (r) => { if (r.status() >= 500) erreurs.push('HTTP ' + r.status() + ' ' + r.url()); });
}

module.exports = { pw, BASE, TELEPHONE, PC, navigateur, contexte, surveiller };

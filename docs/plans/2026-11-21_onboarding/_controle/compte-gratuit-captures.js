// Captures avant / après de MAQUETTE-compte-gratuit.html (chantier onboarding, 2026-11-28), sur le serveur local.
// Avant : les vrais écrans de la démo. Après : les mêmes écrans, textes remplacés dans la page d'après
// compte-gratuit-retouches.json (écrit par compte-gratuit-assembler.py). Rien n'est codé : c'est une proposition.
// Usage : node compte-gratuit-captures.js <dossier des images>   (MK_PLAYWRIGHT et MK_CHROMIUM posés, serveur sur 8012)
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const pw = require(process.env.MK_PLAYWRIGHT);
const BASE = 'http://localhost:8012';
const dir = process.argv[2];
const T = JSON.parse(fs.readFileSync(path.join(__dirname, 'compte-gratuit-retouches.json'), 'utf8'));
const FINIR = '/home/xavie/offreGen-onboarding/docs/plans/2026-11-21_onboarding/_controle/compte-gratuit-finir.php'; // avance la fin de la démo dans la base locale
const compte = fs.readFileSync('//wsl.localhost/Ubuntu/home/xavie/.offregen-dev-lot12-admin-compte', 'utf8');
const motAdmin = (compte.match(/Mot de passe[^:]*:\s*(\S+)/) || [])[1];
const erreurs = [], manques = [];
function ecoute(p, qui) {
  p.on('pageerror', e => erreurs.push(qui + ' pageerror ' + e));
  p.on('response', r => { if (r.status() >= 400) { erreurs.push(qui + ' HTTP ' + r.status() + ' ' + r.url().replace(/\/d\/.*/, '/d/<jeton>')); } });
}
async function prise(p, nom, haut) {
  await p.waitForTimeout(250);
  await p.screenshot({ path: dir + '/' + nom + '.jpg', type: 'jpeg', quality: 82, clip: haut ? { x: 0, y: 0, width: 390, height: haut } : undefined });
}
// [sélecteur, html ou null (retirer), rang, mode] ; mode « apres » pose le html après l'élément.
async function retoucher(p, cle) {
  const m = await p.evaluate(rs => {
    const absents = [];
    for (const [sel, html, rang, mode] of rs) {
      const el = document.querySelectorAll(sel)[rang || 0];
      if (!el) { absents.push(sel); continue; }
      if (html === null) { el.remove(); } else if (mode === 'apres') { el.insertAdjacentHTML('afterend', html); } else { el.innerHTML = html; }
    }
    return absents;
  }, T[cle]);
  m.forEach(s => manques.push(cle + ' : ' + s));
}
(async () => {
  fs.mkdirSync(dir, { recursive: true });
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const tel = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 };

  // Le commercial (ici l'administrateur local) prépare une démo de peintre.
  const p = await (await b.newContext(tel)).newPage(); ecoute(p, 'equipe');
  await p.goto(BASE + '/connexion');
  await p.fill('#courriel', 'lot12-admin@exemple.ch'); await p.fill('#mot_de_passe', motAdmin);
  await p.click('button[form="connexion"]');
  await p.waitForURL(u => !String(u).includes('/connexion'), { timeout: 15000 });
  await p.goto(BASE + '/admin/demos/nouvelle');
  await p.check('input[name="metier"][value="peintre"]');
  await p.fill('#entreprise', 'Peinture Morel');
  await p.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
  await prise(p, 'e-avant');
  await retoucher(p, 'e'); await prise(p, 'e-apres');
  await p.click('.actionbar button[type="submit"]');
  await p.waitForSelector('.qr');
  const id = (p.url().match(/artisans\/(\d+)/) || [])[1];
  const lien = (await p.getAttribute('a.lien', 'href')).replace(/^https?:\/\/[^/]+/, BASE);
  await prise(p, 'f-avant');
  await retoucher(p, 'f'); await prise(p, 'f-apres');

  // Le client, sur son téléphone. Ouvrir la page ne consomme pas le lien.
  const c = await (await b.newContext(tel)).newPage(); ecoute(c, 'client');
  await c.goto(lien);
  await prise(c, 'a-avant');
  await retoucher(c, 'a'); await prise(c, 'a-apres');
  await c.goto(lien);
  await c.fill('#courriel', 'luc@peinture-morel.example');
  await c.click('.actionbar button[type="submit"]');
  await c.waitForURL(u => !String(u).includes('/d/'), { timeout: 15000 });
  await c.waitForTimeout(600);
  await prise(c, 'c-avant', 300);
  await retoucher(c, 'c'); await prise(c, 'c-apres', 300);

  // La fin : la date de fin de la démo est avancée dans la base locale.
  console.log(execFileSync('wsl', ['-d', 'Ubuntu', '-e', 'php', FINIR, id]).toString().trim().replace(/\d+/, '<id>'));
  await c.setViewportSize({ width: 390, height: 1040 });
  await c.goto(BASE + '/fin-de-demo');
  await prise(c, 'd-avant');
  await retoucher(c, 'd'); await prise(c, 'd-apres');

  console.log('images :', fs.readdirSync(dir).filter(f => f.endsWith('.jpg')).length);
  console.log('sélecteurs introuvables :', JSON.stringify(manques));
  console.log('erreurs relevées :', JSON.stringify(erreurs));
  await b.close();
  if (manques.length || erreurs.length) { process.exit(1); }
})().catch(e => { console.error('ÉCHEC', e); process.exit(1); });

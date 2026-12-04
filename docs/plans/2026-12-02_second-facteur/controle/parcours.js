// Contrôle visuel du second facteur sur le serveur local (base offregen_2fa_vue, comptes inventés).
// Usage : node parcours.js ecrans | bandeau | remise
const pw = require(process.env.MK_PLAYWRIGHT);
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

const BASE = 'http://127.0.0.1:8781';
const MDP = 'motdepasse-vue-2fa';
const cles = JSON.parse(fs.readFileSync(path.join(__dirname, 'cles.json'), 'utf8'));
const sortie = path.join(__dirname, 'captures');
fs.mkdirSync(sortie, { recursive: true });
const phase = process.argv[2] || 'ecrans';

function base32(s) {
  const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of s.replace(/[\s=]/g, '').toUpperCase()) bits += a.indexOf(c).toString(2).padStart(5, '0');
  const octets = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) octets.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(octets);
}
function pas() { return Math.floor(Date.now() / 1000 / 30); }
function totp(cle, p = pas()) {
  const compteur = Buffer.alloc(8);
  compteur.writeBigUInt64BE(BigInt(p));
  const h = crypto.createHmac('sha1', base32(cle)).update(compteur).digest();
  const o = h[h.length - 1] & 0xf;
  const n = ((h[o] & 0x7f) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(n % 1000000).padStart(6, '0');
}
// Un code par pas et par compte (rejeu refusé) : attendre le pas suivant le dernier servi.
// Lucie et Nina viennent d'être installées par peupler.php : leur premier code doit venir du pas suivant.
const dernier = { 'lucie@exemple.ch': pas(), 'nina@exemple.ch': pas() };
async function codeFrais(courriel, cle) {
  while (dernier[courriel] !== undefined && pas() <= dernier[courriel]) await new Promise((r) => setTimeout(r, 500));
  dernier[courriel] = pas();
  return totp(cle);
}

const releve = [];
// Le dernier lien de remise à zéro écrit dans var/courriels (messagerie en fichiers du serveur local).
function lienRecu() {
  const { execFileSync } = require('child_process');
  const brut = execFileSync('wsl', ['-d', 'Ubuntu', '-e', 'bash', '-c', "cd ~/offreGen-2fa/var/courriels && grep -oaE '/second-facteur/remise/[A-Za-z0-9_-]{43}' $(ls -t | head -1) | head -1"]).toString().trim();
  if (!brut) throw new Error('Aucun lien de remise à zéro dans le dernier courriel.');
  return BASE + brut;
}
async function photo(page, nom, format) {
  await page.waitForLoadState('networkidle');
  const deborde = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  await page.screenshot({ path: path.join(sortie, `${nom}-${format}.png`), fullPage: format === 'tel' });
  releve.push(`${format} ${nom} : ${page.url().replace(BASE, '')}, débordement ${deborde}`);
}
async function connecter(page, courriel) {
  await page.goto(BASE + '/connexion');
  await page.fill('#courriel', courriel);
  await page.fill('#mot_de_passe', MDP);
  await page.click('button[form="connexion"]');
  await page.waitForURL((u) => !u.pathname.endsWith('/connexion'));
}
async function avecCode(page, courriel) {
  await connecter(page, courriel);
  await page.fill('#code', await codeFrais(courriel, cles[courriel].cle));
  await page.check('input[name="retenir"]');
  await page.click('button[form="code-2fa"]');
  await page.waitForURL((u) => !u.pathname.startsWith('/connexion'));
}

async function suiteLucie(page, format) {
  await avecCode(page, 'lucie@exemple.ch');
  await page.goto(BASE + '/admin/securite');
  await photo(page, 'e5-securite', format);
  await page.goto(BASE + '/admin/equipe/' + cles.ids['nina@exemple.ch']);
  await photo(page, 'e6-fiche', format);
  await page.click('summary:has-text("Réinitialiser son second facteur")');
  await photo(page, 'e7-reinitialiser', format);
  await page.click('summary:has-text("Réinitialiser son second facteur")');
  await page.click('summary:has-text("Donner le droit administrateur")');
  await photo(page, 'e8-droit', format);
  await page.goto(BASE + '/admin/plus');
  await photo(page, 'plus', format);
}

(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const formats = [['tel', { width: 390, height: 844 }, 2, 'neuf1@exemple.ch'], ['pc', { width: 1280, height: 800 }, 1, 'neuf2@exemple.ch']];
  for (const [format, vue, dsf, neuf] of formats) {
    const ctx = await b.newContext({ viewport: vue, deviceScaleFactor: dsf, colorScheme: 'light', locale: 'fr-CH' });
    const page = await ctx.newPage();
    const erreurs = [];
    page.on('console', (m) => { if (m.type() === 'error') erreurs.push(m.text()); });
    page.on('pageerror', (e) => erreurs.push(String(e)));
    if (phase === 'ecrans') {
      // e1 puis e2 : installation d'un compte neuf, jusqu'aux codes de secours.
      await connecter(page, neuf);
      await photo(page, 'e1-installer', format);
      // La vue réelle, défilée jusqu'en bas : la capture pleine page superpose les barres fixes.
      await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
      await page.waitForTimeout(300);
      await page.screenshot({ path: path.join(sortie, `e1-installer-bas-${format}.png`) });
      const cle = (await page.textContent('.cle-2fa')).replace(/\s/g, '');
      await page.fill('#code', totp(cle));
      await page.click('button[form="installer-2fa"]');
      await page.waitForURL((u) => u.pathname === '/admin/securite/codes');
      await photo(page, 'e2-codes', format);
      // e3, erreur, e4 : Nina sur l'écran du code.
      const ctxNina = await b.newContext({ viewport: vue, deviceScaleFactor: dsf, colorScheme: 'light', locale: 'fr-CH' });
      const nina = await ctxNina.newPage();
      await connecter(nina, 'nina@exemple.ch');
      await photo(nina, 'e3-code', format);
      const juste = totp(cles['nina@exemple.ch'].cle);
      await nina.fill('#code', juste === '000000' ? '111111' : '000000');
      await nina.click('button[form="code-2fa"]');
      await photo(nina, 'e3-erreur', format);
      await nina.click('a[href="/connexion/secours"]');
      await photo(nina, 'e4-secours', format);
      await ctxNina.close();
      // e5 à e8 : Lucie, administratrice, dans son propre navigateur.
      await ctx.close();
      const ctxLucie = await b.newContext({ viewport: vue, deviceScaleFactor: dsf, colorScheme: 'light', locale: 'fr-CH' });
      const lucie = await ctxLucie.newPage();
      lucie.on('console', (m) => { if (m.type() === 'error') erreurs.push(m.text()); });
      lucie.on('pageerror', (e) => erreurs.push(String(e)));
      await suiteLucie(lucie, format);
      if (erreurs.length) releve.push(`ERREURS ${format} : ${erreurs.join(' | ')}`);
      await ctxLucie.close();
      continue;
    }
    if (phase === 'remise') {
      // r1 à r5 : Lucie demande la remise à zéro de Nina, Nina confirme depuis son courriel (Xavier, 2026-12-02).
      await avecCode(page, 'lucie@exemple.ch');
      await page.goto(BASE + '/admin/equipe/' + cles.ids['nina@exemple.ch']);
      await page.click('summary:has-text("Réinitialiser son second facteur")');
      await photo(page, 'r1-demande', format);
      await page.locator('.carte-2fa').first().screenshot({ path: path.join(sortie, `r1-demande-carte-${format}.png`) });
      await page.evaluate(() => document.getElementById('code-remise').scrollIntoView({ block: 'center' }));
      await page.waitForTimeout(300);
      await page.screenshot({ path: path.join(sortie, `r1-code-${format}.png`) });
      await page.fill('#code-remise', await codeFrais('lucie@exemple.ch', cles['lucie@exemple.ch'].cle));
      await page.click('button:has-text("Envoyer la demande")');
      await page.waitForLoadState('networkidle');
      await photo(page, 'r2-envoyee', format);
      await page.locator('.carte-2fa').first().screenshot({ path: path.join(sortie, `r2-envoyee-carte-${format}.png`) });
      const lien = lienRecu();
      const ctxNina = await b.newContext({ viewport: vue, deviceScaleFactor: dsf, colorScheme: 'light', locale: 'fr-CH' });
      const nina = await ctxNina.newPage();
      nina.on('console', (m) => { if (m.type() === 'error') erreurs.push(m.text()); });
      await nina.goto(lien);
      await photo(nina, 'r3-confirmer', format);
      await nina.click('button:has-text("Confirmer la remise à zéro")');
      await nina.waitForLoadState('networkidle');
      await photo(nina, 'r4-faite', format);
      await nina.goto(lien);
      await photo(nina, 'r5-perime', format);
      await ctxNina.close();
      if (erreurs.length) releve.push(`ERREURS ${format} : ${erreurs.join(' | ')}`);
      await ctx.close();
      continue;
    }
    {

      // e9 : interrupteur coupé (la session de Lucie s'ouvre au mot de passe seul), marque « Dispensé du code ».
      await connecter(page, 'lucie@exemple.ch');
      await page.goto(BASE + '/admin/equipe');
      await photo(page, 'e9-bandeau', format);
    }
    if (erreurs.length) releve.push(`ERREURS ${format} : ${erreurs.join(' | ')}`);
    await ctx.close();
  }
  await b.close();
  console.log(releve.join('\n'));
})().catch((e) => { console.error(e); process.exit(1); });

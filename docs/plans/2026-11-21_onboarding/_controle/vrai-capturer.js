// Parcourt la VRAIE application (branche onboarding-lot14, serveur local, base offregen_lot14_vue, données inventées) et
// enregistre chaque écran tel qu'elle le rend : HTML après exécution des scripts, adresse, et l'élément touché pour aller
// au suivant. vrai-assembler.py en fait ensuite le prototype cliquable.
// Usage : node vrai-capturer.js <dossier de sortie>   (MK_PLAYWRIGHT et MK_CHROMIUM posés, serveur sur 8141)
const fs = require('fs');
const crypto = require('crypto');
const { execFileSync } = require('child_process');
const pw = require(process.env.MK_PLAYWRIGHT);
const BASE = 'http://localhost:8141';
const dir = process.argv[2];
const C = '/home/xavie/offreGen-lot14/docs/plans/2026-11-21_onboarding/_controle/';
const wsl = (...a) => execFileSync('wsl', ['-d', 'Ubuntu', '-e', ...a]).toString().trim();
const php = (...a) => wsl('php', ...a);
const versWsl = f => f.replace(/^([A-Za-z]):\//, (m, d) => '/mnt/' + d.toLowerCase() + '/');
const courriel = (adr, sortie, rang) => wsl('python3', C + 'vrai-courriel.py', adr, versWsl(sortie || '/tmp/lot14-courriel.html'), String(rang ?? 1)).split('\n');
const ecrans = [], erreurs = [];
const NINA = 'nina.rey@lot14.test', LUC = 'luc@peinture-morelet.example', MDP = 'une phrase facile a retenir 42';

function ecoute(p, qui) {
  p.on('pageerror', e => erreurs.push(qui + ' pageerror ' + e));
  p.on('response', r => { if (r.status() >= 500) erreurs.push(qui + ' HTTP ' + r.status() + ' ' + r.url()); });
}
// Un écran : son HTML tel qu'affiché, puis le geste qui mène au suivant (sélecteur CSS, ou null).
async function ecran(p, id, clic, opts = {}) {
  await p.waitForTimeout(opts.attente || 700);
  // Les canevas (aperçu du PDF) ne survivent pas au HTML : figés en image à leur taille affichée.
  await p.evaluate(() => document.querySelectorAll('canvas').forEach(c => {
    try { const i = new Image(); i.src = c.toDataURL('image/png'); i.className = c.className; i.style.cssText = c.style.cssText;
      const r = c.getBoundingClientRect(); if (!i.style.width && r.width) { i.style.width = r.width + 'px'; i.style.height = r.height + 'px'; }
      c.replaceWith(i); } catch (e) {}
  }));
  // Une feuille produite par l'application pour ce compte (couleur de la marque) est versée dans la page.
  await p.evaluate(async () => {
    for (const l of [...document.querySelectorAll('link[rel="stylesheet"]')]) {
      const u = new URL(l.href, location.href);
      if (u.origin !== location.origin || /^\/(css|fonts)\//.test(u.pathname)) continue;
      try { const st = document.createElement('style'); st.textContent = await (await fetch(u, { credentials: 'same-origin' })).text(); l.replaceWith(st); } catch (e) {}
    }
  });
  // Ce qui a été tapé ou coché vit dans les propriétés des champs, pas dans le HTML : on l'y écrit.
  await p.evaluate(() => {
    document.querySelectorAll('input').forEach(i => {
      if (i.type === 'checkbox' || i.type === 'radio') { if (i.checked) i.setAttribute('checked', ''); else i.removeAttribute('checked'); }
      else if (i.type !== 'file' && i.type !== 'hidden') i.setAttribute('value', i.value);
    });
    document.querySelectorAll('textarea').forEach(t => { t.textContent = t.value; });
    document.querySelectorAll('select').forEach(s => s.querySelectorAll('option').forEach(o => { if (o.selected) o.setAttribute('selected', ''); else o.removeAttribute('selected'); }));
  });
  const html = await p.content();
  fs.writeFileSync(`${dir}/${id}.html`, html);
  await p.screenshot({ path: `${dir}/${id}.png` });
  const defile = await p.evaluate(() => Math.round(window.scrollY));
  ecrans.push({ id, url: p.url().replace(BASE, ''), clic, defile, ...(opts.meta || {}) });
  console.log('écran', id, p.url().replace(BASE, ''));
}
async function toucher(p, sel) { await p.locator(sel).first().click(); await p.waitForLoadState('load').catch(() => {}); await p.waitForTimeout(500); }
function totp(cle) {
  const al = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', bits = cle.replace(/[\s=]/g, '').toUpperCase().split('').map(c => al.indexOf(c).toString(2).padStart(5, '0')).join('');
  const k = Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2)));
  const t = Buffer.alloc(8); t.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const h = crypto.createHmac('sha1', k).update(t).digest(), o = h[19] & 15;
  return String(((h.readUInt32BE(o) & 0x7fffffff) % 1e6)).padStart(6, '0');
}
async function mdp(p) { await p.fill('#mot_de_passe', MDP); if (await p.locator('#confirmation').count()) await p.fill('#confirmation', MDP); }
// Une page qui se redirige seule (attente de la dictée) peut couper la navigation : on attend et on recommence.
async function aller(p, url) { for (let i = 0; i < 3; i++) { try { await p.goto(url); return; } catch (e) { await p.waitForTimeout(1500); } } await p.goto(url); }
const local = u => u.replace(/^https?:\/\/[^/]+/, BASE);

(async () => {
  fs.mkdirSync(dir, { recursive: true });
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM, args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream'] });
  const tel = { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, deviceScaleFactor: 2, permissions: ['microphone'] };

  // ---- 0. Xavier, administrateur : son mot de passe, puis il ajoute Nina à l'équipe ----
  const xa = await (await b.newContext(tel)).newPage(); ecoute(xa, 'xavier');
  const connecter = async (p, adr) => { await aller(p, BASE + '/connexion'); await p.fill('#courriel', adr); await p.fill('#mot_de_passe', MDP); await toucher(p, 'button[form="connexion"]'); };
  await connecter(xa, 'xavier@lot14.test');
  if (xa.url().includes('/connexion')) {
    await xa.goto(local(courriel('xavier@lot14.test', null, 0)[1])); await mdp(xa); await toucher(xa, '.actionbar button[type="submit"]');
  }
  console.log('xavier :', xa.url());
  await aller(xa, BASE + '/admin/equipe/nouveau');
  await xa.fill('#nom', 'Nina Rey'); await xa.fill('#courriel', NINA); await xa.check('input[name="role"][value="commercial"]');
  await toucher(xa, '.actionbar button[form="membre"]');
  console.log('membre :', xa.url(), (await xa.locator('.alerte').allInnerTexts()).join(' | '));

  // ---- Acte 1 : l'arrivée de Nina ----
  const ni = await (await b.newContext(tel)).newPage(); ecoute(ni, 'nina');
  const [objetN, lienN] = courriel(NINA, dir + '/courriel-acces.html', 0);
  ecrans.push({ id: 'courriel-acces', courriel: true, objet: objetN, clic: 'a[href*="/mot-de-passe/"]' });
  await ni.goto(local(lienN));
  await mdp(ni);
  await ecran(ni, 'a1', '.actionbar button[type="submit"]');
  await toucher(ni, '.actionbar button[type="submit"]');
  if (ni.url().includes('/connexion') && !ni.url().includes('installer')) { await ni.fill('#courriel', NINA); await mdp(ni); await toucher(ni, 'button[form="connexion"]'); }
  console.log('après le mot de passe :', ni.url());
  // Le code du téléphone s'installe à la connexion suivante, pas au premier passage : capturé seulement s'il paraît.
  if (await ni.locator('.cle-2fa').count()) {
    await ni.fill('#code', totp((await ni.locator('.cle-2fa').innerText()).trim()));
    await ecran(ni, 'a2', '.actionbar button[form="installer-2fa"]');
    await toucher(ni, '.actionbar button[form="installer-2fa"]');
  }
  for (let i = 0; i < 3 && !ni.url().includes('/admin/bienvenue'); i++) {
    await ecran(ni, 'a3' + (i || ''), '.actionbar .btn.primary, .actionbar a.btn');
    await toucher(ni, '.actionbar .btn.primary, .actionbar a.btn');
  }
  for (let n = 1; n <= 5; n++) {
    const fin = n === 5;
    const sel = fin ? '.actionbar .btn.primary, .actionbar button.primary' : '.actionbar .btn.primary, .actionbar a.primary';
    await ecran(ni, 'b' + n, sel, { attente: n === 2 ? 2500 : 700 });
    await toucher(ni, sel);
  }
  // Le guide : onze gestes.
  const etapes = [
    ['g1', ".tabs a[href='/admin/artisans']"],
    ['g2', ".actionbar a[href='/admin/demos/nouvelle']"],
    ['g3', "label:has(input[name='metier'][value='peintre'])"],
    ['g4', ".actionbar button[form='demo']"],
    ['g5', '[data-ouvrir-entrainement]'],
  ];
  for (const [id, sel] of etapes) { await ecran(ni, id, sel, { attente: 1200 }); await toucher(ni, sel); }
  await ni.waitForTimeout(800);
  await ecran(ni, 'g6', '.micro-central, [data-micro], button.micro', { attente: 1200 });
  await toucher(ni, '.micro-central');
  await ecran(ni, 'g7', '[data-commencer], [data-guide-conseils] button.primary, button:has-text("Commencer")', { attente: 1200 });
  await toucher(ni, '[data-guide-conseils] button.primary, button:has-text("Commencer la dictée")');
  await ni.waitForTimeout(7000);
  await ecran(ni, 'g8', 'button:has-text("Terminer")', { attente: 300 });
  await toucher(ni, 'button:has-text("Terminer")');
  await ni.waitForTimeout(2500);
  await ecran(ni, 'g9', null, { attente: 300, meta: { auto: 2500 } });
  const entr = 'entrainement';
  php(C + 'vrai-offre.php', entr, 'nettoyer');
  const offreE = php(C + 'vrai-offre.php', entr, 'offre', 'Salon à repeindre', 'Madame Modèle', 'verifier');
  await aller(ni, BASE + '/offres/' + offreE.trim()); await ni.waitForTimeout(1200);
  await ecran(ni, 'g10', '.ruban-demo a, .ruban-demo button, a:has-text("Revenir à mon espace")', { attente: 1200 });
  await toucher(ni, 'a:has-text("Revenir à mon espace"), button:has-text("Revenir à mon espace")');
  await ecran(ni, 'g11', ".tabs a[href='/admin/plus']", { attente: 1000 });

  // ---- Acte 2 : avant le rendez-vous ----
  await toucher(ni, ".tabs a[href='/admin/plus']");
  await ecran(ni, 'p1', "a[href='/admin/aide-vente']");
  await toucher(ni, "a[href='/admin/aide-vente']");
  await ecran(ni, 'p2', "a[href='/admin/questions']");
  await aller(ni, BASE + '/admin/questions');
  await ecran(ni, 'p3', null);

  // ---- Acte 3 : le rendez-vous ----
  await aller(ni, BASE + '/admin/suivi');
  await ecran(ni, 'c0', ".actionbar a[href='/admin/demos/nouvelle']");
  await toucher(ni, ".actionbar a[href='/admin/demos/nouvelle']");
  await ni.check('input[name="metier"][value="peintre"]'); await ni.fill('#entreprise', 'Peinture Morelet');
  await ecran(ni, 'c1', '.actionbar button[type="submit"]');
  await toucher(ni, '.actionbar button[type="submit"]'); await ni.waitForSelector('.qr');
  await ecran(ni, 'c2', '.qr');
  await toucher(ni, 'form[action$="/message"] button');
  const lienQ = ((await ni.content()).match(/https?:\/\/[^"'<\s]+\/d\/[A-Za-z0-9_-]{20,}/) || [])[0];
  const lu = await (await b.newContext(tel)).newPage(); ecoute(lu, 'luc');
  await lu.goto(local(lienQ)); await lu.fill('#courriel', LUC);
  await ecran(lu, 'k1', '.actionbar button[type="submit"]');
  await toucher(lu, '.actionbar button[type="submit"]');
  await ecran(lu, 'k2', '.micro-central', { attente: 1200 });
  await toucher(lu, '.micro-central');
  await ecran(lu, 'k3', '[data-guide-conseils] button.primary, button:has-text("Commencer la dictée")', { attente: 1200 });
  await toucher(lu, '[data-guide-conseils] button.primary, button:has-text("Commencer la dictée")');
  await lu.waitForTimeout(7000);
  await ecran(lu, 'k4', 'button:has-text("Terminer")', { attente: 300 });
  await toucher(lu, 'button:has-text("Terminer")'); await lu.waitForTimeout(2500);
  await ecran(lu, 'k5', null, { attente: 300, meta: { auto: 2500 } });
  php(C + 'vrai-offre.php', LUC, 'nettoyer');
  const offreL = php(C + 'vrai-offre.php', LUC, 'offre', 'Chambre et couloir à repeindre', 'Madame Rochat', 'verifier').trim();
  await aller(lu, BASE + '/offres/' + offreL); await lu.waitForTimeout(800);
  await ecran(lu, 'k6', "a.back, .bar a.back");
  await aller(lu, BASE + '/'); await lu.waitForTimeout(800);
  await ecran(lu, 'k7', null);

  // ---- Acte 4 : le soir, Luc seul ----
  wsl('bash', '-c', 'cd /home/xavie/offreGen-lot14 && php bin/traiter-file > /dev/null 2>&1; true');
  const [objetL, lienL] = courriel(LUC, dir + '/courriel-offre.html', 0);
  ecrans.push({ id: 'courriel-offre', courriel: true, objet: objetL, clic: 'a[href*="/mot-de-passe/"]' });
  const lu2 = await (await b.newContext(tel)).newPage(); ecoute(lu2, 'luc-soir');
  await lu2.goto(local(lienL)); await mdp(lu2);
  await ecran(lu2, 'm2', '.actionbar button[type="submit"]');
  await toucher(lu2, '.actionbar button[type="submit"]');
  const offreUrl = '/offres/' + offreL;
  await aller(lu2, BASE + offreUrl + '/apercu'); await lu2.waitForTimeout(2500);
  await ecran(lu2, 'o1', '.actionbar [data-partager]', { attente: 300 });
  await toucher(lu2, '.actionbar [data-partager]');
  await ecran(lu2, 'o2', '[data-envoi-bloque] a.btn.primary', { attente: 400 });
  await toucher(lu2, '[data-envoi-bloque] a.btn.primary');
  await lu2.waitForSelector('[data-registre-resultats]:not([hidden]) li, [data-registre-aucune]:not([hidden])', { timeout: 8000 }).catch(() => {});
  // Nom inventé, absent du registre : aucune vraie entreprise dans le prototype. Luc tape son adresse à la main.
  await ecran(lu2, 'e1', 'a[href="/bienvenue/entreprise?saisie=main"]', { attente: 600 });
  await toucher(lu2, 'a[href="/bienvenue/entreprise?saisie=main"]');
  await lu2.fill('#entreprise', 'Peinture Morelet Sàrl'); await lu2.fill('#adresse_rue', 'Rue du Stand'); await lu2.fill('#adresse_numero', '12');
  await lu2.fill('#adresse_npa', '2800'); await lu2.fill('#adresse_localite', 'Delémont');
  await lu2.keyboard.press('Escape'); await lu2.locator('h1').first().click(); await lu2.waitForTimeout(400);
  await ecran(lu2, 'e1b', '.actionbar button.primary');
  await toucher(lu2, '.actionbar button.primary');
  await lu2.fill('#telephone', '032 422 00 00'); await lu2.fill('#courriel_contact', LUC); await lu2.fill('#contact_nom', 'Luc Morel');
  await lu2.click('label.puce:has(input[value="0"])');
  await ecran(lu2, 'e2', '.actionbar button.primary');
  await toucher(lu2, '.actionbar button.primary');
  await ecran(lu2, 'e3', '.actionbar button.primary');
  await toucher(lu2, '.actionbar button.primary');
  await ecran(lu2, 'e4', '.actionbar button.primary', { attente: 1000 });
  await toucher(lu2, '.actionbar button.primary');
  await ecran(lu2, 'e5', '.actionbar button.primary');
  await toucher(lu2, '.actionbar button.primary'); await lu2.waitForTimeout(2500);
  await ecran(lu2, 'e6', '.actionbar [data-partager]', { attente: 300 });

  // ---- Acte 5 : le suivi de Nina ----
  await aller(ni, BASE + '/admin/suivi');
  await ecran(ni, 's1', 'a.plus-ligne[href^="/admin/artisans/"]');
  await toucher(ni, 'a.plus-ligne[href^="/admin/artisans/"]');
  await ecran(ni, 's2', null);

  // ---- Acte 6 : les 5 offres utilisées ----
  for (const t of ['Façade côté rue', 'Cage d\'escalier', 'Bureau du rez']) php(C + 'vrai-offre.php', LUC, 'offre', t, 'Famille Brahier');
  const derniere = php(C + 'vrai-offre.php', LUC, 'offre', 'Façade de la villa Brahier', 'Famille Brahier').trim();
  await aller(lu2, BASE + '/offres/' + derniere); await lu2.waitForTimeout(1000);
  await ecran(lu2, 'd5', 'a:has-text("Voir les formules")');
  await aller(lu2, BASE + '/'); await lu2.waitForTimeout(800);
  await ecran(lu2, 'd6', ".tabs a[href='/plus'], .tabs a:has-text('Plus')");
  await aller(lu2, BASE + '/formules'); await lu2.waitForTimeout(800);
  await ecran(lu2, 'f1', "a[href='/demander-un-appel']");
  await aller(lu2, BASE + '/plus'); await lu2.waitForTimeout(600);
  await ecran(lu2, 'pl', "a[href='/demander-un-appel']");
  await aller(lu2, BASE + '/demander-un-appel'); await lu2.waitForTimeout(600);
  await lu2.fill('input[type="tel"]', '079 555 12 34'); await lu2.click('label.puce:has(input[name="moment"])');
  await ecran(lu2, 'ap1', '.actionbar button[type="submit"]');
  await toucher(lu2, '.actionbar button[type="submit"]');
  await ecran(lu2, 'ap2', null);
  const [objetA] = courriel(NINA, dir + '/courriel-appel.html');
  ecrans.push({ id: 'courriel-appel', courriel: true, objet: objetA, clic: null });
  await aller(ni, BASE + '/admin/suivi');
  await ecran(ni, 'r1', null);

  fs.writeFileSync(`${dir}/ecrans.json`, JSON.stringify(ecrans, null, 1));
  await b.close();
  console.log(erreurs.length ? 'ERREURS :\n' + erreurs.join('\n') : '0 erreur');
})().catch(async e => { console.error(e); fs.writeFileSync(`${dir}/ecrans.json`, JSON.stringify(ecrans, null, 1)); console.log(erreurs.join('\n')); process.exit(1); });

// Navigation d'un visiteur sur la maquette de Dicta, comme sur son téléphone.
// usage : node naviguer.js <parcours.json> <dossier des captures>
// parcours.json : { "page": "A" | "B" | "actuelle", "etapes": [ ... ] }
// Chaque étape fait une action, puis prend une capture de l'écran (NN-action.jpg) et écrit le texte visible à l'écran.
// Actions :
//   {"faire":"defiler","px":700}             défile vers le bas (valeur négative : vers le haut)
//   {"faire":"aller","ancre":"#tarifs"}       va à une section
//   {"faire":"toucher","texte":"Dicter ma première offre"}   touche le premier bouton ou lien visible qui porte ce texte
//   {"faire":"toucher","selecteur":"#rec-fin"}                touche un élément précis
//   {"faire":"taper","selecteur":"#entreprise","texte":"Peinture Martin"}
//   {"faire":"attendre","ms":2000}
//   {"faire":"capture"}                       seulement une capture
// Le parcours repart du début à chaque lancement : ajoute tes étapes à la suite et relance.
const pw = require(process.env.MK_PLAYWRIGHT);
const fs = require('fs');
const path = require('path');
const PAGES = { A: 'MAQUETTE-site-vente-a.html', B: 'MAQUETTE-site-vente-b.html', actuelle: 'MAQUETTE-site-vente-page.html' };
const DOSSIER = '//wsl.localhost/Ubuntu/home/xavie/offreGen-site-vente/docs/plans/2026-11-27_site-vente/';

(async () => {
  const parcours = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
  const sortie = process.argv[3];
  fs.mkdirSync(sortie, { recursive: true });
  for (const f of fs.readdirSync(sortie)) if (/^\d\d-.*\.jpg$/.test(f)) fs.unlinkSync(path.join(sortie, f));
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true, locale: 'fr-CH' });
  const page = await ctx.newPage();
  const erreurs = [];
  page.on('pageerror', (e) => erreurs.push(e.message));
  await page.goto('file:' + DOSSIER + PAGES[parcours.page || 'A']);
  await page.waitForTimeout(1200);
  const visible = () => page.evaluate(() => {
    const h = window.innerHeight, vu = new Set(), lignes = [];
    const racine = document.querySelector('dialog[open]') || document;
    for (const el of racine.querySelectorAll('h1,h2,h3,p,li,button,a,summary,label,output,td,th,figcaption,blockquote,b')) {
      const r = el.getBoundingClientRect();
      if (r.bottom < 0 || r.top > h || r.width === 0 || r.height === 0) continue;
      const st = getComputedStyle(el); if (st.visibility === 'hidden' || st.display === 'none') continue;
      if ([...el.children].some((c) => ['P', 'LI', 'H3', 'BUTTON', 'A'].includes(c.tagName))) continue;
      const t = el.innerText.replace(/\s+/g, ' ').trim(); if (!t || vu.has(t)) continue; vu.add(t); lignes.push(t);
    }
    return lignes.join(' | ');
  });
  let n = 0;
  const etapes = [{ faire: 'capture' }].concat(parcours.etapes || []);
  for (const e of etapes) {
    n++;
    let note = e.faire;
    try {
      if (e.faire === 'defiler') { await page.mouse.wheel(0, e.px || 700); await page.waitForTimeout(700); }
      else if (e.faire === 'aller') { await page.evaluate((a) => document.querySelector(a).scrollIntoView({ block: 'start' }), e.ancre); await page.waitForTimeout(900); }
      else if (e.faire === 'toucher') {
        const l = e.selecteur ? page.locator(e.selecteur).first() : page.locator('button:visible, a:visible, summary:visible, [role=button]:visible').filter({ hasText: e.texte }).first();
        await l.scrollIntoViewIfNeeded(); await l.tap({ timeout: 5000 }); await page.waitForTimeout(e.ms || 1200);
        note += ' ' + (e.texte || e.selecteur);
      }
      else if (e.faire === 'taper') { const l = page.locator(e.selecteur).first(); await l.fill(e.texte); await page.waitForTimeout(500); }
      else if (e.faire === 'attendre') { await page.waitForTimeout(e.ms || 1000); }
    } catch (err) { note += ' : ÉCHEC ' + err.message.split('\n')[0]; }
    const nom = String(n).padStart(2, '0') + '-' + e.faire + '.jpg';
    await page.screenshot({ path: path.join(sortie, nom), type: 'jpeg', quality: 70 });
    console.log(nom + ' | ' + note + '\n   écran : ' + (await visible()).slice(0, 900));
  }
  if (erreurs.length) console.log('Erreurs de la page : ' + erreurs.join(' ; '));
  await b.close();
})();

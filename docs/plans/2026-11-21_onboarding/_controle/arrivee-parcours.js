// Recette par l'interface du lot 12 (chantier onboarding), sur le serveur local :
// un administrateur ajoute un commercial, qui ouvre son lien d'accès, choisit son mot de passe et arrive dans l'équipe.
// Usage : node arrivee-parcours.js <dossier des captures>
const fs = require('fs');
const pw = require(process.env.MK_PLAYWRIGHT);
const BASE = 'http://localhost:8012';
const dir = process.argv[2];
const compte = fs.readFileSync('//wsl.localhost/Ubuntu/home/xavie/.offregen-dev-lot12-admin-compte', 'utf8');
const motAdmin = (compte.match(/Mot de passe[^:]*:\s*(\S+)/) || [])[1];
const courriel = 'nina.lot12.' + Date.now() + '@exemple.ch';
const motNina = 'Lot12-' + Math.random().toString(36).slice(2, 12) + '-Aa9';
const erreurs = [];
function ecoute(p, qui) {
  p.on('pageerror', e => erreurs.push(qui + ' pageerror ' + e));
  p.on('console', m => { if (m.type() === 'error') { erreurs.push(qui + ' console ' + m.text()); } });
  p.on('response', r => { if (r.status() >= 400) { erreurs.push(qui + ' HTTP ' + r.status() + ' ' + r.url()); } });
}
async function entrer(p, c, m) {
  await p.goto(BASE + '/connexion');
  await p.fill('#courriel', c); await p.fill('#mot_de_passe', m);
  await p.click('button[form="connexion"]');
  await p.waitForURL(u => !String(u).includes('/connexion'), { timeout: 15000 });
}
// Une page longue d'un seul tenant : la fenêtre prend sa hauteur, la barre du bas reste en bas.
async function entier(p, chemin) {
  const h = await p.evaluate(() => document.documentElement.scrollHeight);
  await p.setViewportSize({ width: 390, height: Math.max(844, h) }); await p.waitForTimeout(200);
  await p.screenshot({ path: chemin });
  await p.setViewportSize({ width: 390, height: 844 }); await p.waitForTimeout(100);
}
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });

  // 1. L'administrateur ajoute le commercial.
  let ctx = await b.newContext({ viewport: { width: 1280, height: 900 } });
  let p = await ctx.newPage(); ecoute(p, 'admin');
  await entrer(p, 'lot12-admin@exemple.ch', motAdmin);
  await p.goto(BASE + '/admin/equipe');
  await p.click('a[href="/admin/equipe/nouveau"], a:has-text("Ajouter")');
  await p.fill('#nom', 'Nina Rey'); await p.fill('#courriel', courriel);
  await p.check('input[name="role"][value="commercial"]');
  await p.click('button.pc-seul[type="submit"]');
  await p.waitForSelector('#lien');
  const lien = await p.inputValue('#lien');
  console.log('1. membre créé :', await p.locator('.admin-tete').innerText().then(t => t.replace(/\s+/g, ' ').replace(courriel, '<courriel>')), '; lien d\'accès :', lien.replace(/[A-Za-z0-9_-]{20,}/, '<jeton>'));
  await ctx.close();

  // 2. Le commercial ouvre son lien sur son téléphone et choisit son mot de passe.
  ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
  p = await ctx.newPage(); ecoute(p, 'nina');
  await p.goto(lien.replace(/^https?:\/\/[^/]+/, BASE));
  const champs = p.locator('input[type="password"]');
  for (let i = 0; i < await champs.count(); i++) { await champs.nth(i).fill(motNina); }
  await p.click('button[form="nouveau"]');
  await p.waitForLoadState('load');
  console.log('2. après le mot de passe :', new URL(p.url()).pathname + new URL(p.url()).search);
  await p.goto(BASE + '/admin');
  console.log('   /admin mène à :', new URL(p.url()).pathname);

  // 3. Les cinq écrans, par le bouton « Suivant ».
  for (let n = 1; n <= 5; n++) {
    const rang = await p.locator('.bienvenue-equipe .petit').innerText();
    const titre = await p.locator('.bienvenue-equipe h1').innerText();
    if (n === 2) {
      await p.waitForTimeout(3200);
      const etat = await p.evaluate(() => ({
        n: (window.dxAnimations || []).length,
        bouton: document.querySelector('.dx-jouer').getAttribute('aria-label'),
        traits: [...document.querySelectorAll('.dx-actes i')].map(i => Number(i.style.getPropertyValue('--k') || 0).toFixed(2)).join(' '),
        legende: document.querySelector('.dx-phrase').textContent,
        scene: Math.round(document.querySelector('.dx-scene').getBoundingClientRect().height),
        largeurPage: document.documentElement.scrollWidth,
        hautDoc: document.documentElement.scrollHeight, hautFen: innerHeight,
        sceneHaut: Math.round(document.querySelector('.dx-scene').getBoundingClientRect().top),
        legendeBas: Math.round(document.querySelector('.dx-legende').getBoundingClientRect().bottom),
        basHaut: Math.round(document.querySelector('.bas').getBoundingClientRect().top),
      }));
      console.log('3. écran 2, après 3,2 s :', JSON.stringify(etat));
      for (const t of [7.4, 13.6, 19.5, 26, 31.4, 35, 39, 44]) {
        await p.evaluate(x => window.dxAnimations[0].aller(x), t);
        await p.waitForTimeout(250);
        await p.screenshot({ path: `${dir}/tel-2-anim-${String(t).replace('.', '_')}.png` });
      }
      console.log('   fin : bouton =', await p.locator('.dx-jouer').getAttribute('aria-label'), '; légende =', await p.locator('.dx-phrase').textContent());
    } else {
      await entier(p, `${dir}/tel-${n}.png`);
    }
    console.log(`   ${rang} : ${titre}`);
    if (n < 5) { await p.click('.actionbar a.btn.primary'); await p.waitForLoadState('load'); }
  }
  // 4. Les questions, l'aide à la vente, puis le départ du guide.
  await p.click('a[href="/admin/questions"]'); await p.waitForLoadState('load');
  console.log('4. questions :', await p.locator('details.rubrique').count(), 'rubriques ; ouverte :', await p.locator('details[open] summary').innerText());
  await entier(p, `${dir}/tel-questions.png`);
  await p.locator('details.rubrique').nth(3).locator('summary').click(); await p.waitForTimeout(200);
  console.log('   après un toucher sur la 4e :', await p.locator('details[open]').count(), 'ouverte :', (await p.locator('details[open] .reponse').innerText()).replace(/ /g, ' '));
  await entier(p, `${dir}/tel-questions-4.png`);
  await p.goto(BASE + '/admin/aide-vente');
  // L'aide à la vente : la calculette compte, puis « Conclure » et les objections.
  await p.locator('details.rubrique').nth(1).locator('summary').click(); await p.waitForTimeout(200);
  const calc = p.locator('[data-calculette]');
  const res = () => calc.locator('.calculette-resultat').innerText().then(x => x.replace(/\s+/g, ' ').replace(/ /g, ' '));
  console.log('   calculette, départ :', await res());
  await calc.locator('[data-champ="offres"]').fill('25'); await calc.locator('[data-champ="minutes"]').fill('35');
  console.log('   calculette, 25 offres et 35 minutes :', await res());
  await calc.locator('[data-champ="offres"]').fill('1'); await calc.locator('[data-champ="minutes"]').fill('5');
  console.log('   calculette, 1 offre et 5 minutes :', await res());
  await calc.locator('[data-champ="offres"]').fill('20'); await calc.locator('[data-champ="minutes"]').fill('30');
  await entier(p, `${dir}/tel-aide-vente.png`);
  await p.locator('details.rubrique').nth(2).locator('summary').click(); await p.waitForTimeout(200);
  await entier(p, `${dir}/tel-aide-conclure.png`);
  await p.locator('details.rubrique').nth(3).locator('summary').click(); await p.waitForTimeout(200);
  console.log('   objections :', (await p.locator('details[open] dt').allInnerTexts()).join(' | ').replace(/ /g, ' '));
  await entier(p, `${dir}/tel-aide-objections.png`);
  await p.goto(BASE + '/admin/plus');
  await entier(p, `${dir}/tel-plus.png`);
  await p.goto(BASE + '/admin/bienvenue?ecran=5');
  await p.click('[data-guide-commencer-equipe]');
  await p.waitForURL(u => String(u).includes('/admin/suivi'), { timeout: 15000 });
  await p.waitForTimeout(600);
  console.log('5. « Faire ma démo d\'entraînement » mène à :', new URL(p.url()).pathname + new URL(p.url()).search, '; guide =', await p.locator('[data-guide="equipe"]').count());
  await p.screenshot({ path: `${dir}/tel-guide-depart.png` });
  await ctx.close();

  // 6. Les mêmes écrans sur PC, clair puis sombre.
  ctx = await b.newContext({ viewport: { width: 1280, height: 900 } });
  p = await ctx.newPage(); ecoute(p, 'pc');
  await entrer(p, courriel, motNina);
  for (const [n, t] of [[2, 19.5], [2, 39], [4, 0]]) {
    await p.goto(BASE + '/admin/bienvenue?ecran=' + n);
    if (n === 2) { await p.waitForTimeout(600); await p.evaluate(x => window.dxAnimations[0].aller(x), t); await p.waitForTimeout(250); }
    await p.screenshot({ path: `${dir}/pc-${n}-${String(t).replace('.', '_')}.png` });
  }
  await p.goto(BASE + '/admin/questions'); await p.screenshot({ path: `${dir}/pc-questions.png` });
  await p.emulateMedia({ colorScheme: 'dark' });
  await p.goto(BASE + '/admin/bienvenue?ecran=2'); await p.waitForTimeout(600);
  await p.evaluate(() => window.dxAnimations[0].aller(31.4)); await p.waitForTimeout(250);
  await p.screenshot({ path: `${dir}/pc-2-sombre.png` });
  await p.goto(BASE + '/admin/bienvenue?ecran=4'); await p.screenshot({ path: `${dir}/pc-4-sombre.png` });
  await ctx.close();

  // 7. Mouvements réduits, au téléphone : une image fixe par partie.
  ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, reducedMotion: 'reduce' });
  p = await ctx.newPage(); ecoute(p, 'reduit');
  await entrer(p, courriel, motNina);
  await p.goto(BASE + '/admin/bienvenue?ecran=2'); await p.waitForTimeout(1500);
  const lit = () => p.evaluate(() => [...document.querySelectorAll('.dx-actes i')].map(i => Number(i.style.getPropertyValue('--k') || 0).toFixed(2)).join(' '));
  const a = await lit(); await p.waitForTimeout(700);
  console.log('7. mouvements réduits : immobile =', a === await lit(), a, '; légende =', await p.locator('.dx-phrase').textContent());
  await ctx.close();

  // 8. Petits écrans : la scène et la légende tiennent-elles au-dessus de « Suivant » ?
  for (const [w, h] of [[390, 664], [375, 553], [360, 740], [820, 1180]]) {
    ctx = await b.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: 2, isMobile: w < 800, hasTouch: true });
    p = await ctx.newPage(); ecoute(p, 'petit');
    await entrer(p, courriel, motNina);
    await p.goto(BASE + '/admin/bienvenue?ecran=2'); await p.waitForTimeout(700);
    await p.evaluate(() => window.dxAnimations[0].aller(26)); await p.waitForTimeout(250);
    console.log(`8. ${w} x ${h} :`, JSON.stringify(await p.evaluate(() => {
      const r = s => document.querySelector(s).getBoundingClientRect();
      return { scene: Math.round(r('.dx-scene').height), sceneHaut: Math.round(r('.dx-scene').top), legendeBas: Math.round(r('.dx-legende').bottom), barreHaut: Math.round(r('.bas').top),
        tient: r('.dx-legende').bottom <= r('.bas').top + 1, defile: document.documentElement.scrollHeight > innerHeight + 1, largeur: document.documentElement.scrollWidth,
        entete: getComputedStyle(document.querySelector('.bar')).display, menu: getComputedStyle(document.querySelector('.tabs')).display, etroit: document.querySelector('.dx').classList.contains('etroit') };
    })));
    await p.screenshot({ path: `${dir}/petit-${w}x${h}.png` });
    await ctx.close();
  }

  console.log('erreurs relevées :', JSON.stringify(erreurs, null, 1));
  await b.close();
})().catch(e => { console.error('ÉCHEC', e); console.log('erreurs relevées :', JSON.stringify(erreurs, null, 1)); process.exit(1); });

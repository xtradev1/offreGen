// Contrôle de la planche (deuxième tour) : captures section par section, puis un choix cliqué, un commentaire saisi,
// le récapitulatif relu, sa tenue après rechargement, et les liens internes vers les questions.
// Usage : MK_PLAYWRIGHT=… MK_CHROMIUM=… node planche.js <dossier du chantier> <dossier des captures>
const pw = require(process.env.MK_PLAYWRIGHT);
const path = require('path');
const dossier = process.argv[2];
const out = process.argv[3];
const url = 'file:' + path.join(dossier, 'MAQUETTE-site-vente.html').replace(/\\/g, '/');
const SECTIONS = ['lavideo', 'decembre', 'pagea', 'navigue', 'artisans', 'veille', 'scenarios', 'avis3', 'compte', 'avis2', 'avis200', 'loi', 'dit', 'regle', 'haut', 'gain', 'essai', 'pdf', 'abus', 'suite', 'dicter', 'tarifs', 'appel', 'avis', 'preuves', 'reste', 'reponses'];
(async () => {
  const browser = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const erreurs = [];
  let ctx = await browser.newContext({ viewport: { width: 1360, height: 900 }, deviceScaleFactor: 0.66 });
  let page = await ctx.newPage();
  page.on('pageerror', (e) => erreurs.push(e.message));
  // Une vidéo voit sa première requête interrompue (ERR_ABORTED) une fois ses métadonnées lues : ce n'est pas un fichier manquant.
  page.on('requestfailed', (r) => { if (/.mp4$/.test(r.url()) && /ERR_ABORTED/.test((r.failure() || {}).errorText || '')) { return; } erreurs.push('introuvable : ' + r.url().split('/').pop()); });
  await page.goto(url); await page.waitForTimeout(600);
  for (const id of SECTIONS) {
    await page.evaluate((i) => document.getElementById(i).scrollIntoView({ behavior: 'instant', block: 'start' }), id);
    await page.waitForTimeout(350);
    await page.screenshot({ path: path.join(out, 'p-' + id + '.jpg'), type: 'jpeg', quality: 62 });
  }
  console.log('sommaire : ' + (await page.locator('#mk-toc a').allInnerTexts()).join(' | '));
  console.log('barres avant / après : ' + (await page.locator('.mk-compare-bar').count()));
  console.log('blocs de choix : ' + (await page.locator('.choix').count()) + ' (' + (await page.locator('.choix').evaluateAll((l) => l.map((c) => c.dataset.q).join(', '))) + ')');
  const liens = await page.locator('main a[href^="#"]').evaluateAll((l) => l.map((a) => a.getAttribute('href')).filter((h) => !document.querySelector(h)));
  console.log('liens internes sans cible : ' + (liens.length ? liens.join(', ') : 'aucun'));
  console.log('images : ' + (await page.locator('main img').count()) + ', sans texte de remplacement : ' + (await page.locator('main img:not([alt]), main img[alt=""]').count()));
  // Le premier bloc de choix encore ouvert, s'il y en a un, est joué : deux clics, un commentaire, un rechargement.
  const q = await page.locator('.choix').first().getAttribute('data-q').catch(() => null);
  if (q) {
    await page.locator('.choix[data-q="' + q + '"] button').first().click();
    await page.locator('.choix[data-q="' + q + '"] textarea').fill('essai de commentaire');
    await page.locator('.choix[data-q="' + q + '"] button').nth(1).click();
    console.log('--- récapitulatif après deux choix\n' + (await page.locator('#recap').innerText()));
    await page.reload(); await page.waitForTimeout(500);
    console.log('--- après rechargement, ' + q + ' : ' + (await page.locator('.choix[data-q="' + q + '"] button[aria-pressed="true"]').innerText()) + ' / commentaire : ' + (await page.locator('.choix[data-q="' + q + '"] textarea').inputValue()));
    // Les réponses d'essai sont retirées : la planche part vierge chez Xavier (le stockage est propre à ce navigateur de contrôle).
    await page.evaluate(() => localStorage.clear());
    await page.locator('#q-' + q).scrollIntoViewIfNeeded();
  } else {
    console.log('aucun choix ouvert');
    await page.locator('#lavideo').scrollIntoViewIfNeeded();
  }
  await page.waitForTimeout(300);
  await page.screenshot({ path: path.join(out, 'p-choix.jpg'), type: 'jpeg', quality: 62 });
  await ctx.close();
  ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1.5, isMobile: true, hasTouch: true });
  page = await ctx.newPage();
  page.on('pageerror', (e) => erreurs.push(e.message));
  await page.goto(url); await page.waitForTimeout(600);
  for (const id of ['scenarios', 'avis3', 'compte', 'avis2', 'dit', 'essai', 'tarifs']) {
    await page.evaluate((i) => document.getElementById(i).scrollIntoView({ behavior: 'instant', block: 'start' }), id);
    await page.waitForTimeout(350);
    await page.screenshot({ path: path.join(out, 'pm-' + id + '.jpg'), type: 'jpeg', quality: 62 });
  }
  console.log('téléphone, largeur : ' + (await page.evaluate(() => document.documentElement.scrollWidth)) + ' / 390');
  await browser.close();
  console.log('Erreurs JavaScript et fichiers introuvables : ' + (erreurs.length ? erreurs.join(' ; ') : 'aucun'));
})().catch((e) => { console.error('ERREUR', e.stack || e.message); process.exit(1); });

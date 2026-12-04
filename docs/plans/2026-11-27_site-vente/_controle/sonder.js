// Les deux sondes du skill « recette-visuelle » (disposition, contraste AAA 7:1) sur chaque état de la page proposée,
// grand écran et téléphone. Le contraste est borné aux blocs ajoutés par la maquette : la page d'origine n'est pas jugée ici.
// Usage : MK_PLAYWRIGHT=… MK_CHROMIUM=… node sonder.js <dossier du chantier> <dossier des sondes> [défaut]
// Avec « défaut », deux défauts sont réinjectés : un texte gris clair dans la fenêtre et le débordement du tampon des
// tarifs. Les sondes doivent les signaler (preuve qu'elles voient rouge).
const pw = require(process.env.MK_PLAYWRIGHT);
const fs = require('fs');
const path = require('path');
const dossier = process.argv[2];
const SONDES = process.argv[3];
const DEFAUT = process.argv[4] === 'défaut' || process.argv[4] === 'defaut';
const url = (f) => 'file:' + path.join(dossier, f).replace(/\\/g, '/').replace(/^\/\/wsl\.localhost/, '//wsl.localhost');
const lire = (f) => fs.readFileSync(path.join(SONDES, f), 'utf8').replace(/export\s+/g, '');
const PAGE = process.env.MK_PAGE || 'MAQUETTE-site-vente-page.html';
const lignes = [];
let total = 0;

function borner(src, racine) {
  const a = "document.querySelectorAll('body *')", b = "document.querySelectorAll('input, textarea')";
  if (src.split(a).length !== 2 || src.split(b).length !== 2) { throw new Error('sonde de contraste : points d\'attache introuvables'); }
  return src.replace(a, 'document.querySelectorAll(' + JSON.stringify(racine + ', ' + racine + ' *') + ')')
    .replace(b, 'document.querySelectorAll(' + JSON.stringify(racine + ' input, ' + racine + ' textarea') + ')');
}
async function sonder(page, nom, racine, cellules) {
  const c = await page.evaluate(([src]) => { (0, eval)(src + '; window.__sc = sondeContraste;'); return window.__sc(7); }, [borner(lire('sonde-contraste.js'), racine)]);
  const d = await page.evaluate(([src, r, k]) => { (0, eval)(src + '; window.__sd = sondeDisposition;'); return window.__sd(r, k); }, [lire('sonde-disposition.js'), racine, cellules || '']);
  const defauts = (c.detail || []).map((x) => x.gravite + ' ' + (x.contraste === null ? '' : x.contraste) + ' (seuil ' + (x.seuil || '') + ') ' + x.ou + ' « ' + String(x.texte).slice(0, 38) + ' » ' + (x.couleur || '') + ' sur ' + (x.fond || ''));
  const uniques = [...new Set(defauts)];
  const dispo = [];
  for (const k of Object.keys(d)) {
    if (Array.isArray(d[k]) && d[k].length) { dispo.push(k + ' : ' + d[k].slice(0, 6).map((x) => JSON.stringify(x)).join(' ; ')); }
    else if (k === 'scrollHorizontalDeLaPage' && d[k]) { dispo.push('défilement horizontal de la page'); }
    else if (k === 'erreur') { dispo.push('erreur : ' + d[k]); }
  }
  total += c.defauts + dispo.length;
  lignes.push(nom + ' : contraste ' + c.defauts + ' sur ' + c.textesExamines + ' textes lus, disposition ' + dispo.length + ' sur ' + d.elementsExamines + ' éléments');
  uniques.slice(0, 14).forEach((x) => lignes.push('    ' + x));
  dispo.forEach((x) => lignes.push('    ' + x));
  return c;
}
async function ouvrir(browser, opts, suite) {
  const ctx = await browser.newContext(opts);
  const page = await ctx.newPage();
  await page.goto(url(PAGE) + (suite || ''), { waitUntil: 'load' });
  await page.waitForTimeout(900);
  return page;
}
// Amène une section à l'écran et relève, pendant ses animations d'arrivée, le plus grand débordement horizontal de la page :
// un tampon qui s'écrase en arrivant peut pousser la page de côté pendant une demi-seconde, invisible une fois posé.
async function voir(page, id, nom) {
  const pire = await page.evaluate(async (i) => {
    document.querySelector(i).scrollIntoView({ behavior: 'instant', block: 'start' });
    let max = 0;
    for (let k = 0; k < 36; k++) {
      await new Promise((r) => setTimeout(r, 80));
      max = Math.max(max, document.documentElement.scrollWidth - document.documentElement.clientWidth);
    }
    return max;
  }, id);
  if (pire > 0) { total += 1; }
  lignes.push(nom + ' : débordement horizontal passager de la page, au pire ' + pire + ' px');
  await page.waitForTimeout(400);
}

(async () => {
  const browser = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const vues = [['bureau', { viewport: { width: 1360, height: 900 }, locale: 'fr-CH' }], ['téléphone', { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-CH' }], ['petit téléphone', { viewport: { width: 320, height: 640 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-CH' }]];
  for (const [vue, opts] of vues) {
    let page = await ouvrir(browser, opts);
    await page.waitForTimeout(1500);
    await sonder(page, vue + ', bandeau de lancement', '.lancement');
    await sonder(page, vue + ', boutons du haut de page', '.hero');
    await voir(page, '#gain', vue + ', section gain');
    await sonder(page, vue + ', gain de temps', '#gain', '.regle-c');
    // Les sections propres aux scénarios de lecture, quand la page en a.
    for (const id of ['#video', '#fil', '#gestes', '#questions', '#gain', '#appel']) {
      if (await page.locator(id).count()) { await voir(page, id, vue + ', section ' + id); await sonder(page, vue + ', scénario ' + id, id, '.etape-f'); }
    }
    await voir(page, '#dicter', vue + ', section dicter');
    await sonder(page, vue + ', comment dicter', '#dicter', '.phrase, .conseils li');
    if (DEFAUT) { await page.addStyleTag({ content: '#tarifs{overflow-x:visible!important}' }); }
    await voir(page, '#tarifs', vue + ', section tarifs');
    await sonder(page, vue + ', tarifs au départ', '#tarifs', '.formule');
    await page.getByRole('button', { name: 'Au mois' }).click();
    await page.waitForTimeout(700);
    await sonder(page, vue + ', tarifs au mois', '#tarifs', '.formule');
    await page.getByRole('button', { name: 'À l\'année' }).click();
    await page.waitForTimeout(700);
    await sonder(page, vue + ', tarifs à l\'année', '#tarifs', '.formule');
    await voir(page, '#appel', vue + ', section appel');
    if (await page.locator('#form-question').count()) {
      await sonder(page, vue + ', contact : la question', '#appel', '#form-question .champ');
      await page.getByRole('button', { name: 'Réserver une démo' }).click();
      await page.waitForTimeout(300);
    }
    await sonder(page, vue + ', rendez-vous', '#appel', '.jours button, .heures button, #form-moment .champ');
    await page.locator('#jours button').nth(1).click();
    await page.locator('#heures button:not(:disabled)').nth(1).click();
    await sonder(page, vue + ', rendez-vous, jour et heure choisis', '#appel', '.jours button, .heures button');
    if (await page.getByRole('button', { name: 'Être rappelé' }).count()) {
      await page.getByRole('button', { name: 'Être rappelé' }).click();
      await page.waitForTimeout(300);
      await sonder(page, vue + ', être rappelé', '#appel', '#form-appel .champ');
    }
    await page.context().close();

    const etats = [
      ['la dictée', '?essai=dicter&temps=7', ''],
      ['le métier', '?essai=metier', '.metiers button'],
      ['l\'offre du peintre', '?essai=offre&metier=peintre', '.offre-carte .ligne'],
      ['l\'offre du sanitaire', '?essai=offre&metier=sanitaire', '.offre-carte .ligne'],
      ['l\'offre du paysagiste', '?essai=offre&metier=paysagiste', '.offre-carte .ligne'],
      ['le PDF et le courriel', '?essai=pdf&metier=peintre', ''],
      ['la limite des essais', '?essai=limite', ''],
      ['le PDF, offre envoyée, compte en un clic', '?essai=pdf&metier=macon&courriel=luc%40morel.example', ''],
      ['l\'offre, un prix tapé', '?essai=offre&metier=menuisier&prix=mien', '.offre-carte .ligne'],
      ['le PDF, offre envoyée, un prix tapé', '?essai=pdf&metier=carreleur&courriel=luc%40morel.example&prix=mien', ''],
      ['le PDF, compte créé', '?essai=pdf&metier=sanitaire&courriel=luc%40morel.example&compte=1', ''],
    ];
    for (const [nom, suite, cellules] of etats) {
      page = await ouvrir(browser, opts, suite);
      await page.waitForTimeout(nom === 'le métier' ? 2600 : 600);
      if (nom === 'l\'offre du peintre') {
        await page.getByRole('button', { name: /^Prendre/ }).click();
        await page.waitForTimeout(250);
      }
      if (DEFAUT && nom === 'la dictée') {
        await page.addStyleTag({ content: '.rec-quoi{color:#8a8f97!important}' });
      }
      await sonder(page, vue + ', fenêtre : ' + nom, '#essai', cellules);
      await page.context().close();
    }
    // Le courriel reçu : une page à part.
    {
      const ctx = await browser.newContext(opts);
      page = await ctx.newPage();
      await page.goto(url('MAQUETTE-site-vente-courriel.html') + '?metier=macon&courriel=luc%40morel.example', { waitUntil: 'load' });
      await page.waitForTimeout(700);
      if (DEFAUT) { await page.addStyleTag({ content: '.petit{color:#8a8f97!important}' }); }
      await sonder(page, vue + ', le courriel reçu', '.cadre');
      await ctx.close();
    }
    // L'écran d'attente, pris au vol après le choix du métier.
    page = await ouvrir(browser, opts, '?essai=metier');
    await page.locator('#metiers button').first().click();
    await page.waitForTimeout(1400);
    await sonder(page, vue + ', fenêtre : l\'attente', '#essai');
    await page.context().close();
  }
  await browser.close();
  console.log(lignes.join('\n'));
  console.log('\nTOTAL des défauts : ' + total);
})().catch((e) => { console.error('ERREUR', e.stack || e.message); process.exit(1); });

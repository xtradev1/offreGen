// Parcours cliqué de la maquette : onglets de la démo, réponses, récapitulatif, thème sombre, téléphone.
'use strict';
const path = require('path');
const { pathToFileURL } = require('url');
const pw = require(process.env.MK_PLAYWRIGHT);
const fichier = path.resolve(process.argv[2]);
const out = path.resolve(process.argv[3]);
(async () => {
  const nav = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  let rouge = 0;
  for (const [nom, vp] of [['pc', { width: 1440, height: 900 }], ['tel', { width: 390, height: 844 }]]) {
    const page = await nav.newPage({ viewport: vp });
    const erreurs = [];
    page.on('pageerror', e => erreurs.push(e.message));
    await page.goto(pathToFileURL(fichier).href);
    await page.waitForTimeout(500);
    for (const vue of ['auj', 'batiment', 'exterieur', 'prestations']) {
      await page.click(`.onglets button[data-vue="${vue}"]`);
      const r = await page.evaluate(() => {
        const vis = [...document.querySelectorAll('.demo [data-pour]')].filter(b => !b.hidden);
        return { titres: vis.map(b => b.querySelector('h4').textContent.trim()), noms: vis.map(b => [...b.querySelectorAll('figcaption')].map(f => f.textContent)), largeur: document.documentElement.scrollWidth };
      });
      const total = r.noms.reduce((s, l) => s + l.length, 0);
      const ok = total === 12 && r.largeur <= vp.width;
      if (!ok) rouge++;
      console.log(`${ok ? 'ok   ' : 'ÉCHEC'} ${nom} ${vue} : ${total} modèles · ${r.titres.join(' | ')} · ${r.noms.map(l => l.join(', ')).join(' || ')}`);
      await page.locator('.demo').screenshot({ path: path.join(out, `demo-${nom}-${vue}.png`) });
    }
    // Une réponse et un commentaire, puis le récapitulatif.
    await page.locator('.reponse[data-decision="m-forfait"] button', { hasText: 'Garder' }).click();
    await page.locator('.reponse[data-decision="m-forfait"] textarea').fill('essai du parcours');
    await page.locator('.reponse[data-decision="tri-technique"] button', { hasText: 'Commun' }).click();
    const recap = await page.inputValue('#texte-recap');
    const lignes = recap.split('\n');
    const vu = lignes.filter(l => /Forfait|Technique/.test(l));
    const okR = vu.some(l => l.includes('Forfait : Garder · essai du parcours')) && vu.some(l => l.includes('Technique (proposé : Bâtiment) : Commun'));
    if (!okR) rouge++;
    console.log(`${okR ? 'ok   ' : 'ÉCHEC'} ${nom} récapitulatif : ${lignes.length} lignes · ${vu.join(' // ')}`);
    await page.evaluate(() => localStorage.clear());
    await page.reload();
    await page.waitForTimeout(400);
    await page.screenshot({ path: path.join(out, `page-${nom}.png`), fullPage: true });
    if (nom === 'pc') {
      await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark'));
      await page.locator('#prestations + p + .planche .modele').first().screenshot({ path: path.join(out, 'carte-sombre.png') });
      await page.locator('#questions + .carte + .carte + .carte').screenshot({ path: path.join(out, 'q3-sombre.png') });
    }
    if (erreurs.length) { rouge++; console.log('ÉCHEC erreurs JS : ' + erreurs.join(' ; ')); } else console.log(`ok    ${nom} : aucune erreur JS`);
    await page.close();
  }
  await nav.close();
  process.exit(rouge ? 1 : 0);
})();

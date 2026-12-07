// Joue MAQUETTE-parcours-commercial.html comme Xavier : dans chaque écran, toucher le geste attendu (ou « Écran
// suivant » quand il n'y en a pas), vérifier qu'on arrive au suivant, compter les textes corrigés, relever les erreurs.
// Usage : node vrai-jouer.js <page> <dossier des captures>
const pw = require(process.env.MK_PLAYWRIGHT);
const path = require('path');
const [page, sortie] = process.argv.slice(2);
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const erreurs = [], constats = [];
  for (const [nom, vue] of [['bureau', { width: 1440, height: 1000 }], ['tel', { width: 390, height: 844 }]]) {
    const p = await b.newPage({ viewport: vue });
    p.on('pageerror', e => erreurs.push(nom + ' : ' + e.message));
    p.on('console', m => { if (m.type() === 'error' && !/favicon/.test(m.text())) erreurs.push(nom + ' console : ' + m.text()); });
    p.on('requestfailed', r => { if (!/ABORTED/.test((r.failure() || {}).errorText || '')) erreurs.push(nom + ' fichier manquant : ' + r.url().replace(/^.*MAQUETTE-parcours-commercial-app\//, '')); });
    await p.goto('file:' + page.replace(/\\/g, '/'));
    const P = await p.evaluate(() => { const s = [...document.scripts].map(x => x.textContent).find(t => t.includes('var P = ')); return JSON.parse(s.match(/var P = (\[.*?\]), ACTES/s)[1]); });
    const ecran = () => p.evaluate(() => (document.querySelector('#ecran').src.match(/ecrans\/([^.#]+)\.html/) || [])[1]);
    let tx = 0;
    for (let i = 0; i < P.length; i++) {
      for (let k = 0; k < 20 && (await ecran()) !== P[i].id; k++) await p.waitForTimeout(200);
      if ((await ecran()) !== P[i].id) { constats.push(`${nom} : attendu ${P[i].id}, vu ${await ecran()}`); break; }
      const f = p.frameLocator('#ecran');
      await p.waitForTimeout(700);
      const fr = p.frames().find(x => x.url().includes('/ecrans/' + P[i].id + '.html'));
      const info = await fr.evaluate(() => ({ clic: (window.ECRAN || {}).clic, auto: (window.ECRAN || {}).auto, tx: document.querySelectorAll('.mq-tx').length, large: document.documentElement.scrollWidth }));
      tx += info.tx;
      if (info.large > 391) constats.push(`${nom} ${P[i].id} : débordement ${info.large}px`);
      if (nom === 'bureau') await p.locator('.tel').screenshot({ path: path.join(sortie, P[i].id + '.png') });
      if (i === P.length - 1) break;
      if (info.auto) continue;
      if (info.clic) {
        const c = f.locator(info.clic).first();
        if (await c.count() === 0) { constats.push(`${nom} ${P[i].id} : cible introuvable ${info.clic}`); await p.click('#b-suivant'); continue; }
        await c.scrollIntoViewIfNeeded().catch(() => {});
        await c.click({ force: true });
      } else await p.click('#b-suivant');
    }
    constats.push(`${nom} : ${tx} textes corrigés posés sur le parcours`);
    // Un bouton hors parcours ne fait rien d'autre que montrer la cible ; la bascule remet les anciens textes.
    await p.click('#actes button[data-acte="2"]'); await p.waitForTimeout(900);
    const fr2 = p.frames().find(x => x.url().includes('/ecrans/p1.html'));
    await fr2.locator('a', { hasText: 'Vos questions' }).first().click({ force: true }); await p.waitForTimeout(400);
    constats.push(`${nom} : bouton hors parcours, écran ${await ecran()} (p1 attendu)`);
    await p.click('.bascule button[data-textes="avant"]'); await p.waitForTimeout(2000);
    const fr3 = p.frames().find(x => x.url().includes('/ecrans/p1.html'));
    constats.push(`${nom} : anciens textes ${await fr3.locator('.mq-tx.mq-avant').count()}`);
    if (nom === 'bureau') await p.screenshot({ path: path.join(sortie, 'page-avant.png') });
    await p.click('.bascule button[data-textes="apres"]');
    const large = await p.evaluate(() => document.documentElement.scrollWidth); constats.push(`${nom} : largeur de la page ${large}`);
    await p.close();
  }
  await b.close();
  console.log(constats.join('\n')); console.log('erreurs :', erreurs.length ? '\n' + erreurs.join('\n') : 'aucune');
})();

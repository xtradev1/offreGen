// Parcours au doigt de la page d'avis, sur iPhone (WebKit) et Chromium à 390 px, puis PC.
'use strict';
const path = require('path');
const { pathToFileURL } = require('url');
const pw = require(process.env.MK_PLAYWRIGHT);
const url = pathToFileURL(path.resolve(__dirname, 'out/index.html')).href;
const out = path.resolve(__dirname, 'cap');
require('fs').mkdirSync(out, { recursive: true });
(async () => {
  let rouge = 0;
  const cas = [['iphone', 'webkit', pw.devices['iPhone 13']], ['tel', 'chromium', { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true }], ['pc', 'chromium', { viewport: { width: 1280, height: 860 } }]];
  for (const [nom, moteur, opts] of cas) {
    const nav = await pw[moteur].launch(moteur === 'chromium' ? { executablePath: process.env.MK_CHROMIUM } : {});
    const ctx = await nav.newContext(opts);
    const page = await ctx.newPage();
    const err = [];
    page.on('pageerror', e => err.push(e.message));
    await page.goto(url);
    await page.waitForTimeout(400);
    await page.screenshot({ path: path.join(out, nom + '-1-arrivee.png') });
    await page.locator('.metiers button[data-act="prestations"]').click();
    await page.waitForTimeout(900);
    const imgs = await page.evaluate(async () => { const l = [...document.images].filter(i => i.closest('.feuille')); for (const i of l) { i.loading = 'eager'; if (!i.complete) await new Promise(r => { i.onload = i.onerror = r; }); } return { n: l.length, ok: l.filter(i => i.naturalWidth > 0).length }; });
    await page.screenshot({ path: path.join(out, nom + '-2-prestations.png') });
    // Avis sur la première feuille et la troisième, un mot.
    await page.locator('#r-metier .feuille').nth(0).locator('[data-avis]').nth(0).click();
    await page.locator('#r-metier .feuille').nth(0).locator('[data-note]').fill('Clair pour mes clients');
    if (nom !== 'pc') { await page.locator('.nav[data-pour="r-metier"] button[data-dir="1"]').click(); await page.waitForTimeout(700); }
    const vu = await page.evaluate(() => { const r = document.getElementById('r-metier'); return { scrollLeft: Math.round(r.scrollLeft), largeur: document.documentElement.scrollWidth, ecran: innerWidth }; });
    await page.screenshot({ path: path.join(out, nom + '-3-glisse.png') });
    await page.locator('#r-metier .feuille').nth(1).locator('[data-avis]').nth(2).click();
    // Feuille en grand puis fermer.
    await page.locator('#r-metier .feuille').nth(1).locator('.papier').click();
    await page.waitForTimeout(500);
    const grand = await page.evaluate(() => ({ ouvert: !document.getElementById('grand').hidden, titre: document.getElementById('g-titre').textContent, w: Math.round(document.getElementById('g-img').getBoundingClientRect().width) }));
    await page.screenshot({ path: path.join(out, nom + '-4-grand.png') });
    await page.locator('#g-zoom').click(); await page.waitForTimeout(300);
    const gros = Math.round(await page.evaluate(() => document.getElementById('g-img').getBoundingClientRect().width));
    await page.screenshot({ path: path.join(out, nom + '-4b-agrandi.png') });
    console.log('   agrandi : ' + gros + ' px');
    await page.locator('#g-fermer').click();
    // Fin : choix, manque, envoi sans compte.
    await page.selectOption('#choix', 'etapes');
    await page.fill('#manque', 'Les options');
    await page.locator('.envoyer').click();
    await page.waitForTimeout(500);
    const txt = (await page.locator('#retour textarea').inputValue()).split(String.fromCharCode(160)).join(' ');
    await page.locator('#retour').scrollIntoViewIfNeeded();
    await page.screenshot({ path: path.join(out, nom + '-5-envoi.png') });
    // Rechargement : le brouillon revient.
    await page.reload(); await page.waitForTimeout(500);
    const garde = await page.evaluate(() => ({ act: document.querySelector('.metiers [aria-pressed=true]')?.dataset.act, presse: document.querySelectorAll('.avis [aria-pressed=true]').length, choix: document.getElementById('choix').value }));
    const ok = imgs.n === 12 && imgs.ok === 12 && vu.largeur <= vu.ecran && grand.ouvert && grand.w <= vu.ecran && txt.includes('Proposition : Je l') && txt.includes('Je prendrais : Étapes') && garde.presse === 2 && garde.choix === 'etapes' && !err.length && (nom === 'pc' || vu.scrollLeft > 100);
    if (!ok) rouge++;
    console.log(`${ok ? 'OK   ' : 'ÉCHEC'} ${nom} : images ${imgs.ok}/${imgs.n} · largeur ${vu.largeur}/${vu.ecran} · glissé ${vu.scrollLeft} px · en grand ${grand.ouvert} « ${grand.titre} » ${grand.w} px · rechargé ${JSON.stringify(garde)} · erreurs JS ${err.length}`);
    console.log('   texte : ' + txt.replace(/\n/g, ' | '));
    // Thème sombre sur PC.
    if (nom === 'pc') { await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark')); await page.waitForTimeout(200); await page.screenshot({ path: path.join(out, 'pc-6-sombre.png') }); }
    await nav.close();
  }
  process.exit(rouge ? 1 : 0);
})();

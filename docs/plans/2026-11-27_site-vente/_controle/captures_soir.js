// Captures de la planche du 30 novembre au soir : trois calculettes, tarifs « comme fonio » et simples,
// N3 (arrivée sur l'offre), N4 (PDF agrandi), contact, Suisse, « Ce que Dicta fait pour vous ».
// Usage : MK_PLAYWRIGHT=… MK_CHROMIUM=… node _controle/captures_soir.js <dossier du chantier>
const pw = require(process.env.MK_PLAYWRIGHT);
const path = require('path');
const dossier = process.argv[2];
const img = path.join(dossier, 'MAQUETTE-site-vente-img');
const url = (f) => 'file:' + path.join(dossier, f).replace(/\\/g, '/');
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const erreurs = [];
  const vues = { bureau: { viewport: { width: 1280, height: 900 } }, tel: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } };
  const section = async (page, f, sel, nom) => {
    await page.goto(url(f)); await page.waitForTimeout(700);
    await page.evaluate((s) => document.querySelector(s).scrollIntoView({ block: 'start' }), sel);
    await page.waitForTimeout(1300);
    await page.locator(sel).screenshot({ path: path.join(img, nom + '.jpg'), type: 'jpeg', quality: 72 });
  };
  for (const [v, opts] of Object.entries(vues)) {
    const ctx = await b.newContext(opts); const p = await ctx.newPage();
    p.on('pageerror', (e) => erreurs.push(e.message));
    const pre = v === 'tel' ? 'm-' : '';
    for (const [n, f] of [['1', 'MAQUETTE-site-vente-a.html'], ['2', 'MAQUETTE-site-vente-a2.html'], ['3', 'MAQUETTE-site-vente-a3.html']]) {
      await section(p, f, '#gain', pre + 'soir-compte' + n);
    }
    await section(p, 'MAQUETTE-site-vente-a.html', '#tarifs', pre + 'soir-tarifs-fonio');
    await section(p, 'MAQUETTE-site-vente-a.html?tarifs=simple', '#tarifs', pre + 'soir-tarifs-simple');
    await section(p, 'MAQUETTE-site-vente-a.html', '#video', pre + 'dec-video');
    await section(p, 'MAQUETTE-site-vente-a.html', '#fil', pre + 'dec-fil');
    await section(p, 'MAQUETTE-site-vente-a.html', '#suisse', pre + 'soir-suisse');
    await section(p, 'MAQUETTE-site-vente-a.html', '#appel', pre + 'soir-contact');
    await ctx.close();
  }
  // N3 et N4, sur téléphone : l'arrivée sur l'offre du menuisier, puis le PDF agrandi.
  const ctx = await b.newContext(vues.tel); const p = await ctx.newPage();
  p.on('pageerror', (e) => erreurs.push(e.message));
  await p.goto(url('MAQUETTE-site-vente-a.html')); await p.waitForTimeout(800);
  await p.locator('.essai-direct [data-essai]').tap(); await p.waitForTimeout(2500);
  await p.locator('#rec-fin').tap(); await p.waitForTimeout(800);
  await p.locator('#metiers button', { hasText: 'Menuisier' }).first().tap(); await p.waitForTimeout(4500);
  const m = await p.evaluate(() => {
    const btn = [...document.querySelectorAll('dialog[open] .choix-prix .okbtn')].find((x) => x.offsetParent);
    const pied = document.querySelector('.essai-pied').getBoundingClientRect();
    return btn ? 'Prendre : haut ' + Math.round(btn.getBoundingClientRect().top) + ', bas ' + Math.round(btn.getBoundingClientRect().bottom) + ' ; pied : haut ' + Math.round(pied.top) : 'pas de bouton Prendre';
  });
  console.log('N3 à l\'arrivée : ' + m);
  await p.screenshot({ path: path.join(img, 'm-soir-n3.jpg'), type: 'jpeg', quality: 72 });
  await p.locator('.vers-pdf').tap(); await p.waitForTimeout(1500);
  await p.locator('#vis-page').tap(); await p.waitForTimeout(900);
  console.log('N4 : défilé de ' + await p.evaluate(() => document.getElementById('vis-page').scrollLeft) + ' px vers les prix');
  await p.screenshot({ path: path.join(img, 'm-soir-n4.jpg'), type: 'jpeg', quality: 72 });
  // Contact : une question envoyée.
  await p.goto(url('MAQUETTE-site-vente-a.html')); await p.waitForTimeout(700);
  await p.locator('#form-question [name=courriel]').fill('marc@exemple.ch');
  await p.locator('#form-question [name=question]').fill('Est-ce que Dicta marche sans réseau ?');
  await p.locator('#form-question button[type=submit]').tap(); await p.waitForTimeout(500);
  console.log('Contact : ' + await p.locator('#rdv-ok').innerText());
  await p.locator('#appel').screenshot({ path: path.join(img, 'm-soir-contact-envoye.jpg'), type: 'jpeg', quality: 72 });
  await ctx.close();
  await b.close();
  console.log('Erreurs JavaScript : ' + (erreurs.length ? erreurs.join(' ; ') : 'aucune'));
})();

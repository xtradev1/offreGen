// Vérifie deux constats des artisans : « Prendre » caché sous le bandeau du total, PDF agrandi coupé à droite.
const pw = require(process.env.MK_PLAYWRIGHT);
const path = require('path');
(async () => {
  const out = process.argv[3];
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const p = await (await b.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true })).newPage();
  await p.goto('file:' + process.argv[2] + '/MAQUETTE-site-vente-a.html'); await p.waitForTimeout(800);
  await p.locator('button:visible', { hasText: 'Dicter ma première offre' }).first().tap(); await p.waitForTimeout(2500);
  await p.locator('#rec-fin').tap(); await p.waitForTimeout(800);
  await p.locator('#metiers button', { hasText: 'Menuisier' }).first().tap(); await p.waitForTimeout(4500);
  const mesure = () => p.evaluate(() => {
    const btn = [...document.querySelectorAll('dialog[open] button')].find((x) => /^Prendre/.test(x.textContent.trim()) && x.offsetParent);
    const pied = document.querySelector('.essai-pied').getBoundingClientRect();
    const corps = document.querySelector('.essai-corps');
    if (!btn) return 'aucun bouton Prendre visible';
    const r = btn.getBoundingClientRect();
    return 'Prendre : haut ' + Math.round(r.top) + ', bas ' + Math.round(r.bottom) + ' ; pied : haut ' + Math.round(pied.top) + ' ; corps défilé de ' + corps.scrollTop + ' sur ' + (corps.scrollHeight - corps.clientHeight) + ' possibles';
  });
  console.log('avant défilement : ' + await mesure());
  await p.evaluate(() => { const c = document.querySelector('.essai-corps'); c.scrollTop = c.scrollHeight; });
  await p.waitForTimeout(500);
  console.log('corps défilé au bout : ' + await mesure());
  await p.screenshot({ path: path.join(out, 'v-bout.jpg'), type: 'jpeg', quality: 70 });
  // Un vrai doigt : glisser vers le haut dans le corps de la fenêtre.
  await p.evaluate(() => { document.querySelector('.essai-corps').scrollTop = 0; });
  const box = await p.locator('.essai-corps').boundingBox();
  await p.mouse.move(box.x + 200, box.y + 500); await p.mouse.wheel(0, 600); await p.waitForTimeout(500);
  console.log('après la molette dans le corps : ' + await mesure());
  await p.locator('.vers-pdf').tap(); await p.waitForTimeout(1500);
  await p.locator('#vis-page').tap(); await p.waitForTimeout(900);
  const z = await p.evaluate(() => {
    const img = document.getElementById('pdf-img'), r = img.getBoundingClientRect(), v = document.getElementById('vis-page').getBoundingClientRect();
    return 'image : gauche ' + Math.round(r.left) + ', droite ' + Math.round(r.right) + ', largeur ' + Math.round(r.width) + ' ; cadre : ' + Math.round(v.left) + ' à ' + Math.round(v.right) + ' ; classe ' + document.getElementById('vis-page').className;
  });
  console.log('PDF agrandi : ' + z);
  await p.screenshot({ path: path.join(out, 'v-pdf-agrandi.jpg'), type: 'jpeg', quality: 70 });
  await b.close();
})();

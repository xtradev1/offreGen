// Pages A et B entières sur téléphone (390 px), plus la section « Ce que Dicta fait pour vous » de la page actuelle.
// usage : node capturer_pages.js <dossier du chantier> <dossier de sortie>
const pw = require(process.env.MK_PLAYWRIGHT);
const path = require('path');
const fs = require('fs');
const [dossier, sortie] = process.argv.slice(2);
const url = (f) => 'file:' + path.join(dossier, f).replace(/\\/g, '/');

async function entiere(page, f, nom) {
  await page.goto(url(f));
  await page.waitForTimeout(800);
  const h = await page.evaluate(() => document.documentElement.scrollHeight);
  for (let y = 0; y < h; y += 500) { await page.evaluate((v) => window.scrollTo(0, v), y); await page.waitForTimeout(120); }
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.waitForTimeout(600);
  await page.screenshot({ path: path.join(sortie, nom + '-entiere.png'), fullPage: true });
  return h;
}

(async () => {
  fs.mkdirSync(sortie, { recursive: true });
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
  const page = await ctx.newPage();
  console.log('A : ' + await entiere(page, 'MAQUETTE-site-vente-a.html', 'A'));
  console.log('B : ' + await entiere(page, 'MAQUETTE-site-vente-b.html', 'B'));
  await page.goto(url('MAQUETTE-site-vente-page.html'));
  await page.waitForTimeout(800);
  const s = page.locator('#produit');
  await s.scrollIntoViewIfNeeded(); await page.waitForTimeout(900);
  await s.screenshot({ path: path.join(sortie, 'S4-produit.png') });
  console.log('produit ok');
  await b.close();
})();

// Section « Ce que Dicta fait pour vous », capturée une fois les compteurs arrivés au bout.
const pw = require(process.env.MK_PLAYWRIGHT);
const path = require('path');
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const p = await (await b.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true })).newPage();
  await p.goto('file:' + process.argv[2] + '/MAQUETTE-site-vente-page.html');
  await p.waitForTimeout(800);
  const s = p.locator('#produit');
  await s.scrollIntoViewIfNeeded();
  for (let i = 0; i < 8; i++) { await p.mouse.wheel(0, 300); await p.waitForTimeout(400); }
  await s.scrollIntoViewIfNeeded();
  await p.waitForTimeout(3000);
  console.log('compteurs : ' + (await p.locator('#produit [data-compte]').allInnerTexts()).join(' | '));
  await s.screenshot({ path: path.join(process.argv[3], 'S4-produit.png') });
  await b.close();
})();

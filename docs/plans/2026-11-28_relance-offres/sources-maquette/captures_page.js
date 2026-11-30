// Tire de la démo v4 les quatre écrans que montre la page de présentation (JPEG, 720 px de large).
// Usage : node captures_page.js <MAQUETTE-relances-v4.html> <dossier de sortie>
const pw = require(process.env.MK_PLAYWRIGHT);
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const p = await b.newPage({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('file:' + process.argv[2]);
  const tel = p.locator('.essai3 [data-banc="1"]');
  const photo = async (nom) => { await tel.screenshot({ path: process.argv[3] + '/' + nom + '.jpg', type: 'jpeg', quality: 82 }); console.log(nom); };
  await tel.scrollIntoViewIfNeeded();
  await p.evaluate(() => window.scrollBy(0, -120));
  await photo('liste');
  await tel.locator('[data-a="ouvrir"][data-id="1"]').click();
  await tel.locator('.inter [data-x="suivi"]').click();
  await photo('suivi');
  await tel.locator('[data-a="relancer"]').click();
  await photo('relance');
  await tel.locator('[data-a="fermer"]').first().click({ position: { x: 10, y: 10 } });
  await tel.locator('.nav [data-a="liste"]').click();
  await tel.locator('.apercu').click();
  await photo('chiffres');
  await b.close();
})();

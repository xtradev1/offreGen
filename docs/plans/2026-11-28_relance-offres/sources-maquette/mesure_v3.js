// Mesure, par approche, où commence la première ligne de l'offre et quelle hauteur de lignes reste visible.
const pw = require(process.env.MK_PLAYWRIGHT);
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
  await p.goto('file:' + process.argv[2]);
  const mes = async (tel, id) => {
    await tel.locator('[data-a="ouvrir"][data-id="' + id + '"]').click();
    const r = await tel.evaluate(e => { const t = e.getBoundingClientRect().top, y = Math.round(e.querySelector('.lg').getBoundingClientRect().top - t), c = e.querySelector('.corps').getBoundingClientRect(); return [y, Math.round(c.bottom - t)]; });
    await tel.locator('.nav [data-a="liste"]').click();
    return 'première ligne à ' + r[0] + ' px, lignes visibles sur ' + Math.max(0, r[1] - r[0]) + ' px';
  };
  const neuf = p.locator('.essai3 [data-banc="1"]'), vieux = p.locator('.essai3 [data-banc="2"]');
  console.log('aujourd\'hui, offre à relancer :', await mes(vieux, 1));
  console.log('aujourd\'hui, offre calme      :', await mes(vieux, 4));
  for (const v of ['A', 'B', 'C']) {
    await p.locator('[data-var-choix="' + v + '"]').click();
    console.log(v + ', offre à relancer :', await mes(neuf, 1));
    console.log(v + ', offre calme      :', await mes(neuf, 4));
  }
  await b.close();
})();

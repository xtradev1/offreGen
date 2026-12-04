const pw = require(process.env.MK_PLAYWRIGHT);
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
  await p.goto('file:' + process.argv[2]);
  for (const [nom, sel] of [['aujourd\'hui', '.essai3 [data-banc="2"]'], ['avec le suivi', '.essai3 [data-banc="1"]']]) {
    const y = await p.locator(sel).evaluate(e => Math.round(e.querySelector('.ocard').getBoundingClientRect().top - e.getBoundingClientRect().top));
    console.log('liste, ' + nom + ' : première carte à', y, 'px');
  }
  await b.close();
})();

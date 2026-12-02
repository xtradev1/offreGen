// Photographie chaque écran au téléphone (390 px) et au PC (1280 px, réduit ensuite), servi par http.server.
const pw = require(process.env.MK_PLAYWRIGHT);
const fs = require('fs');
const path = require('path');
const base = 'http://127.0.0.1:8770/ecrans/';
const sortie = path.join(__dirname, 'img-brut');
fs.mkdirSync(sortie, { recursive: true });
const ecrans = fs.readdirSync(path.join(__dirname, 'ecrans')).filter(f => f.endsWith('.html')).map(f => f.slice(0, -5));
const pc = new Set(['e5-securite', 'e6-fiche-membre', 'e9-interrupteur-coupe', 'e10-courriel']);
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  for (const [format, vue, dsf] of [['tel', { width: 390, height: 844 }, 2], ['pc', { width: 1280, height: 800 }, 1]]) {
    const ctx = await b.newContext({ viewport: vue, deviceScaleFactor: dsf, colorScheme: 'light' });
    const p = await ctx.newPage();
    const erreurs = [];
    p.on('console', m => { if (m.type() === 'error') erreurs.push(m.text()); });
    p.on('requestfailed', r => erreurs.push('échec ' + r.url()));
    for (const e of ecrans) {
      if (format === 'pc' && !pc.has(e)) continue;
      await p.goto(base + e + '.html');
      await p.waitForLoadState('networkidle');
      const deborde = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      await p.screenshot({ path: path.join(sortie, `${e}-${format}.png`), fullPage: format === 'tel' });
      console.log(format, e, 'débordement', deborde);
    }
    if (erreurs.length) console.log('ERREURS', format, erreurs.join('\n'));
    await ctx.close();
  }
  await b.close();
})();

// Scénarios de lecture : captures des sections, calculette jouée au clic, liens du menu, essai ouvert, erreurs.
// Usage : MK_PLAYWRIGHT=… MK_CHROMIUM=… node scenarios.js <dossier du chantier>
const pw = require(process.env.MK_PLAYWRIGHT);
const path = require('path');
const dossier = process.argv[2];
const img = path.join(dossier, 'MAQUETTE-site-vente-img');
const url = (f) => 'file:' + path.join(dossier, f).replace(/\\/g, '/');
const VUES = { bureau: { viewport: { width: 1360, height: 900 }, deviceScaleFactor: 0.8, locale: 'fr-CH' }, tel: { viewport: { width: 390, height: 844 }, deviceScaleFactor: 1.5, isMobile: true, hasTouch: true, locale: 'fr-CH' } };
const SC = { a: ['video', 'fil', 'gain', 'suisse', 'tarifs', 'questions', 'appel'], b: ['gain', 'gestes', 'tarifs', 'questions'] };
const erreurs = [];
const texte = async (p, s) => (await p.locator(s).innerText()).replace(/\s+/g, ' ').trim();

(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  for (const [sc, sections] of Object.entries(SC)) {
    const fichier = 'MAQUETTE-site-vente-' + sc + '.html';
    for (const [nom, opts] of Object.entries(VUES)) {
      const c = await b.newContext(opts);
      const p = await c.newPage();
      p.on('pageerror', (e) => erreurs.push(fichier + ' ' + nom + ' : ' + e.message));
      p.on('requestfailed', (r) => erreurs.push(fichier + ' introuvable : ' + r.url().split('/').pop()));
      await p.goto(url(fichier), { waitUntil: 'load' });
      await p.waitForTimeout(900);
      const pre = (nom === 'tel' ? 'm-' : '') + 'sc' + sc;
      await p.screenshot({ path: path.join(img, pre + '-haut.jpg'), type: 'jpeg', quality: 70 });
      await p.addStyleTag({ content: '.bande{position:static!important}.pouce{display:none!important}' });
      // L'ordre de lecture : les sections de la page, de haut en bas.
      const ordre = await p.evaluate(() => [...document.querySelectorAll('main section, body > section, section')].filter((s) => s.offsetParent !== null && s.id).map((s) => s.id));
      console.log(fichier + ', ' + nom + ' : ordre ' + [...new Set(ordre)].join(' > '));
      for (const id of sections) {
        await p.evaluate((i) => document.getElementById(i).scrollIntoView({ behavior: 'instant', block: 'start' }), id);
        await p.waitForTimeout(1500);
        const h = await p.locator('#' + id).evaluate((x) => x.getBoundingClientRect().height);
        await p.locator('#' + id).screenshot({ path: path.join(img, pre + '-' + id + '.jpg'), type: 'jpeg', quality: 70 });
        console.log('   section ' + id + ' : ' + Math.round(h) + ' px de haut');
      }
      // Les propositions de calculette affichent leurs propres sorties (data-v-out) ; l'ancienne, ses identifiants.
      const lu = async (k, ancien) => (await p.locator('[data-v-out="' + k + '"]').count()) ? texte(p, '[data-v-out="' + k + '"] >> nth=0') : texte(p, ancien);
      if (nom === 'bureau') {
        const avant = await lu('abo-min-long', '.compte-face') + ' | ' + await lu('recup', '#c-recup') + ' | ' + await lu('an-off', '#c-an');
        await p.locator('[data-c="montant"][data-pas="250"]').click();
        await p.locator('[data-c="sans"][data-pas="1"]').click();
        await p.locator('[data-c="rappel"][data-pas="1"]').click();
        await p.locator('[data-c="offres"][data-pas="-5"]').click();
        await p.waitForTimeout(300);
        console.log('   calculette : départ ' + avant + ' ; après montant +250, sans +1, rappel +1, offres -5 : montant « ' + await texte(p, '#c-montant') + ' », sans « ' + await texte(p, '#c-sans') + ' », rappel « ' + await texte(p, '#c-rappel') + ' », temps « ' + await lu('heures', '#c-heures') + ' / ' + await lu('temps-fr', '#c-francs') + ' », gagné « ' + await lu('recup', '#c-recup') + ' », par an « ' + await lu('an-off', '#c-an') + ' »');
        for (let k = 0; k < 4; k++) { await p.locator('[data-c="rappel"][data-pas="-1"]').click(); }
        console.log('   rappel ramené à 0 : « ' + await texte(p, '#c-rappel') + ' », gagné « ' + await lu('recup', '#c-recup') + ' », par an « ' + await lu('an-off', '#c-an') + ' »');
        const liens = await p.locator('.bande nav a').evaluateAll((l) => l.map((a) => a.textContent + ' -> ' + (document.querySelector(a.getAttribute('href')) && document.querySelector(a.getAttribute('href')).offsetParent !== null ? 'visible' : 'CIBLE ABSENTE OU CACHÉE')));
        console.log('   menu : ' + liens.join(' ; '));
        await p.evaluate(() => window.scrollTo(0, 0));
        await p.locator('.essai-direct [data-essai]').click();
        await p.waitForTimeout(1500);
        console.log('   essai : fenêtre ' + (await p.locator('#essai').evaluate((d) => d.open)) + ', écran ' + await p.locator('#essai').getAttribute('data-s'));
      }
      console.log('   débordement horizontal : ' + await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth));
      await c.close();
    }
  }
  await b.close();
  console.log('Erreurs JavaScript et fichiers introuvables : ' + (erreurs.length ? erreurs.join(' ; ') : 'aucun'));
})().catch((e) => { console.error('ERREUR', e.stack || e.message); process.exit(1); });

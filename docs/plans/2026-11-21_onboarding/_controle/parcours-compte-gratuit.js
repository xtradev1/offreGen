// Parcours de bout en bout de MAQUETTE-parcours-compte-gratuit.html (deuxième version, 2026-11-30) : chaque écran est
// atteint par les gestes d'un utilisateur, les écrans clés sont capturés, les erreurs JS et les débordements relevés.
// Usage : node parcours-compte-gratuit.js <dossier des captures>   (MK_PLAYWRIGHT et MK_CHROMIUM posés)
const pw = require(process.env.MK_PLAYWRIGHT);
const dir = process.argv[2];
const PAGE = 'file://wsl.localhost/Ubuntu/home/xavie/offreGen-onboarding/docs/plans/2026-11-21_onboarding/MAQUETTE-parcours-compte-gratuit.html';
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const erreurs = [], vus = [];
  for (const [nom, large] of [['bureau', 1280], ['tel', 390]]) {
    const p = await (await b.newContext({ viewport: { width: large, height: 900 } })).newPage();
    p.on('pageerror', e => erreurs.push(nom + ' ' + e));
    p.on('console', m => { if (m.type() === 'error') { erreurs.push(nom + ' console ' + m.text()); } });
    await p.goto(PAGE); await p.waitForTimeout(400);
    const tel = p.locator('#tel');
    const ici = async () => p.evaluate(() => document.querySelector('.ec:not([hidden])').getAttribute('data-id'));
    const prise = async cle => { await tel.scrollIntoViewIfNeeded(); await p.waitForTimeout(120); await tel.screenshot({ path: `${dir}/${nom}-${cle}.png` }); };
    const verifier = async (geste, attendu) => {
      await p.waitForTimeout(120);
      const id = await ici(); if (attendu && id !== attendu) { erreurs.push(`${nom} : après ${geste}, écran ${id} au lieu de ${attendu}`); }
      vus.push(id);
    };
    const toucher = async (sel, attendu) => { await p.locator('.ec:not([hidden]) ' + sel).first().click(); await verifier(sel, attendu); };
    const cote = async (sel, attendu) => { await p.locator('.cote ' + sel).first().click(); await verifier(sel, attendu); };
    // Acte 1 : la liste du compte gratuit est vide, sans offre d'exemple.
    await toucher('[data-go="c2"]', 'c2'); await prise('c2');
    await toucher('[data-go="k1"]', 'k1'); await prise('k1');
    await toucher('[data-go="k2"]', 'k2'); await prise('k2');
    const exemples = await p.locator('.ec:not([hidden]) .offre').count();
    await toucher('.micro', 'k3'); await p.waitForTimeout(1200);
    await toucher('[data-go="k4"]', 'k4'); await p.waitForTimeout(3200);
    if (await ici() !== 'k5') { erreurs.push(nom + ' : l\'attente ne mène pas à l\'offre'); } vus.push(await ici()); await prise('k5');
    await toucher('[data-go="k6"]', 'k6'); await prise('k6');
    // Acte 2 : le courriel avec l'offre, le mot de passe, la mise en route par le registre.
    await toucher('[data-go="m1"]', 'm1'); await prise('m1');
    await toucher('[data-go="m2"]', 'm2'); await p.fill('#m-mdp', 'une phrase facile'); await prise('m2');
    await toucher('[data-go="o1"]', 'o1'); await prise('o1');
    await toucher('[data-go="e1"]', 'e1');
    const voix = await p.locator('.ec:not([hidden]) .voies button').allInnerTexts();
    await p.fill('#e-cherche', 'mor'); await p.waitForTimeout(100); await prise('e1');
    await toucher('#e-choisir', 'e1b'); await prise('e1b');
    await toucher('[data-go="e2"]', 'e2'); await p.fill('#e-tel', '079 555 01 23');
    await p.click('#e-tva [data-v="oui"]'); await prise('e2');
    await toucher('[data-go="e3"]', 'e3');
    await toucher('[data-logo="1"]', 'e4'); await prise('e4');
    const entete = await p.locator('.entete-offre').innerText();
    await toucher('[data-go="h1"]', 'h1'); await prise('h1');
    // Les autres écrans : le courriel sans offre, puis le lien expiré.
    await cote('[data-go="m1b"]', 'm1b'); await prise('m1b');
    await toucher('[data-go="m2b"]', 'm2b');
    await toucher('[data-go="v1"]', 'v1'); await prise('v1');
    await toucher('[data-go="m1"]', 'm1');
    await toucher('[data-go="m2x"]', 'm2x'); await prise('m2x');
    await toucher('[data-go="m1"]', 'm1');
    // La voie du clavier, sans le registre.
    await toucher('[data-go="m2"]', 'm2'); await toucher('[data-go="o1"]', 'o1'); await toucher('[data-go="e1"]', 'e1');
    await toucher('#e-taper', 'e1b'); const source = await p.locator('#e-source').innerText();
    // Acte 3 : la fenêtre de la dernière offre, les formules, le code.
    await cote('[data-acte-btn="3"]', 'd5'); await prise('d5');
    await toucher('.feuille [data-go="h2"]', 'h2'); await prise('h2');
    await toucher('.micro', 'f1'); await prise('f1-haut');
    await p.click('.rythme [data-rythme="an"]'); const ctaAn = await p.locator('#cta-bas').innerText();
    await p.click('.rythme [data-rythme="mois"]');
    await p.click('#code-ouvrir'); await p.fill('#code-saisi', 'rien'); await p.click('#code-appliquer');
    const refus = await p.locator('#code-non').isVisible();
    await p.fill('#code-saisi', 'foire26'); await p.click('#code-appliquer'); await p.waitForTimeout(100);
    const cta = await p.locator('#cta-bas').innerText(); await prise('f1-code');
    await p.click('.rythme [data-rythme="an"]'); await p.waitForTimeout(100);
    const codeAn = await p.locator('#code-an').isVisible() ? await p.locator('#code-an').innerText() : 'caché';
    await p.locator('#code-an').scrollIntoViewIfNeeded(); await prise('f1-code-an');
    await p.click('.rythme [data-rythme="mois"]');
    await p.locator('.ec:not([hidden]) .formule.vedette').scrollIntoViewIfNeeded(); await prise('f1-solo');
    await p.locator('.ec:not([hidden]) .formule').nth(2).scrollIntoViewIfNeeded(); await prise('f1-sur-mesure');
    const listeSolo = await p.locator('.ec:not([hidden]) .formule.vedette .inclus li').allInnerTexts();
    await toucher('#cta-bas', 'p1'); await prise('p1');
    await toucher('[data-go="p2"]', 'p2'); await prise('p2');
    // Hors parcours : l'écran des codes, sans chrono.
    const t3 = await p.locator('#t3').innerText();
    await cote('[data-go="x1"]', 'x1'); await prise('x1');
    await p.click('.ec:not([hidden]) .puces button:has-text("Les deux")');
    const lesDeux = await p.locator('.ec:not([hidden]) .puces button:has-text("Les deux")').getAttribute('aria-pressed');
    await toucher('[data-go="f1"]', 'f1');
    if (nom === 'bureau') {
      await p.click('[data-code="Q-5"] button[data-r="A"]'); await p.fill('[data-code="Q-7"] textarea', 'à voir');
      console.log('offres à l\'arrivée (acte 1) :', exemples, '| voies de la mise en route :', JSON.stringify(voix));
      console.log('en-tête de l\'offre :', entete.replace(/\s+/g, ' '));
      console.log('voie du clavier :', source);
      console.log('barre du bas : à l\'année =', ctaAn, '| avec le code =', cta, '| mauvais code refusé =', refus);
      console.log('code au mois, client à l\'année :', codeAn);
      console.log('carte Solo :', JSON.stringify(listeSolo));
      console.log('écran des codes : « Les deux » pressé =', lesDeux, '| chrono 3 avant', t3, 'après', await p.locator('#t3').innerText());
      console.log('texte à copier :\n' + await p.inputValue('#texte'));
      await p.click('[data-code="Q-3"] .voir'); await p.waitForTimeout(500);
      console.log('« Voir l\'écran » de Q-3 mène à :', await ici());
      await p.click('#b-zero'); await p.waitForTimeout(200);
      console.log('après « Recommencer » :', await ici(), '; chronos', await p.locator('#t1').innerText(), await p.locator('#t2').innerText(), await p.locator('#t3').innerText());
      await p.evaluate(() => localStorage.clear());
    }
    console.log(nom, 'débordement :', await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth));
  }
  const tous = await (async () => { const p = await b.newPage(); await p.goto(PAGE); return p.evaluate(() => Array.from(document.querySelectorAll('.ec')).map(e => e.getAttribute('data-id'))); })();
  console.log('écrans jamais atteints :', JSON.stringify(tous.filter(id => id !== 'c1' && !vus.includes(id))));
  console.log('erreurs relevées :', JSON.stringify(erreurs));
  await b.close();
  if (erreurs.length) { process.exit(1); }
})().catch(e => { console.error('ÉCHEC', e); process.exit(1); });

// Parcours cliqué de la maquette de l'arrivée du commercial, version 2. Usage : node arrivee-v2-parcours.js <dossier>
const pw = require(process.env.MK_PLAYWRIGHT);
const url = 'file://wsl.localhost/Ubuntu/home/xavie/offreGen-onboarding/docs/plans/2026-11-21_onboarding/MAQUETTE-arrivee-commercial-v2.html';
const dir = process.argv[2];
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const errs = [];
  for (const [nom, w, h] of [['pc', 1280, 900], ['tel', 390, 844]]) {
    const ctx = await b.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: nom === 'tel' ? 2 : 1 });
    const p = await ctx.newPage();
    p.on('pageerror', e => errs.push(nom + ' ' + e)); p.on('console', m => { if (m.type() === 'error') { errs.push(nom + ' console ' + m.text()); } });
    await p.goto(url); await p.waitForTimeout(600);
    const tel = p.locator('[data-tel="bienvenue"]');
    for (let n = 1; n <= 5; n++) {
      await tel.scrollIntoViewIfNeeded();
      if (n === 2) {
        await p.waitForTimeout(2600);
        const e = await p.evaluate(() => {
          const t = document.querySelector('[data-tel="bienvenue"]').getBoundingClientRect(), r = s => document.querySelector(s).getBoundingClientRect();
          return { traits: [...document.querySelectorAll('.dx-actes i')].map(i => Number(i.style.getPropertyValue('--k') || 0).toFixed(2)).join(' '), bouton: document.querySelector('.dx-jouer').getAttribute('aria-label'),
            scene: Math.round(r('.dx-scene').height), legendeDansLeCadre: r('.dx-legende').bottom <= r('[data-tel="bienvenue"] [data-pied="suivant"]').top + 1, cadre: Math.round(t.height),
            defileDansLeCadre: document.querySelector('[data-tel="bienvenue"] .tp-corps').scrollHeight > document.querySelector('[data-tel="bienvenue"] .tp-corps').clientHeight + 1 };
        });
        console.log(nom, 'écran 2 :', JSON.stringify(e));
        await p.evaluate(() => window.dxAnimations[0].aller(19.5)); await p.waitForTimeout(250);
      }
      console.log(nom, await tel.locator('[data-rang]').innerText(), ':', await tel.locator('[data-e]:not([hidden]) h3').first().innerText(), '| débordement du contenu :', await tel.locator('.tp-corps').evaluate(c => c.scrollHeight - c.clientHeight));
      await tel.screenshot({ path: `${dir}/${nom}-b${n}.png` });
      if (n < 5) { await tel.locator('[data-suivant]').click(); await p.waitForTimeout(200); }
    }
    await tel.locator('[data-debut]').last().click();
    console.log(nom, 'après « Faire ma démo » :', await tel.locator('[data-rang]').innerText(), '; animation en pause :', await p.locator('.dx-jouer').getAttribute('aria-label'));
    await p.locator('[data-saut="bienvenue"] button').nth(3).click();
    console.log(nom, 'saut au 4 :', await tel.locator('[data-rang]').innerText());
    // L'aide à la vente : la calculette et les rubriques.
    const aide = p.locator('[data-tel="aide"]');
    await aide.scrollIntoViewIfNeeded();
    const res = () => aide.locator('.calc-res').innerText().then(t => t.replace(/\s+/g, ' ').replace(/ /g, ' '));
    console.log(nom, 'calculette, départ :', await res());
    await aide.locator('[data-c="offres"]').fill('25'); await aide.locator('[data-c="minutes"]').fill('35'); await aide.locator('[data-c="tarif"]').fill('90');
    console.log(nom, 'calculette, 25 offres, 35 min, 90 :', await res());
    await aide.locator('[data-c="offres"]').fill('1'); await aide.locator('[data-c="minutes"]').fill('5');
    console.log(nom, 'calculette, 1 offre, 5 min :', await res());
    await aide.locator('[data-c="offres"]').fill('20'); await aide.locator('[data-c="minutes"]').fill('30');
    await aide.screenshot({ path: `${dir}/${nom}-aide-gains.png` });
    await aide.locator('.tp-corps').evaluate(c => { c.scrollTop = 520; }); await p.waitForTimeout(150);
    await aide.screenshot({ path: `${dir}/${nom}-aide-gains-2.png` });
    await aide.locator('.tp-corps').evaluate(c => { c.scrollTop = 0; });
    await aide.locator('details').nth(1).locator('summary').click();
    await aide.locator('details').nth(2).locator('summary').click(); await p.waitForTimeout(150);
    await aide.screenshot({ path: `${dir}/${nom}-aide-conclure.png` });
    await aide.locator('details').nth(2).locator('summary').click();
    await aide.locator('details').nth(3).locator('summary').click(); await p.waitForTimeout(150);
    await aide.screenshot({ path: `${dir}/${nom}-aide-objections.png` });
    // Les réponses : gardées après rechargement.
    await p.locator('[data-code="W-2"] button[data-r="A"]').click();
    await p.locator('[data-code="W-2"] textarea').fill('oui, un seul compte');
    await p.reload(); await p.waitForTimeout(400);
    console.log(nom, 'après rechargement :', (await p.locator('#texte').inputValue()).split('\n').filter(l => l.includes('W-2')).join(''), '; décisions :', await p.locator('.decision').count(), 'dont réglées :', await p.locator('.decision.reglee').count());
    console.log(nom, 'largeur de page :', await p.evaluate(() => document.documentElement.scrollWidth + ' / ' + innerWidth));
    await p.evaluate(() => localStorage.clear());
    await ctx.close();
  }
  console.log('erreurs JS', JSON.stringify(errs));
  await b.close();
})().catch(e => { console.error('ÉCHEC', e); process.exit(1); });

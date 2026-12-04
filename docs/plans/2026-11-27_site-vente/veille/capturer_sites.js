// Capture écran par écran de pages de vente publiques (lecture seule, aucun formulaire rempli).
// usage : node capturer_sites.js <dossier-sortie> [nom ...]
const pw = require(process.env.MK_PLAYWRIGHT);
const fs = require('fs');
const path = require('path');

const SITES = {
  fonio: 'https://fonio.ai/',
  obat: 'https://www.obat.fr/',
  tolteck: 'https://www.tolteck.com/',
  hero: 'https://hero-software.de/',
  housecall: 'https://www.housecallpro.com/',
  bexio: 'https://www.bexio.com/fr-CH/',
};

const PRIX = { obat: 'https://www.obat.fr/tarifs/', bexio: 'https://www.bexio.com/fr-CH/packages-et-prix', housecall: 'https://www.housecallpro.com/pricing/' };
const ACCEPTER = /^(tout accepter|accepter( et fermer)?|j'accepte|accept all|accept|alle akzeptieren|akzeptieren|alle cookies akzeptieren|ok|got it|allow all|autoriser tous|tout autoriser|einverstanden)$/i;

async function cookies(page) {
  for (let i = 0; i < 2; i++) {
    for (const f of [page, ...page.frames()]) {
      try {
        const b = f.getByRole('button', { name: ACCEPTER }).first();
        if (await b.isVisible({ timeout: 500 })) { await b.click({ timeout: 2000 }); await page.waitForTimeout(800); return true; }
      } catch (e) {}
    }
    await page.waitForTimeout(1200);
  }
  return false;
}

async function parEcran(page, dossier, prefixe, max) {
  const h = page.viewportSize().height;
  const total = await page.evaluate(() => document.documentElement.scrollHeight);
  const n = Math.min(max, Math.ceil(total / h));
  for (let i = 0; i < n; i++) {
    await page.evaluate(y => window.scrollTo(0, y), i * h);
    await page.waitForTimeout(900);
    await page.screenshot({ path: path.join(dossier, `${prefixe}-${String(i + 1).padStart(2, '0')}.jpg`), type: 'jpeg', quality: 62 });
  }
  return { total, n };
}

async function lienPrix(page) {
  return page.evaluate(() => {
    const re = /(preise|pricing|prix|tarif|plans)/i;
    const a = [...document.querySelectorAll('a[href]')].find(x => re.test(x.getAttribute('href')) || re.test(x.textContent.trim()));
    return a ? a.href : null;
  });
}

(async () => {
  const sortie = process.argv[2];
  const noms = process.argv.slice(3).length ? process.argv.slice(3) : Object.keys(SITES);
  const browser = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  for (const nom of noms) {
    const d = path.join(sortie, nom);
    fs.mkdirSync(d, { recursive: true });
    const journal = [];
    try {
      const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-CH' });
      const page = await ctx.newPage();
      await page.goto(SITES[nom], { waitUntil: 'domcontentloaded', timeout: 45000 });
      await page.waitForTimeout(3500);
      journal.push('cookies bureau : ' + await cookies(page));
      const r = await parEcran(page, d, 'bureau', 16);
      journal.push(`bureau : hauteur ${r.total}, ${r.n} écrans`);
      fs.writeFileSync(path.join(d, 'texte-accueil.txt'), (await page.evaluate(() => document.body.innerText)).slice(0, 40000));
      const prix = PRIX[nom] || await lienPrix(page);
      journal.push('page des prix : ' + prix);
      if (prix) {
        await page.goto(prix, { waitUntil: 'domcontentloaded', timeout: 45000 });
        await page.waitForTimeout(3500);
        await cookies(page);
        const r2 = await parEcran(page, d, 'prix', 8);
        journal.push(`prix : hauteur ${r2.total}, ${r2.n} écrans`);
        fs.writeFileSync(path.join(d, 'texte-prix.txt'), (await page.evaluate(() => document.body.innerText)).slice(0, 30000));
      }
      await ctx.close();
      const mob = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true, locale: 'fr-CH' });
      const pm = await mob.newPage();
      await pm.goto(SITES[nom], { waitUntil: 'domcontentloaded', timeout: 45000 });
      await pm.waitForTimeout(3500);
      journal.push('cookies tel : ' + await cookies(pm));
      const r3 = await parEcran(pm, d, 'tel', 5);
      journal.push(`tel : ${r3.n} écrans`);
      await mob.close();
    } catch (e) {
      journal.push('ERREUR ' + e.message.split('\n')[0]);
    }
    fs.writeFileSync(path.join(d, 'journal.txt'), journal.join('\n') + '\n');
    console.log(nom + ' | ' + journal.join(' | '));
  }
  await browser.close();
})();

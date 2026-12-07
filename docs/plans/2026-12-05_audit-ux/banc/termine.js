// Retour 1 de Xavier (06.12) : « + Ligne », une ligne libre, « Terminé » doit fermer la fenêtre et laisser l'offre dessous.
// Arrivées : par l'adresse de l'offre ; par l'onglet « Suivi » puis l'onglet « Offre » ; par « Suivi », retour du navigateur.
// En 1440 × 900 puis en 390 × 844 tactile. Ajoute six lignes libres à l'offre OFFRE de la base de vue.
// Usage : OFFRE=1 TEMOIN=apres node termine.js ; code de sortie 1 si une arrivée laisse la fenêtre ouverte.
const path = require('path');
const { BASE, PC, TELEPHONE, navigateur, contexte, surveiller } = require('./commun');
const OFFRE = process.env.OFFRE || '1';
const CAPTURES = process.env.CAPTURES || path.join(__dirname, '..', 'captures-retours');

async function ajouterPuisTerminer(p, nom) {
  await p.click('a.btn.ajout[data-en-feuille]');
  const fond = p.locator('[data-feuille-page]');
  await fond.locator('#cherche').waitFor({ state: 'visible', timeout: 10000 });
  await fond.locator('#cherche').fill(nom);
  await fond.locator('form.pick-libre button.pick').click();
  await fond.locator('p.ajoutee').waitFor({ timeout: 10000 });
  await p.waitForTimeout(400);
  await fond.locator('[data-feuille-pied] a', { hasText: 'Terminé' }).click();
  await p.waitForTimeout(1200);
  const ouverte = await fond.isVisible() && await fond.evaluate((f) => !f.hidden && getComputedStyle(f).display !== 'none' && getComputedStyle(f).visibility !== 'hidden');
  const titre = ouverte ? (await fond.locator('[data-feuille-titre]').textContent()).trim() : '';
  return { ouverte, titre, chemin: new URL(p.url()).pathname };
}

const arrivees = {
  adresse: async (p) => { await p.goto(BASE + '/offres/' + OFFRE); },
  'suivi-puis-onglet-offre': async (p) => {
    await p.goto(BASE + '/offres/' + OFFRE + '/suivi');
    await p.click('.onglets-offre a[data-onglet=offre]');
    await p.waitForTimeout(300);
  },
  'suivi-puis-retour-navigateur': async (p) => {
    await p.goto(BASE + '/offres/' + OFFRE + '/suivi');
    await p.click('.onglets-offre a[data-onglet=offre]');
    await p.waitForTimeout(200);
    await p.click('.onglets-offre a[data-onglet=suivi]');
    await p.waitForTimeout(200);
    await p.goBack();
    await p.waitForTimeout(400);
  },
};

(async () => {
  const b = await navigateur();
  let echecs = 0;
  const erreurs = [];
  for (const [format, gabarit] of [['pc', PC], ['telephone', TELEPHONE]]) {
    const ctx = await contexte(b, gabarit);
    for (const [nom, arriver] of Object.entries(arrivees)) {
      const p = await ctx.newPage();
      surveiller(p, erreurs);
      await arriver(p);
      const avant = new URL(p.url()).pathname;
      const r = await ajouterPuisTerminer(p, 'Retour ' + format + ' ' + nom);
      const ok = !r.ouverte && r.chemin === '/offres/' + OFFRE;
      if (!ok) echecs++;
      await p.screenshot({ path: CAPTURES + '/defaut1-' + (process.env.TEMOIN || 'x') + '-' + format + '-' + nom + '.png' });
      console.log((ok ? 'VERT ' : 'ROUGE') + ' ' + format + ' ' + nom + ' : avant ' + avant + ', après ' + r.chemin + ', fenêtre ' + (r.ouverte ? 'ouverte « ' + r.titre + ' »' : 'fermée'));
      await p.close();
    }
    await ctx.close();
  }
  await b.close();
  if (erreurs.length) console.log('Erreurs :\n' + erreurs.join('\n'));
  console.log(echecs ? echecs + ' échec(s)' : 'tout vert');
  process.exit(echecs ? 1 : 0);
})();

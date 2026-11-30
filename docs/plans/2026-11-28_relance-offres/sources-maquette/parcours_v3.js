// Joue la démo v3 en cliquant, compte les touchers, compare les deux téléphones, capture les écrans.
const pw = require(process.env.MK_PLAYWRIGHT);
const url = 'file:' + process.argv[2];
const sortie = process.argv[3];
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const erreurs = [];
  const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
  p.on('pageerror', e => erreurs.push(String(e)));
  await p.goto(url);
  const tel = p.locator('.essai3 [data-banc="1"]');
  const vieux = p.locator('.essai3 [data-banc="2"]');
  let n = 0;
  const plat = s => s.replace(/\s+/g, ' ').trim();
  const t = async (sel) => { await tel.locator(sel).first().click(); n++; };
  const puce = async (id, ou) => plat(await (ou || tel).locator('.ocard:has([data-id="' + id + '"]) .etat').innerText().catch(() => '(absente)'));
  const toast = async () => plat(await tel.locator('.toast').innerText().catch(() => '(aucun)'));
  const zero = async () => { await p.locator('#b-0').click(); n = 0; };
  const variante = async v => { await p.locator('[data-var-choix="' + v + '"]').click(); };
  const liste = async () => { await tel.locator('.nav [data-a="liste"]').click(); };

  console.log('0 avant   :', (await vieux.locator('.ocard .etat').allInnerTexts()).join(' / '));
  console.log('0 apres   :', (await tel.locator('.ocard .etat').allInnerTexts()).join(' / '), '| rouges', await tel.locator('.ocard.due').count());
  console.log('0 apercu  :', plat(await tel.locator('.apercu').innerText()));
  for (const f of ['afaire', 'envoyees', 'acceptees', 'toutes']) {
    await tel.locator('.filtre [data-x="' + f + '"]').click();
    console.log('0 filtre  :', f, await tel.locator('.ocard').count(), 'cartes |', (await tel.locator('.ocard .etat').allInnerTexts()).join(' / '));
  }

  // A. Approche A : relance par message.
  await zero();
  await t('[data-a="ouvrir"][data-id="1"]');
  console.log('A offre   :', plat(await tel.locator('.suivi-ligne').innerText()), '| bandeau :', plat(await tel.locator('.bandeau').innerText()));
  await tel.screenshot({ path: sortie + '/v3-a-due.png' });
  await t('.bandeau [data-a="relancer"]'); await t('[data-a="message"]'); await t('[data-a="os-app"]');
  console.log('A message :', n, 'touchers |', await toast());
  await liste(); console.log('A liste   :', await puce(1));

  // B. Relance par téléphone, puis résultat.
  await zero();
  await t('[data-a="ouvrir"][data-id="2"]'); await t('.bandeau [data-a="relancer"]'); await t('[data-a="appeler"]'); await t('[data-a="raccrocher"]');
  await tel.screenshot({ path: sortie + '/v3-issue.png' });
  await t('[data-a="issue-tard"]');
  console.log('B appel   :', n, 'touchers |', await toast());

  // C. Accepter une offre à relancer (2 touchers), verrou, puis Annuler.
  await zero();
  await t('[data-a="ouvrir"][data-id="1"]'); await t('.bandeau [data-a="accepter"]');
  console.log('C accepte :', n, 'touchers |', await toast(), '|', plat(await tel.locator('.suivi-ligne').innerText()), '| bandeaux', await tel.locator('.bandeau').count());
  await tel.locator('[data-a="prix"][data-x="1"]').click();
  console.log('C verrou  :', await toast(), '| Ligne grisé :', await tel.locator('.actionbar .court').isDisabled());
  await tel.screenshot({ path: sortie + '/v3-verrou.png' });
  // C2. Accepter avant 7 jours : 3 touchers par le suivi. Puis remettre en attente.
  await zero();
  await t('[data-a="ouvrir"][data-id="4"]'); await t('[data-a="suivi"]');
  await tel.screenshot({ path: sortie + '/v3-a-feuille.png' });
  await t('.feuille [data-a="accepter"]');
  console.log('C2 calme  :', n, 'touchers |', await toast());
  await tel.locator('[data-a="annuler"]').click();
  console.log('C2 annule :', plat(await tel.locator('.suivi-ligne').innerText()));

  // D. Modifier une offre envoyée, puis renvoyer.
  await zero();
  await t('[data-a="ouvrir"][data-id="4"]'); await tel.locator('[data-a="prix"][data-x="1"]').click(); await tel.locator('[data-a="prix-moins"]').click(); await tel.locator('[data-a="prix-ok"]').click();
  console.log('D modifie :', plat(await tel.locator('.bandeau').innerText()), '| bandeaux :', await tel.locator('.bandeau').count());
  n = 0; await t('.bandeau [data-a="generer"]'); await t('[data-a="envoyer"]'); await t('[data-a="os-app"]');
  console.log('D renvoi  :', n, 'touchers |', await toast());
  await tel.locator('[data-a="liste"]').click(); console.log('D liste   :', await puce(4));

  // E. Envoyer, puis « Pas envoyée » dans le message ; puis par le suivi.
  await zero();
  await t('[data-a="ouvrir"][data-id="3"]'); await t('[data-a="generer"]'); await t('[data-a="envoyer"]'); await t('[data-a="os-app"]');
  console.log('E envoi   :', n, 'touchers |', await toast());
  await tel.screenshot({ path: sortie + '/v3-envoi-note.png' });
  await tel.locator('.toast [data-a="pas-envoyee"]').click();
  console.log('E retire  :', await toast());
  await tel.locator('[data-a="retour"]').click();
  console.log('E offre   :', plat(await tel.locator('.meta').innerText()), '| bouton :', plat(await tel.locator('.actionbar .principal').innerText()));
  await zero();
  await t('[data-a="ouvrir"][data-id="4"]'); await t('[data-a="suivi"]'); await t('.feuille [data-a="pas-envoyee"]');
  console.log('E suivi   :', n, 'touchers |', await toast(), '|', plat(await tel.locator('.meta').innerText()));
  await zero();
  await tel.locator('[data-a="ouvrir"][data-id="2"]').click(); await tel.locator('[data-a="suivi"]').click();
  console.log('E relancee:', 'lien « pas envoyée » présent :', await tel.locator('.feuille [data-a="pas-envoyee"]').count(), '(0 attendu : une relance est notée)');

  // F. Renvoyer une offre acceptée : elle reste acceptée.
  await zero();
  await t('[data-a="ouvrir"][data-id="6"]'); await t('[data-a="suivi"]'); await t('.feuille [data-a="generer"]'); await t('[data-a="envoyer"]'); await t('[data-a="os-app"]');
  console.log('F renvoi  :', n, 'touchers |', await toast());
  await tel.locator('[data-a="liste"]').click(); console.log('F liste   :', await puce(6));
  // F2. Refuser, baisser un prix, renvoyer : retour en attente.
  await zero();
  await tel.locator('[data-a="ouvrir"][data-id="5"]').click(); await tel.locator('.bandeau [data-a="refuser"]').click(); await tel.locator('[data-a="motif"]').first().click(); await tel.locator('[data-a="refus-ok"]').click();
  console.log('F2 refus  :', plat(await tel.locator('.suivi-ligne').innerText()), '| bandeaux', await tel.locator('.bandeau').count());
  await tel.locator('[data-a="prix"][data-x="0"]').click(); await tel.locator('[data-a="prix-moins"]').click(); await tel.locator('[data-a="prix-ok"]').click();
  await tel.locator('.bandeau [data-a="generer"]').click(); await tel.locator('[data-a="envoyer"]').click(); await tel.locator('[data-a="os-app"]').first().click();
  await tel.locator('[data-a="liste"]').click(); console.log('F2 renvoi :', await puce(5));

  // G. Ne rien faire : 7 jours, cinq fois. À gauche, rien ne change.
  await zero();
  for (let k = 1; k <= 5; k++) {
    await p.locator('#b-7').click();
    console.log('G +' + (7 * k) + ' j   :', await p.locator('#b-jour').innerText(), '| rouges', await tel.locator('.ocard.due').count(), '|', (await tel.locator('.ocard .etat').allInnerTexts()).join(' / '), '| courriel', await tel.locator('.notif').count(), '| gauche :', [...new Set(await vieux.locator('.ocard .etat').allInnerTexts())].join(','));
  }

  // H. Facturer une offre en attente ; « Mes chiffres » par l'aperçu et par « Plus ».
  await zero();
  await tel.locator('[data-a="ouvrir"][data-id="1"]').click(); await tel.locator('[data-a="facturer"]').click();
  console.log('H facture :', plat(await tel.locator('.suivi-ligne').innerText()));
  await liste(); await tel.locator('.apercu').click();
  console.log('H chiffres:', plat(await tel.locator('.bilan').innerText()));
  await tel.locator('.nav [data-a="plus"]').click(); await tel.locator('.menu-plus [data-a="chiffres"]').click();
  console.log('H par Plus:', await tel.locator('.titre-b').innerText());

  // I. Approches B et C : touchers pour accepter.
  await zero(); await variante('B');
  await t('[data-a="ouvrir"][data-id="1"]');
  console.log('I B offre :', 'point rouge', await tel.locator('.inter .pt').count(), '| bandeaux', await tel.locator('.bandeau').count());
  await t('[data-a="onglet"][data-x="suivi"]'); await t('[data-a="accepter"]');
  console.log('I B       :', n, 'touchers |', await toast());
  await zero(); await variante('C');
  await t('[data-a="ouvrir"][data-id="1"]');
  console.log('I C due   :', 'panneau ouvert', await tel.locator('.pan-corps').count());
  await t('[data-a="accepter"]');
  console.log('I C       :', n, 'touchers |', await toast());
  await zero();
  await t('[data-a="ouvrir"][data-id="4"]');
  console.log('I C calme :', 'panneau ouvert', await tel.locator('.pan-corps').count());
  await t('[data-a="plier"]'); await t('[data-a="accepter"]');
  console.log('I C calme :', n, 'touchers');
  await variante('A');

  // J. Le téléphone de gauche : l'offre d'aujourd'hui.
  await zero();
  await vieux.locator('[data-a="ouvrir"][data-id="1"]').click();
  console.log('J gauche  :', plat(await vieux.locator('.meta').innerText()), '| suivi', await vieux.locator('.suivi-ligne').count(), '| bandeaux', await vieux.locator('.bandeau').count(), '| bouton :', plat(await vieux.locator('.actionbar .principal').innerText()));
  await vieux.locator('.nav [data-a="liste"]').click();

  // Position de la première ligne de l'offre dans le téléphone, par approche (offre 1, à relancer).
  for (const v of ['A', 'B', 'C']) {
    await zero(); await variante(v);
    await tel.locator('[data-a="ouvrir"][data-id="1"]').click();
    const y = await tel.evaluate(e => Math.round(e.querySelector('.lg').getBoundingClientRect().top - e.getBoundingClientRect().top));
    const bas = await tel.evaluate(e => Math.round((e.querySelector('.bandeau') || e.querySelector('.actionbar')).getBoundingClientRect().top - e.getBoundingClientRect().top));
    console.log('K ' + v + ' due   : première ligne à', y, 'px, zone visible jusqu\'à', bas, 'px');
  }
  await zero(); await variante('A');
  const yv = await vieux.evaluate(e => { e.querySelector('[data-a="ouvrir"][data-id="1"]').click(); return 0; });
  console.log('K gauche  : première ligne à', await vieux.evaluate(e => Math.round(e.querySelector('.lg').getBoundingClientRect().top - e.getBoundingClientRect().top)), 'px');
  await vieux.locator('.nav [data-a="liste"]').click();

  // Captures des sections, bureau puis téléphone, clair puis sombre.
  for (const id of ['demo', 'liste', 'offre', 'approches', 'envoi', 'acceptee', 'chiffres', 'pourcentages', 'restent']) {
    await p.evaluate(i => { const e = document.getElementById(i); window.scrollTo(0, e.getBoundingClientRect().top + window.scrollY - 56); }, id);
    await p.screenshot({ path: sortie + '/v3-sec-' + id + '.png' });
  }
  const pleine = async (sel, nom) => { await p.locator(sel).first().scrollIntoViewIfNeeded(); await p.locator(sel).first().screenshot({ path: sortie + '/' + nom + '.png' }); };
  await pleine('.essai3', 'v3-essai');
  await pleine('#liste + p + .mk-compare', 'v3-compare-liste');
  await pleine('#offre + p + .mk-compare', 'v3-compare-offre');
  const rangs = p.locator('.doc > .ecrans');
  for (let k = 0; k < await rangs.count(); k++) { await rangs.nth(k).scrollIntoViewIfNeeded(); await rangs.nth(k).screenshot({ path: sortie + '/v3-rang-' + k + '.png' }); }
  await pleine('.pubs', 'v3-pubs');
  await p.evaluate(() => { document.documentElement.setAttribute('data-theme', 'dark'); });
  await pleine('.essai3', 'v3-sombre-essai');
  await rangs.nth(1).screenshot({ path: sortie + '/v3-sombre-rang-1.png' });
  const m = await b.newPage({ viewport: { width: 390, height: 844 } });
  m.on('pageerror', e => erreurs.push(String(e)));
  await m.goto(url);
  const large = await m.evaluate(() => document.documentElement.scrollWidth);
  await m.evaluate(() => { const e = document.getElementById('demo'); window.scrollTo(0, e.getBoundingClientRect().top + window.scrollY - 56); });
  await m.screenshot({ path: sortie + '/v3-mobile-demo.png' });
  await m.evaluate(() => { const e = document.getElementById('approches'); window.scrollTo(0, e.getBoundingClientRect().top + window.scrollY - 56); });
  await m.screenshot({ path: sortie + '/v3-mobile-approches.png' });
  console.log('mobile    : largeur', large, '/ 390');
  console.log('erreurs JS :', erreurs.length ? erreurs.join(' | ') : 'aucune');
  await b.close();
})();

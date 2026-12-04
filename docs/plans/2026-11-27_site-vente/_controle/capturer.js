// Joue la page cliquable comme un visiteur (clics, saisie), capture chaque écran et relève ce qui s'affiche.
// Usage : MK_PLAYWRIGHT=… MK_CHROMIUM=… node capturer.js <dossier du chantier> [fonio]
const pw = require(process.env.MK_PLAYWRIGHT);
const fs = require('fs');
const path = require('path');
const dossier = process.argv[2];
const img = path.join(dossier, 'MAQUETTE-site-vente-img');
const ctl = path.join(dossier, '_controle');
const url = (f) => 'file:' + path.join(dossier, f).replace(/\\/g, '/').replace(/^\/\/wsl\.localhost/, '//wsl.localhost');
const releve = [];
const erreurs = [];
const textes = [];
const note = (k, v) => { releve.push(k + ' = ' + v); };
const PAGE = process.env.MK_PAGE || 'MAQUETTE-site-vente-page.html';

async function ouvrir(browser, opts, fichier) {
  const ctx = await browser.newContext(opts);
  const page = await ctx.newPage();
  page.on('pageerror', (e) => erreurs.push(fichier + ' : ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') erreurs.push(fichier + ' console : ' + m.text()); });
  page.on('requestfailed', (r) => erreurs.push(fichier + ' introuvable : ' + r.url().split('/').pop()));
  await page.goto(url(fichier), { waitUntil: 'load' });
  await page.waitForTimeout(700);
  return page;
}
const cap = (cible, nom, q) => cible.screenshot({ path: path.join(img, nom + '.jpg'), type: 'jpeg', quality: q || 72 });
async function section(page, id, nom) {
  // Une section plus haute que l'écran se capture en plusieurs passes : la bande collante et la barre du pouce
  // s'y imprimeraient au milieu. Elles sont retirées de l'affichage pour ces captures seulement.
  if (!(await page.locator('#sans-colle').count())) {
    await page.addStyleTag({ content: '.bande{position:static!important}.pouce{display:none!important}' });
    await page.evaluate(() => { const m = document.createElement('meta'); m.id = 'sans-colle'; document.head.appendChild(m); });
  }
  await page.evaluate((i) => document.getElementById(i).scrollIntoView({ behavior: 'instant', block: 'start' }), id);
  await page.waitForTimeout(1900);
  await cap(page.locator('#' + id), nom);
}
const etape = (page, s) => page.waitForFunction((x) => document.getElementById('essai').dataset.s === x, s, { timeout: 20000 });
const dit = async (page, quoi) => { textes.push('--- ' + quoi + '\n' + (await page.locator('#essai').innerText())); };
const deborde = (page) => page.evaluate(() => {
  const c = document.querySelector('.essai-corps');
  return { page: document.documentElement.scrollWidth - window.innerWidth, fenetre: c ? c.scrollWidth - c.clientWidth : 0 };
});
const texte = async (page, sel) => (await page.locator(sel).innerText()).replace(/\s+/g, ' ').trim();
const image = (page) => page.evaluate(async () => {
  const i = document.getElementById('pdf-img');
  if (!i.complete) { await new Promise((r) => { i.onload = r; i.onerror = r; }); }
  return i.getAttribute('src').split('/').pop() + ', ' + i.naturalWidth + ' x ' + i.naturalHeight;
});

async function parcours(browser, opts, prefixe, large) {
  const page = await ouvrir(browser, opts, PAGE);
  const fen = page.locator('#essai');
  const vue = large ? fen : page;
  // Clic 1 : le bouton du haut de page, visible aussi sur téléphone. La dictée part aussitôt.
  await page.locator('.essai-direct [data-essai]').click();
  await page.waitForTimeout(2500);
  note(prefixe + 'fenêtre ouverte', await fen.evaluate((d) => d.open));
  note(prefixe + 'écran 1,5 s après l\'ouverture', await fen.getAttribute('data-s') + ', chrono ' + await texte(page, '#rec-temps') + ', état « ' + await texte(page, '#rec-etat') + ' »');
  await page.locator('#rec-encore').click();
  await page.waitForTimeout(300);
  note(prefixe + 'chrono après « Recommencer »', await texte(page, '#rec-temps'));
  await page.waitForTimeout(3300);
  await cap(vue, prefixe + 'e1-dicter');
  await dit(page, prefixe + 'écran 1, la dictée');
  note(prefixe + 'débordement écran 1', JSON.stringify(await deborde(page)));
  // Clic 2 : « J'ai fini ».
  await page.getByRole('button', { name: 'J\'ai fini' }).click();
  await page.waitForTimeout(350);
  note(prefixe + 'après « J\'ai fini »', await fen.getAttribute('data-s') + ', « ' + await texte(page, '#recu-dictee p') + ' »');
  await cap(vue, prefixe + 'e2-metier');
  await page.waitForTimeout(2300);
  note(prefixe + 'deux secondes plus tard', '« ' + await texte(page, '#recu-dictee p') + ' »');
  note(prefixe + 'métiers proposés', (await page.locator('#metiers button').allInnerTexts()).join(' | '));
  await page.locator('#entreprise').fill('Peinture Morel Sàrl');
  await dit(page, prefixe + 'écran 2, le métier');
  await cap(vue, prefixe + 'e2-metier-ok');
  note(prefixe + 'débordement écran 2', JSON.stringify(await deborde(page)));
  // Clic 3 : le métier. L'offre arrive sans autre bouton.
  await page.locator('#metiers').getByRole('button', { name: 'Peintre' }).click();
  await page.waitForTimeout(1300);
  await cap(vue, prefixe + 'e2-attente');
  await dit(page, prefixe + 'écran de l\'attente');
  await etape(page, 'offre');
  await page.waitForTimeout(2100);
  note(prefixe + 'total à l\'arrivée', await texte(page, '#o-total'));
  await cap(vue, prefixe + 'e3-offre');
  await dit(page, prefixe + 'écran 3, l\'offre');
  await page.getByRole('button', { name: /^Prendre/ }).click();
  await page.waitForTimeout(650);
  note(prefixe + 'total après « Prendre 26.00 »', await texte(page, '#o-total'));
  const plus = page.getByRole('button', { name: /^Plus, Peinture des plafonds/ });
  for (let i = 0; i < 4; i++) { await plus.click(); }
  await page.waitForTimeout(650);
  note(prefixe + 'total après quatre « plus » au plafond (20 à 24)', await texte(page, '#o-total'));
  await cap(vue, prefixe + 'e3-change');
  await page.locator('.qte').nth(0).fill('32');
  await page.waitForTimeout(650);
  note(prefixe + 'total après 32 tapé à la première ligne', await texte(page, '#o-total'));
  await page.locator('.qte').nth(0).fill('30');
  await page.waitForTimeout(650);
  await dit(page, prefixe + 'écran 3, après « Prendre » et une quantité changée');
  note(prefixe + 'débordement écran 3', JSON.stringify(await deborde(page)));
  await page.getByRole('button', { name: /Voir mon offre en PDF/ }).click();
  await page.waitForTimeout(400);
  note(prefixe + 'image du PDF', await image(page));
  await page.waitForTimeout(300);
  await cap(vue, prefixe + 'e4-pdf');
  if (!large) {
    await page.locator('.essai-corps').evaluate((c) => { c.scrollTop = c.scrollHeight; });
    await page.waitForTimeout(300);
    await cap(vue, prefixe + 'e4-pdf-bas');
  }
  await dit(page, prefixe + 'écran 4, le PDF et le courriel');
  note(prefixe + 'débordement écran 4', JSON.stringify(await deborde(page)));
  await page.locator('#courriel').fill('pas-un-courriel');
  await page.getByRole('button', { name: 'Recevoir mon offre' }).click();
  note(prefixe + 'courriel faux refusé', await page.locator('#courriel-refus').isVisible());
  await page.locator('#courriel').fill('luc@peinture-morel.example');
  await page.getByRole('button', { name: 'Recevoir mon offre' }).click();
  await page.waitForTimeout(400);
  note(prefixe + 'après le courriel', await texte(page, '#etat-envoye') + ' | sous la feuille : « ' + await texte(page, '.feuille-suite') + ' »');
  if (!large) { await page.locator('.essai-corps').evaluate((c) => { c.scrollTop = c.scrollHeight; }); await page.waitForTimeout(300); }
  await cap(vue, prefixe + 'e4-envoye');
  await dit(page, prefixe + 'écran 4, offre envoyée');
  note(prefixe + 'écran du compte', (await page.locator('#etat-envoye input').count()) + ' champ à remplir, bouton « ' + await texte(page, '#creer-compte') + ' », lien du courriel ' + await page.locator('#voir-courriel').getAttribute('href'));
  await page.waitForTimeout(500);
  await page.getByRole('button', { name: 'Créer mon compte gratuit' }).click();
  await page.waitForTimeout(400);
  note(prefixe + 'après « Créer mon compte gratuit »', await texte(page, '#etat-compte'));
  if (!large) { await page.locator('.essai-corps').evaluate((c) => { c.scrollTop = c.scrollHeight; }); await page.waitForTimeout(300); }
  await cap(vue, prefixe + 'e4-compte');
  await dit(page, prefixe + 'écran 4, compte créé');
  // Retour par les étapes du haut, fermeture au clavier, puis réouverture : tout repart de zéro.
  await page.locator('.essai-pas button[data-aller="offre"]').click();
  note(prefixe + 'retour à l\'étape 3', await fen.getAttribute('data-s') + ', total ' + await texte(page, '#o-total'));
  await page.keyboard.press('Escape');
  await page.waitForTimeout(300);
  note(prefixe + 'fermée par Échap', !(await fen.evaluate((d) => d.open)));
  note(prefixe + 'bouton du haut après la fermeture', '« ' + await texte(page, '.essai-direct [data-essai]') + ' »');
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.waitForTimeout(400);
  await cap(page, prefixe + 'reprise-haut');
  await page.locator('.essai-direct [data-essai]').click();
  await page.waitForTimeout(500);
  note(prefixe + 'rouverte', 'écran ' + await fen.getAttribute('data-s') + ', total ' + await texte(page, '#o-total'));
  await page.getByRole('button', { name: /Voir mon offre en PDF/ }).click();
  await page.waitForTimeout(400);
  await page.locator('#essai .fermer').click();
  await page.waitForTimeout(300);
  await page.locator('.essai-direct [data-essai]').click();
  await page.waitForTimeout(500);
  note(prefixe + 'rouverte après la croix à l\'écran 4', 'écran ' + await fen.getAttribute('data-s') + ', compte ' + ((await page.locator('#etat-compte').isVisible()) ? 'toujours créé, « ' + await texte(page, '#etat-compte .reponse') + ' »' : 'PERDU'));
  await page.locator('.essai-pas button[data-aller="metier"]').click();
  await page.waitForTimeout(300);
  await page.getByRole('button', { name: 'Refaire la dictée' }).click();
  await page.waitForTimeout(600);
  note(prefixe + '« Refaire la dictée »', 'écran ' + await fen.getAttribute('data-s') + ', chrono ' + await texte(page, '#rec-temps') + ', étapes ouvertes : ' + await page.locator('.essai-pas button:not(:disabled)').count());
  await page.keyboard.press('Escape');
  await page.waitForTimeout(300);
  note(prefixe + 'fermée pendant la dictée, bouton du haut', '« ' + await texte(page, '.essai-direct [data-essai]') + ' »');
  await page.locator('.essai-direct [data-essai]').click();
  await page.waitForTimeout(500);
  note(prefixe + 'rouverte après une dictée abandonnée', 'écran ' + await fen.getAttribute('data-s') + ', chrono ' + await texte(page, '#rec-temps'));
  await page.context().close();
}

(async () => {
  fs.mkdirSync(img, { recursive: true });
  const browser = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  if (process.argv[3] === 'fonio') {
    // Trois captures de fonio.ai, bandeau des cookies retiré de l'affichage. Rien n'est saisi ni envoyé.
    const ctx = await browser.newContext({ viewport: { width: 1360, height: 900 }, deviceScaleFactor: 0.66, locale: 'fr-CH' });
    const page = await ctx.newPage();
    const sans = () => page.evaluate(() => { document.querySelectorAll('#CybotCookiebotDialog,#CybotCookiebotDialogBodyUnderlay').forEach((x) => x.remove()); });
    await page.goto('https://www.fonio.ai/en/', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.waitForTimeout(5000); await sans();
    await page.evaluate(() => window.scrollTo(0, 150)); await page.waitForTimeout(900);
    await cap(page, 'fonio-accueil');
    await page.goto('https://app.fonio.ai/demo?id=default&language=en', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.waitForTimeout(5000); await sans();
    await cap(page, 'fonio-demo');
    await page.goto('https://www.fonio.ai/en/pricing/', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.waitForTimeout(5000); await sans();
    await page.evaluate(() => window.scrollTo(0, 170)); await page.waitForTimeout(900);
    await cap(page, 'fonio-prix');
    await browser.close();
    console.log('fonio : trois captures');
    return;
  }
  const bureau = { viewport: { width: 1360, height: 900 }, deviceScaleFactor: 0.66, locale: 'fr-CH' };
  const fenetre = { viewport: { width: 1360, height: 900 }, deviceScaleFactor: 0.9, locale: 'fr-CH' };
  const tel = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 1.5, isMobile: true, hasTouch: true, locale: 'fr-CH' };

  // La page actuelle (avant).
  let page = await ouvrir(browser, bureau, '_controle/avant.html');
  await page.waitForTimeout(2200);
  await cap(page, 'avant-haut');
  await section(page, 'essai', 'avant-essai');
  await page.context().close();

  // La page proposée, grand écran.
  page = await ouvrir(browser, bureau, PAGE);
  await page.waitForTimeout(2200);
  await cap(page, 'apres-haut');
  note('bureau débordement de la page', JSON.stringify(await deborde(page)));
  for (const id of ['gain', 'dicter', 'tarifs', 'appel']) { await section(page, id, 'apres-' + id); }
  const gain = (p) => texte(p, '#calculette .resultat');
  note('gain de temps, chiffres de départ', await texte(page, '#c-offres') + ' offres, ' + await texte(page, '#c-minutes') + ', ' + await texte(page, '#c-heure') + ' : ' + await gain(page));
  await page.locator('#calculette [data-c="offres"][data-pas="5"]').click();
  await page.locator('#calculette [data-c="minutes"][data-pas="5"]').click();
  await page.waitForTimeout(500);
  note('gain de temps, 25 offres et 35 minutes', await gain(page));
  for (let i = 0; i < 8; i++) { await page.locator('#calculette [data-c="offres"][data-pas="-5"]').click(); }
  for (let i = 0; i < 12; i++) { await page.locator('#calculette [data-c="minutes"][data-pas="-5"]').click(); }
  await page.waitForTimeout(500);
  note('gain de temps, bornes basses', await texte(page, '#c-offres') + ' offres, ' + await texte(page, '#c-minutes') + ' : ' + await gain(page));
  for (let i = 0; i < 3; i++) { await page.locator('#calculette [data-c="offres"][data-pas="5"]').click(); }
  for (let i = 0; i < 5; i++) { await page.locator('#calculette [data-c="minutes"][data-pas="5"]').click(); }
  await page.waitForTimeout(400);
  note('gain de temps, retour aux chiffres de départ', await gain(page));
  textes.push('--- section gain\n' + (await page.locator('#gain').innerText()));
  textes.push('--- bandeau et haut de page\n' + (await page.locator('.lancement').innerText()) + '\n' + (await page.locator('.bande').innerText()) + '\n' + (await page.locator('.hero>div').first().innerText()));
  for (const id of ['dicter', 'tarifs', 'appel']) { textes.push('--- section ' + id + '\n' + (await page.locator('#' + id).innerText())); }
  // Le sélecteur de paiement : à l'année, les deux prix changent, puis reviennent.
  const prix = (p) => p.locator('#tarifs .prix b').evaluateAll((l) => l.map((b) => b.innerText.trim()).join(' | '));
  note('tarifs au mois', await prix(page) + ' ; ' + await texte(page, '#tarifs .formule.vedette .facture'));
  await page.getByRole('button', { name: 'À l\'année' }).click();
  await page.waitForTimeout(700);
  note('tarifs à l\'année', await prix(page) + ' ; ' + await texte(page, '#tarifs .formule.vedette .facture') + ' ; ' + await texte(page, '#tarifs .formule:nth-child(2) .facture'));
  await section(page, 'tarifs', 'apres-tarifs-an');
  textes.push('--- section tarifs, à l\'année\n' + (await page.locator('#tarifs').innerText()));
  await page.getByRole('button', { name: 'Au mois' }).click();
  await page.waitForTimeout(500);
  note('tarifs, retour au mois', await prix(page));
  // Le rendez-vous : sans heure, la demande est retenue ; puis un jour, une heure, un nom, un numéro.
  note('rendez-vous : jours proposés', (await page.locator('#jours button').evaluateAll((l) => l.map((b) => b.getAttribute('aria-label')))).join(' | '));
  note('rendez-vous : heures du premier jour', (await page.locator('#heures button').evaluateAll((l) => l.map((b) => b.textContent + (b.disabled ? ' (prise)' : '')))).join(' | '));
  await page.locator('#form-moment input[name=nom]').fill('Luc Morel');
  await page.locator('#form-moment input[name=telephone]').fill('079 000 00 00');
  await page.getByRole('button', { name: 'Réserver l\'appel' }).click();
  note('rendez-vous sans heure : retenu', (await page.locator('#heure-refus').isVisible()) && (await page.locator('#rdv-ok').isHidden()) ? 'oui, message « ' + await texte(page, '#heure-refus') + ' »' : 'NON');
  await page.locator('#jours button').nth(1).click();
  await page.locator('#heures button:not(:disabled)').nth(1).click();
  await cap(page.locator('#appel'), 'apres-appel-choisi');
  const hAvant = await page.locator('#agenda').evaluate((a) => a.offsetHeight);
  await page.locator('#form-moment input[name=telephone]').fill('pas de numéro');
  await page.getByRole('button', { name: 'Réserver l\'appel' }).click();
  note('testeur 9, téléphone « pas de numéro »', (await page.locator('#rdv-ok').isHidden()) ? 'retenu, message « ' + await texte(page, '#moment-refus') + ' »' : 'ACCEPTÉ');
  await page.locator('#form-moment input[name=nom]').fill('');
  await page.getByRole('button', { name: 'Réserver l\'appel' }).click();
  note('testeur 8, nom vide', (await page.locator('#rdv-ok').isHidden()) ? 'retenu, message « ' + await texte(page, '#moment-refus') + ' »' : 'ACCEPTÉ');
  await page.locator('#form-moment input[name=nom]').fill('Luc Morel');
  await page.locator('#form-moment input[name=telephone]').fill('079 000 00 00');
  await page.getByRole('button', { name: 'Réserver l\'appel' }).click();
  await page.waitForTimeout(300);
  note('rendez-vous : réponse', await texte(page, '#rdv-ok') + ' | hauteur de la carte avant et après : ' + hAvant + ' et ' + await page.locator('#agenda').evaluate((a) => a.offsetHeight) + ' px');
  await cap(page.locator('#appel'), 'apres-appel-reserve');
  textes.push('--- rendez-vous réservé\n' + (await page.locator('#rdv-ok').innerText()));
  await page.context().close();
  // L'autre voie : être rappelé.
  page = await ouvrir(browser, bureau, PAGE);
  await page.getByRole('button', { name: 'Être rappelé' }).click();
  await page.locator('#form-appel input[name=nom]').fill('Luc Morel');
  await page.locator('#form-appel input[name=telephone]').fill('079 000 00 00');
  await page.getByRole('button', { name: 'En fin de journée' }).click();
  await section(page, 'appel', 'apres-appel-rappel');
  textes.push('--- section appel, voie « Être rappelé »\n' + (await page.locator('#agenda').innerText()));
  await page.getByRole('button', { name: 'Demander un appel' }).click();
  await page.waitForTimeout(300);
  note('rappel : réponse', await texte(page, '#rdv-ok'));
  await page.context().close();

  // La page proposée, téléphone.
  page = await ouvrir(browser, tel, PAGE);
  await page.waitForTimeout(2200);
  await cap(page, 'm-apres-haut');
  await page.locator('.lancement a').click();
  await page.waitForTimeout(4000);
  note('testeur 12, « Voir les tarifs » sur téléphone', 'haut de la section à ' + Math.round(await page.locator('#tarifs').evaluate((s) => s.getBoundingClientRect().top)) + ' px du haut de l\'écran');
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.waitForTimeout(700);
  note('téléphone débordement de la page', JSON.stringify(await deborde(page)));
  // La barre du bas : cachée tant que le bouton du haut est à l'écran, visible plus bas, un seul bouton, et elle ouvre la dictée.
  const barre = () => page.locator('.pouce').evaluate((p) => { const r = p.getBoundingClientRect(); return (r.top < window.innerHeight - 4 ? 'visible' : 'cachée') + ', ' + [...p.querySelectorAll('.btn')].filter((b) => getComputedStyle(b).display !== 'none').length + ' bouton affiché'; });
  note('téléphone, barre du bas en haut de page', await barre());
  note('téléphone, bande du haut', await texte(page, '.bande .in'));
  await page.evaluate(() => document.getElementById('image').scrollIntoView({ behavior: 'instant', block: 'start' }));
  await page.waitForTimeout(900);
  note('téléphone, barre du bas plus bas dans la page', await barre() + ', « ' + await texte(page, '.pouce') + ' »');
  await cap(page, 'm-barre');
  await page.locator('.pouce [data-essai]').click();
  await page.waitForTimeout(500);
  note('téléphone, la barre ouvre la dictée', await page.locator('#essai').evaluate((d) => d.open) + ', écran ' + await page.locator('#essai').getAttribute('data-s'));
  await page.keyboard.press('Escape');
  await page.waitForTimeout(300);
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.waitForTimeout(600);
  // Le micro de la démonstration ouvre aussi la dictée.
  await page.locator('#scene .micro').click();
  await page.waitForTimeout(500);
  note('téléphone, le micro de la démonstration ouvre la dictée', await page.locator('#essai').evaluate((d) => d.open));
  await page.keyboard.press('Escape');
  await page.waitForTimeout(300);
  for (const id of ['gain', 'dicter', 'tarifs', 'appel']) { await section(page, id, 'm-apres-' + id); }
  await page.getByRole('button', { name: 'À l\'année' }).click();
  await page.waitForTimeout(700);
  note('téléphone, tarifs à l\'année', await page.locator('#tarifs .prix b').evaluateAll((l) => l.map((b) => b.innerText.trim()).join(' | ')));
  await section(page, 'tarifs', 'm-apres-tarifs-an');
  note('téléphone débordement après le sélecteur', JSON.stringify(await deborde(page)));
  await page.context().close();

  // Le parcours de l'essai, grand écran puis téléphone.
  await parcours(browser, fenetre, '', true);
  await parcours(browser, tel, 'm-', false);
  // La dictée s'arrête d'elle-même à une minute : ouverte à 58 secondes, elle doit passer seule à l'écran suivant.
  page = await ouvrir(browser, fenetre, PAGE + '?essai=dicter&temps=58');
  await page.waitForTimeout(600);
  const avant = await texte(page, '#rec-temps');
  await etape(page, 'metier');
  note('arrêt à une minute', 'chrono vu ' + avant + ', puis écran ' + await page.locator('#essai').getAttribute('data-s') + ', « ' + await texte(page, '#recu-dictee p') + ' »');
  await page.context().close();
  // Les gardes contre le double toucher : « J'ai fini » pressé dans la demi-seconde qui suit l'ouverture ne finit rien,
  // un métier pressé dans la demi-seconde qui suit « J'ai fini » ne choisit rien. Passé ce délai, les deux répondent.
  page = await ouvrir(browser, tel, PAGE);
  await page.locator('.essai-direct [data-essai]').click();
  await page.evaluate(() => document.getElementById('rec-fin').click());
  const g1 = await page.locator('#essai').getAttribute('data-s');
  await page.waitForTimeout(1700);
  await page.evaluate(() => { document.getElementById('rec-fin').click(); document.querySelector('#metiers button').click(); });
  const g2 = await page.locator('#essai').getAttribute('data-s');
  await page.waitForTimeout(700);
  await page.evaluate(() => document.querySelector('#metiers button').click());
  const g3 = await page.locator('#essai').getAttribute('data-s');
  note('gardes du double toucher', 'fin pressée à l\'ouverture : écran ' + g1 + ' ; métier pressé avec la fin : écran ' + g2 + ' ; métier pressé 0,7 s plus tard : écran ' + g3);
  await page.context().close();
  // Les bogues du testeur, rejoués par clics après correction : téléphone de 390 px, puis de 320 px.
  page = await ouvrir(browser, tel, PAGE + '?essai=metier');
  await page.waitForTimeout(700);
  await page.locator('#entreprise').fill('Atelier Dubois & Fils Sàrl');
  await page.locator('#metiers').getByRole('button', { name: 'Maçon' }).click();
  await etape(page, 'offre');
  await page.waitForTimeout(1800);
  note('testeur 6, entreprise tapée, sur la carte de l\'offre', await texte(page, '#o-entreprise'));
  await page.getByRole('button', { name: /^Plus, Benne/ }).click();
  await page.waitForTimeout(700);
  const tAvant = await texte(page, '#o-total');
  note('testeur 4, étape « Dicter » une fois la dictée faite', (await page.locator('.essai-pas button[data-aller="dicter"]').isDisabled()) ? 'verrouillée' : 'OUVERTE');
  await page.locator('.essai-pas button[data-aller="metier"]').click();
  await page.waitForTimeout(700);
  note('testeur 4, lien proposé à l\'écran du métier', await texte(page, '#refaire'));
  await page.locator('#metiers').getByRole('button', { name: 'Maçon' }).click();
  await page.waitForTimeout(800);
  note('testeur 4, même métier rechoisi', 'écran ' + await page.locator('#essai').getAttribute('data-s') + ', total ' + tAvant + ' puis ' + await texte(page, '#o-total'));
  const q0 = page.locator('.qte').nth(0);
  await q0.fill('-3'); await q0.blur();
  await page.waitForTimeout(600);
  note('testeur 5, quantité « -3 » puis champ quitté', 'lignes restantes ' + await page.locator('#o-lignes .ligne').count() + ', « ' + await texte(page, '#o-retiree') + ' », total ' + await texte(page, '#o-total'));
  await page.locator('#o-annuler').click();
  await page.waitForTimeout(500);
  note('ligne retirée, puis « Annuler »', 'lignes ' + await page.locator('#o-lignes .ligne').count() + ', message ' + ((await page.locator('#o-retiree').isHidden()) ? 'effacé' : 'RESTÉ') + ', total ' + await texte(page, '#o-total'));
  const moins = page.locator('.pas-q[data-pas="-1"]').nth(0);
  const depart = +(await q0.inputValue());
  await q0.fill('1');
  await moins.click();
  await page.waitForTimeout(500);
  note('bouton moins jusqu\'à zéro (quantité de départ ' + depart + ')', 'lignes restantes ' + await page.locator('#o-lignes .ligne').count() + ', « ' + await texte(page, '#o-retiree') + ' »');
  await cap(page.locator('#essai'), 'e3-retiree');
  await page.locator('#o-annuler').click();
  await page.waitForTimeout(400);
  await q0.fill('9'); await q0.blur();
  await page.getByRole('button', { name: /^Prendre/ }).press('Enter');
  await page.waitForTimeout(500);
  note('testeur 7, focus après « Prendre » au clavier', await page.evaluate(() => { const a = document.activeElement; return a.tagName.toLowerCase() + (a.className ? '.' + String(a.className).split(' ')[0] : ''); }));
  await page.getByRole('button', { name: /Voir mon offre en PDF/ }).click();
  await page.waitForTimeout(600);
  await page.locator('#courriel').fill('luc@morel..ch');
  await page.getByRole('button', { name: 'Recevoir mon offre' }).click();
  note('testeur 11, « luc@morel..ch »', (await page.locator('#courriel-refus').isVisible()) ? 'refusé' : 'ACCEPTÉ');
  await page.locator('#courriel').fill('luc.morel.peinture.platrerie.carrelage.delemont.jura.suisse.romande@entreprise-de-peinture-et-de-platrerie-morel-freres-et-fils.ch');
  await page.getByRole('button', { name: 'Recevoir mon offre' }).dblclick();
  await page.waitForTimeout(600);
  note('testeur 2, double toucher sur « Recevoir mon offre »', (await page.locator('#etat-envoye').isVisible()) && (await page.locator('#etat-compte').isHidden()) ? 'offre envoyée, compte non créé' : 'COMPTE CRÉÉ');
  note('testeur 7, focus après l\'envoi', await page.evaluate(() => document.activeElement.id || document.activeElement.tagName));
  note('testeur 3, courriel de 128 caractères', 'débordement ' + JSON.stringify(await deborde(page)));
  await page.locator('.essai-corps').evaluate((c) => { c.scrollTop = c.scrollHeight; });
  await page.waitForTimeout(300);
  await cap(page, 'm-courriel-long');
  await page.waitForTimeout(500);
  await page.getByRole('button', { name: 'Corriger l\'adresse' }).click();
  await page.waitForTimeout(300);
  note('adresse à corriger', (await page.locator('#form-recevoir').isVisible()) ? 'le formulaire revient, champ gardé (' + (await page.locator('#courriel').inputValue()).length + ' caractères)' : 'SANS EFFET');
  await page.locator('#courriel').fill('luc@morel.example');
  await page.getByRole('button', { name: 'Recevoir mon offre' }).click();
  await page.waitForTimeout(900);
  await page.getByRole('button', { name: 'Créer mon compte gratuit' }).click();
  await page.waitForTimeout(400);
  note('testeur 2, le bouton répond passé le délai', (await page.locator('#etat-compte').isVisible()) ? 'compte créé, « ' + await texte(page, '#etat-compte .reponse') + ' »' : 'SANS EFFET');
  await page.context().close();
  const petit = { viewport: { width: 320, height: 640 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-CH' };
  page = await ouvrir(browser, petit, PAGE + '?essai=offre&metier=sols');
  await page.waitForTimeout(700);
  // Sur téléphone, le total vit dans le pied collant : il doit être à l'écran dès l'arrivée, sans défiler.
  const boite = await page.evaluate(() => { const b = document.getElementById('p-total').getBoundingClientRect(); return 'total du pied de ' + Math.round(b.left) + ' à ' + Math.round(b.right) + ' px, bas à ' + Math.round(b.bottom) + ' px pour un écran de ' + window.innerHeight + ' px, total de la carte ' + (document.getElementById('o-total').getBoundingClientRect().width ? 'AFFICHÉ AUSSI' : 'caché'); });
  note('testeur 1, total à 320 px', await texte(page, '#p-total') + ', ' + boite + ', débordement ' + JSON.stringify(await deborde(page)));
  const ditBloc = page.locator('#o-dit');
  const hDit = await ditBloc.evaluate((p) => p.offsetHeight);
  await page.locator('#dit-plus').tap();
  await page.waitForTimeout(200);
  note('juge 2, « Vous avez dit » à 320 px', hDit + ' px replié, ' + await ditBloc.evaluate((p) => p.offsetHeight) + ' px après « Tout lire », bouton « ' + await texte(page, '#dit-plus') + ' », texte coupé : ' + await ditBloc.evaluate((p) => p.scrollHeight > p.clientHeight + 1));
  await page.locator('#dit-plus').tap();
  await page.waitForTimeout(200);
  await page.locator('.essai-corps').evaluate((c) => { c.scrollTop = c.scrollHeight; });
  await page.waitForTimeout(300);
  await cap(page, 'm320-total');
  await page.context().close();
  page = await ouvrir(browser, petit, PAGE);
  await page.waitForTimeout(2200);
  const large = await page.evaluate(() => [...document.querySelectorAll('.essai-direct .btn, .lancement .in, .bande .in')].map((x) => Math.round(x.getBoundingClientRect().right)).join(', '));
  note('testeur 10, haut de page à 320 px', 'bords droits du bouton, du bandeau et de la bande : ' + large + ' px, débordement ' + JSON.stringify(await deborde(page)));
  await cap(page, 'm320-haut');
  await page.evaluate(() => document.getElementById('image').scrollIntoView({ behavior: 'instant', block: 'start' }));
  await page.waitForTimeout(900);
  note('testeur 10, barre du bas à 320 px', await page.locator('.pouce [data-essai]').evaluate((b) => { const r = b.getBoundingClientRect(); return 'bouton de ' + Math.round(r.left) + ' à ' + Math.round(r.right) + ' px, texte ' + (b.scrollWidth > b.clientWidth ? 'COUPÉ' : 'entier'); }));
  await page.context().close();
  // Les quatre propositions de l'écran 4, sur grand écran et sur téléphone, puis la limite de deux essais.
  for (const [opts, pre] of [[fenetre, ''], [tel, 'm-']]) {
    for (const v of ['e']) {
      page = await ouvrir(browser, opts, PAGE + '?essai=pdf&metier=peintre');
      await page.waitForTimeout(500);
      await cap(pre ? page : page.locator('#essai'), pre + 'e4-v-' + v);
      if (!pre) {
        note('écran 4, proposition retenue (E)', 'titre « ' + await texte(page, '#titre-recevoir') + ' », feuille ' + (await page.locator('#vis-page').isVisible() ? 'visible' : 'cachée') + ', raisons : ' + (await page.locator('.raisons li').allInnerTexts()).join(' | ') + ', sous le bouton : « ' + await texte(page, '#form-recevoir .note') + ' », restes de la barre de maquette : ' + await page.locator('[data-v4], .variantes').count() + ', débordement ' + JSON.stringify(await deborde(page)));
        textes.push('--- écran 4, proposition ' + v.toUpperCase() + '\n' + (await page.locator('#essai').innerText()));
      }
      await page.context().close();
    }
  }
  // Le compteur d'essais, par clics : une dictée et un métier, « Refaire la dictée », une seconde, puis la troisième est refusée.
  page = await ouvrir(browser, fenetre, PAGE);
  await page.locator('.essai-direct [data-essai]').click();
  for (let n = 1; n <= 2; n++) {
    await page.waitForTimeout(1800);
    await page.getByRole('button', { name: 'J\'ai fini' }).click();
    await page.waitForTimeout(700);
    await page.locator('#metiers button').first().click();
    await etape(page, 'offre');
    await page.locator('.essai-pas [data-aller="metier"]').click();
    await page.waitForTimeout(300);
    await page.locator('#refaire').click();
    await page.waitForTimeout(400);
    note('essai ' + n + ', après « Refaire la dictée »', 'écran ' + await page.locator('#essai').getAttribute('data-s'));
  }
  note('limite des essais', (await page.locator('.limite').isVisible()) ? '« ' + await texte(page, '.limite h3') + ' »' : 'ABSENTE');
  await cap(page.locator('#essai'), 'e-limite');
  textes.push('--- limite des essais\n' + (await page.locator('#essai').innerText()));
  await page.getByRole('button', { name: 'Reprendre mon offre' }).click();
  await page.waitForTimeout(300);
  note('limite, « Reprendre mon offre »', 'écran ' + await page.locator('#essai').getAttribute('data-s') + ', total ' + await texte(page, '#o-total'));
  await page.context().close();
  page = await ouvrir(browser, tel, PAGE + '?essai=limite');
  await page.waitForTimeout(400);
  await cap(page, 'm-e-limite');
  await page.context().close();
  // Tous les micros de la page ouvrent la dictée.
  page = await ouvrir(browser, bureau, PAGE);
  await page.waitForTimeout(800);
  const micros = await page.locator('.ouvre').count();
  const ouverts = [];
  for (let n = 0; n < micros; n++) {
    const m = page.locator('.ouvre').nth(n);
    const nom = await m.evaluate((x) => (x.closest('section, .hero') || x).id || x.className);
    await m.scrollIntoViewIfNeeded();
    await page.waitForTimeout(250);
    let effet = 'INVISIBLE';
    if (await m.isVisible()) { try { await m.click({ timeout: 4000 }); } catch (err) { ouverts.push(nom + ' : COUVERT'); continue; } await page.waitForTimeout(350); effet = (await page.locator('#essai').evaluate((d) => d.open)) ? 'ouvre' : 'RIEN'; await page.keyboard.press('Escape'); await page.waitForTimeout(250); }
    ouverts.push(nom + ' : ' + effet);
  }
  note('micros de la page', micros + ' : ' + ouverts.join(' ; '));
  await page.context().close();
  // Les huit autres métiers : l'offre, son total, son PDF.
  for (const metier of ['platrier', 'carreleur', 'macon', 'sanitaire', 'menuisier', 'sols', 'paysagiste', 'autre']) {
    page = await ouvrir(browser, fenetre, PAGE + '?essai=offre&metier=' + metier);
    const total = await texte(page, '#o-total');
    const garde = ['macon', 'sanitaire'].includes(metier);
    if (garde) { await cap(page.locator('#essai'), 'e3-' + metier); }
    textes.push('--- ' + metier + ', l\'offre\n' + (await page.locator('#essai').innerText()));
    await page.getByRole('button', { name: /Voir mon offre en PDF/ }).click();
    await page.waitForTimeout(400);
    note(metier, 'total ' + total + ', PDF ' + await image(page) + ', débordement ' + JSON.stringify(await deborde(page)));
    await page.waitForTimeout(300);
    if (garde) { await cap(page.locator('#essai'), 'e4-' + metier); }
    await page.context().close();
  }
  // Réponse C2 : un prix tapé dans l'offre d'essai change le montant et le total, la ligne dit « Votre prix », le compte promet de le garder.
  for (const [nom, o] of [['e3-prix', fenetre], ['m-e3-prix', { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-CH' }]]) {
    page = await ouvrir(browser, o, PAGE + '?essai=offre&metier=macon');
    const avant = await texte(page, '#o-total');
    const champ = page.locator('.prix-u').first();
    const exemple = await champ.inputValue();
    await champ.fill('38,5');
    const pendant = await texte(page, '#o-lignes .ligne >> nth=0 >>.montant');
    await page.locator('.pas-q[data-pas="1"]').first().click();
    await page.waitForTimeout(700);
    note(nom + ', prix tapé', 'prix d\'exemple ' + exemple + ', tapé 38.5, montant ' + pendant + ', champ ' + await champ.inputValue() + ', mention « ' + await texte(page, '#o-lignes .ligne >> nth=0 >>.pris') + ' », quantité après « plus » ' + await page.locator('.qte').first().inputValue() + ', total ' + avant + ' puis ' + await texte(page, '#o-total') + ', débordement ' + JSON.stringify(await deborde(page)));
    await cap(nom === 'e3-prix' ? page.locator('#essai') : page, nom);
    if (nom === 'e3-prix') { textes.push('--- écran 3, un prix tapé\n' + (await page.locator('#essai').innerText())); }
    await page.getByRole('button', { name: /Voir mon offre en PDF/ }).click();
    await page.waitForTimeout(400);
    await page.locator('#courriel').fill('luc@morel.example');
    await page.getByRole('button', { name: 'Recevoir mon offre' }).click();
    await page.waitForTimeout(500);
    note(nom + ', écran du compte après un prix tapé', '« ' + await texte(page, '#compte-titre') + ' » « ' + await texte(page, '#compte-texte') + ' » lien ' + await page.locator('#voir-courriel').getAttribute('href'));
    if (nom === 'm-e3-prix') { await page.locator('.essai-corps').evaluate((c) => { c.scrollTop = c.scrollHeight; }); await page.waitForTimeout(300); }
    await cap(nom === 'e3-prix' ? page.locator('#essai') : page, nom === 'e3-prix' ? 'e4-envoye-prix' : 'm-e4-envoye-prix');
    if (nom === 'e3-prix') { textes.push('--- écran 4, offre envoyée, un prix tapé\n' + (await page.locator('#essai').innerText())); }
    await page.context().close();
  }
  page = await ouvrir(browser, { viewport: { width: 900, height: 900 }, locale: 'fr-CH' }, 'MAQUETTE-site-vente-courriel.html?metier=macon&courriel=luc%40morel.example&prix=mien');
  await cap(page.locator('.cadre'), 'courriel-prix');
  note('courriel après un prix tapé', '« ' + await texte(page, '[data-titre]') + ' » « ' + await texte(page, '[data-texte]') + ' » bouton vers ' + await page.locator('[data-bouton]').getAttribute('href'));
  textes.push('--- le courriel reçu, un prix tapé\n' + (await page.locator('.message').innerText()));
  await page.context().close();
  for (const [nom, o] of [['courriel', { viewport: { width: 900, height: 900 }, locale: 'fr-CH' }], ['m-courriel', { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-CH' }]]) {
    page = await ouvrir(browser, o, 'MAQUETTE-site-vente-courriel.html?metier=macon&courriel=luc%40morel.example');
    await cap(page.locator('.cadre'), nom);
    note(nom + ', le courriel reçu', 'objet « ' + await texte(page, '.entete h1') + ' », à ' + await texte(page, '[data-courriel]') + ', bouton « ' + await texte(page, '[data-bouton]') + ' » vers ' + await page.locator('[data-bouton]').getAttribute('href') + ', débordement ' + await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth));
    if (nom === 'courriel') {
      textes.push('--- le courriel reçu\n' + (await page.locator('.message').innerText()));
      await page.locator('[data-bouton]').click();
      await page.waitForTimeout(900);
      note('bouton du courriel', (await page.locator('#etat-compte').isVisible()) ? 'ouvre la page sur le compte créé, « ' + await texte(page, '#etat-compte .reponse') + ' »' : 'SANS EFFET');
    }
    await page.context().close();
  }
  await browser.close();
  // Les textes du téléphone sont les mêmes : le relevé garde le grand écran.
  fs.writeFileSync(path.join(ctl, 'textes.txt'), textes.filter((t) => !t.startsWith('--- m-')).join('\n\n') + '\n');
  fs.writeFileSync(path.join(ctl, 'releve.txt'), releve.join('\n') + '\n\nErreurs JavaScript et fichiers introuvables : ' + (erreurs.length ? '\n' + erreurs.join('\n') : 'aucun') + '\n');
  console.log(releve.join('\n'));
  console.log('Erreurs JavaScript et fichiers introuvables : ' + (erreurs.length ? '\n' + erreurs.join('\n') : 'aucun'));
})().catch((e) => { console.error('ERREUR', e.stack || e.message); process.exit(1); });

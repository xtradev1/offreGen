// Joue la démo v4 en cliquant : jaune et rouge, interrupteur, deux fenêtres, fin sans réponse, courriel groupé.
// Usage : node parcours_v4.js <MAQUETTE-relances-v4.html> <dossier des captures>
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
  const texte = async (sel, ou) => plat(await (ou || tel).locator(sel).first().innerText().catch(() => '(absent)'));
  const puces = async (ou) => (await (ou || tel).locator('.ocard .etat').allInnerTexts()).join(' / ');
  const couleurs = async () => (await tel.locator('.ocard').evaluateAll(l => l.map(c => c.classList.contains('due-j') ? 'jaune' : c.classList.contains('due') ? 'rouge' : '-'))).join(' ');
  const toast = async () => texte('.toast');
  const zero = async () => { await p.locator('#b-0').click(); n = 0; };
  const jour = async (k) => { for (let i = 0; i < k; i++) await p.locator('#b-1').click(); };
  const liste = async () => { await tel.locator('.nav [data-a="liste"]').click(); };
  const mail = async () => plat(await p.locator('#b-mail').innerText());

  console.log('0 gauche  :', await puces(vieux));
  console.log('0 droite  :', await puces(), '|', await couleurs());
  console.log('0 jour    :', await texte('#b-jour', p), '| courriel :', await mail());
  console.log('0 notif   : dans le téléphone', await tel.locator('.notif').count(), '(0 attendu)');
  await tel.locator('.filtre [data-x="afaire"]').click();
  console.log('0 à faire :', await puces(), '|', await couleurs());
  await p.locator('.essai3').screenshot({ path: sortie + '/v4-demo.png' });

  // A. L'interrupteur : on arrive sur l'offre, le suivi a son onglet.
  await zero();
  await t('[data-a="ouvrir"][data-id="1"]');
  console.log('A offre   : onglet actif', await texte('.inter [aria-pressed="true"]'), '| point rouge', await tel.locator('.inter .pt').count(), '| bandeau question', await tel.locator('.bandeau.q').count(), '| état :', await texte('.meta'));
  await tel.screenshot({ path: sortie + '/v4-offre-due.png' });
  await t('.inter [data-x="suivi"]');
  await tel.screenshot({ path: sortie + '/v4-suivi.png' });
  await t('[data-a="relancer"]'); await t('[data-a="message"]'); await t('[data-a="os-app"]');
  console.log('A message :', n, 'touchers |', await toast());
  await liste(); console.log('A liste   :', await puces());

  // B. Accepter une offre à relancer, puis toucher un prix : la fenêtre du verrou.
  await zero();
  await t('[data-a="ouvrir"][data-id="1"]'); await t('.inter [data-x="suivi"]'); await t('[data-a="accepter"]');
  console.log('B accepte :', n, 'touchers |', await toast());
  await tel.locator('.inter [data-x="offre"]').click();
  await tel.locator('[data-a="prix"]').first().click();
  console.log('B verrou  :', await texte('.feuille'));
  await tel.screenshot({ path: sortie + '/v4-verrou.png' });
  await tel.locator('.feuille [data-a="rouvrir"]').click();
  console.log('B rouvre  :', await toast(), '| onglet', await texte('.inter [aria-pressed="true"]'), '| état :', await texte('.meta'));
  await zero();
  await t('[data-a="ouvrir"][data-id="6"]');
  await tel.locator('.actionbar [data-a="verrou"]').click();
  console.log('B ligne   :', await texte('.feuille h2'));

  // C. Facturer une offre en attente : le message, puis « Accepter et facturer ».
  await zero();
  await t('[data-a="ouvrir"][data-id="4"]'); await t('.actionbar [data-a="facturer"]');
  console.log('C facture :', await texte('.feuille'));
  await tel.screenshot({ path: sortie + '/v4-facture.png' });
  await tel.locator('.feuille [data-a="fermer"]').last().click();
  console.log('C annule  :', await texte('.meta'));
  await t('.actionbar [data-a="facturer"]'); await t('[data-a="facturer-ok"]');
  console.log('C accepte :', await toast(), '|', await texte('.meta'));
  await liste(); console.log('C liste   :', await puces());

  // D. Le jaune : un prix change après l'envoi.
  await zero();
  await t('[data-a="ouvrir"][data-id="4"]');
  await tel.locator('[data-a="prix"]').first().click(); await tel.locator('[data-a="prix-plus"]').click(); await tel.locator('[data-a="prix-ok"]').click();
  console.log('D modifie :', await texte('.bandeau'), '| point jaune', await tel.locator('.inter .pt.j').count(), '| état :', await texte('.meta'));
  await liste(); console.log('D liste   :', await puces(), '|', await couleurs());
  await tel.screenshot({ path: sortie + '/v4-liste-jaune.png' });

  // E. Envoyer, puis « Pas envoyée ».
  await zero();
  await t('[data-a="ouvrir"][data-id="3"]');
  console.log('E prête   : onglets', await tel.locator('.inter').count(), '(0 attendu : jamais envoyée)');
  await t('[data-a="generer"]'); await t('[data-a="envoyer"]'); await t('[data-a="os-app"]');
  console.log('E envoi   :', n, 'touchers |', await toast());
  await tel.locator('.toast [data-a="pas-envoyee"]').click();
  console.log('E retire  :', await toast());

  // F. L'horloge, jour par jour : ce qui change dans la liste, et chaque courriel.
  await zero();
  let vu = '', courriel = await mail();
  for (let k = 1; k <= 30; k++) {
    await jour(1);
    const l = await puces(), c = await couleurs(), m = await mail();
    if (l + c !== vu || m !== courriel) {
      console.log('F', (await texte('#b-jour', p)).padEnd(28), '|', l, '|', c, m !== courriel ? '| COURRIEL : ' + m : '');
      vu = l + c; courriel = m;
    }
  }
  console.log('F gauche  :', await puces(vieux));

  // G. Le dernier rappel, après la fin de validité.
  await zero(); await jour(6);
  await t('[data-a="ouvrir"][data-id="5"]'); await t('.inter [data-x="suivi"]');
  console.log('G suivi   :', await texte('.p-etat'));
  await tel.screenshot({ path: sortie + '/v4-fin.png' });
  await t('[data-a="relancer"]');
  console.log('G message :', await texte('.feuille .message'));
  await t('[data-a="message"]'); await t('[data-a="os-app"]');
  console.log('G relance :', await toast(), '|', await texte('.p-etat'));
  await liste(); console.log('G liste   :', await puces());

  // H. Classée, puis rouverte.
  await zero(); await jour(21);
  await t('[data-a="ouvrir"][data-id="5"]'); await t('.inter [data-x="suivi"]');
  console.log('H classée :', await texte('.p-etat'), '| historique :', await texte('.fil div'));
  await t('[data-a="rouvrir"]');
  console.log('H rouvre  :', await toast(), '|', await texte('.meta'));

  // I. Les écrans figés de la page.
  const figes = p.locator('.ecrans');
  for (let i = 0; i < await figes.count(); i++) { await figes.nth(i).screenshot({ path: sortie + '/v4-figes-' + i + '.png' }); }
  await p.locator('.vie').screenshot({ path: sortie + '/v4-vie.png' });
  await p.emulateMedia({ colorScheme: 'dark' });
  await zero();
  await p.locator('.essai3').screenshot({ path: sortie + '/v4-demo-sombre.png' });
  await p.emulateMedia({ colorScheme: 'light' });

  const m = await b.newPage({ viewport: { width: 390, height: 800 } });
  m.on('pageerror', e => erreurs.push(String(e)));
  await m.goto(url);
  console.log('mobile    : largeur', await m.evaluate(() => document.documentElement.scrollWidth), '/ 390');
  // Typographie : aucune espace ordinaire devant la ponctuation haute dans le texte visible.
  console.log('espaces   :', await p.evaluate(() => (document.body.innerText.match(/ [:;!?»%]/g) || []).length), '(0 attendu)');
  console.log('erreurs JS :', erreurs.length ? erreurs.join(' ; ') : 'aucune');
  await b.close();
})();

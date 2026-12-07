// Retour 2 : le panneau « Suivi » de chaque état, capturé en 390 × 844 tactile et en 1440 × 900, thèmes clair et sombre ;
// mesures : icônes (colonne de 24 px, centre sur la première ligne du texte, écart d'1 px au plus), cibles (48, 56, 64),
// débordement, erreurs JavaScript.
const fs = require('fs');
const path = require('path');
const { BASE, PC, TELEPHONE, navigateur, contexte, surveiller } = require('./commun');
// IDS : un fichier JSON { "envoyee": 3, "prete": 4, ... }, l'offre de la base de vue mise dans chaque état (préparée hors
// du dépôt, voir RAPPORT-retours-2026-12-06.md). Usage : IDS=ids.json node suivi.js ; code 1 au premier écart.
const ids = JSON.parse(fs.readFileSync(process.env.IDS || 'ids.json', 'utf8'));
const CAPTURES = process.env.CAPTURES || path.join(__dirname, '..', 'captures-retours');
const ETATS = (process.env.ETATS || 'envoyee,prete,a_marquer,a_relancer,a_renvoyer,acceptee,refusee').split(',');
const THEMES = (process.env.THEMES || 'light,dark').split(',');

const mesurer = () => {
  const panneau = document.getElementById('suivi-offre');
  const r = (e) => e.getBoundingClientRect();
  const centre = (x) => x.top + x.height / 2;
  // Le centre de la première ligne d'un texte : la boîte de son premier caractère.
  const premiereLigne = (el) => {
    const marche = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, { acceptNode: (n) => (n.textContent.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT) });
    const t = marche.nextNode();
    if (!t) return null;
    const i = t.textContent.search(/\S/);
    const plage = document.createRange();
    plage.setStart(t, i);
    plage.setEnd(t, i + 1);
    return plage.getClientRects()[0] || null;
  };
  const icones = [];
  const groupes = [
    ['carte', panneau.querySelectorAll('.suivi-carte'), (g) => g.querySelector(':scope > b')],
    ['principal', panneau.querySelectorAll('.btn.principal'), (g) => g.querySelector(':scope > span')],
    ['reponse', panneau.querySelectorAll('.suivi-reponse .btn'), (g) => g.querySelector(':scope > span')],
    ['rangee', panneau.querySelectorAll('.rangee'), (g) => g.querySelector(':scope > span')],
  ];
  for (const [nom, liste, texteDe] of groupes) {
    for (const g of liste) {
      const texte = texteDe(g);
      const ligne = texte && premiereLigne(texte);
      const svgs = [...g.querySelectorAll(':scope > svg')];
      svgs.forEach((s, k) => {
        const b = r(s);
        icones.push({ groupe: nom, texte: (texte ? texte.textContent : '').trim().slice(0, 40), place: k === 0 ? 'gauche' : 'chevron',
          largeur: Math.round(b.width * 100) / 100, gauche: Math.round(b.left * 100) / 100,
          ecart: ligne ? Math.round(Math.abs(centre(b) - centre(ligne)) * 100) / 100 : null });
      });
    }
  }
  const cibles = [...panneau.querySelectorAll('a, button, summary')].filter((e) => e.offsetParent !== null).map((e) => {
    const b = r(e);
    const attendu = e.matches('.principal') ? 64 : (e.matches('.btn') ? 56 : 48);
    return { texte: e.textContent.trim().replace(/\s+/g, ' ').slice(0, 40), hauteur: Math.round(b.height), attendu };
  });
  const cadre = r(panneau);
  const deborde = [...panneau.querySelectorAll('*')].filter((e) => e.offsetParent !== null && r(e).right > cadre.right + 0.5).map((e) => e.tagName + '.' + e.className);
  return { icones, cibles, deborde, page: document.documentElement.scrollWidth - window.innerWidth };
};

(async () => {
  const b = await navigateur();
  const bilan = [];
  let fautes = 0;
  for (const theme of THEMES) {
    for (const [format, gabarit] of [['telephone', TELEPHONE], ['pc', PC]]) {
      const ctx = await contexte(b, { ...gabarit, colorScheme: theme });
      for (const etat of ETATS) {
        const p = await ctx.newPage();
        const erreurs = [];
        surveiller(p, erreurs);
        await p.goto(BASE + '/offres/' + ids[etat] + '/suivi');
        await p.waitForSelector('#suivi-offre:not([hidden])');
        await p.waitForTimeout(500);
        const m = await p.evaluate(mesurer);
        const nom = `suivi-${etat}-${format}-${theme}`;
        // La barre du bas reste collée : deux vues de l'écran, en haut puis au bout du panneau.
        await p.screenshot({ path: path.join(CAPTURES, nom + '-haut.png') });
        await p.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
        await p.waitForTimeout(300);
        await p.screenshot({ path: path.join(CAPTURES, nom + '-bas.png') });
        if (etat === 'envoyee' && theme === 'light') {
          await p.click('#options-avancees > summary');
          await p.waitForTimeout(400);
          // La barre du bas, collée, cacherait le bas des options : retirée pour cette seule vue.
          await p.evaluate(() => { const bas = document.querySelector('.bas'); if (bas) bas.style.display = 'none'; });
          await p.locator('#options-avancees').screenshot({ path: path.join(CAPTURES, `suivi-${etat}-${format}-${theme}-autres-options.png`) });
          const ouvert = await p.evaluate(mesurer);
          m.deborde.push(...ouvert.deborde.map((d) => 'ouvert : ' + d));
          if (ouvert.page > 0) m.page = Math.max(m.page, ouvert.page);
        }
        const mal = [
          ...m.icones.filter((i) => i.largeur !== 24 || i.ecart === null || i.ecart > 1).map((i) => `icône ${i.groupe} « ${i.texte} » ${i.place} : largeur ${i.largeur}, écart ${i.ecart}`),
          ...m.cibles.filter((c) => c.hauteur < c.attendu).map((c) => `cible « ${c.texte} » : ${c.hauteur} px < ${c.attendu}`),
          ...m.deborde.map((d) => 'déborde : ' + d),
          ...(m.page > 0 ? ['page plus large que l\'écran de ' + m.page + ' px'] : []),
          ...erreurs,
        ];
        fautes += mal.length;
        const ecartMax = Math.max(0, ...m.icones.map((i) => i.ecart || 0));
        const gauches = [...new Set(m.icones.filter((i) => i.place === 'gauche').map((i) => i.groupe + ' ' + i.gauche))];
        bilan.push(`${mal.length ? 'ROUGE' : 'VERT '} ${nom} : ${m.icones.length} icônes, écart max ${ecartMax} px, ${m.cibles.length} cibles` + (process.env.DETAIL ? `, bords gauches ${gauches.join(' | ')}` : '') + (mal.length ? '\n   ' + mal.join('\n   ') : ''));
        await p.close();
      }
      await ctx.close();
    }
  }
  await b.close();
  console.log(bilan.join('\n'));
  console.log(fautes ? fautes + ' écart(s)' : 'tout vert');
  process.exit(fautes ? 1 : 0);
})();

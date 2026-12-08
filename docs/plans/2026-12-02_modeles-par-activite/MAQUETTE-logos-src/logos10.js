// Dix logos inventés dans quatre gabarits (maquette du 2026-12-04). Les quatre en-têtes reproduisent les règles de
// public/css/document.css (Sobre, Bandeau, Latéral, Atelier) ; ils ne sortent pas de l'application.
// « auj » : la règle actuelle (250 x 50 px, 170 x 70 px dans la colonne, logo aplati sur blanc).
// « prop » : marges rognées, boîte selon la forme, logo clair posé sur la couleur du compte.
'use strict';
const fs = require('fs');
const path = require('path');
const { pathToFileURL } = require('url');
const ICI = __dirname;

const FACES = [['Roboto', 'roboto', [400, 700]], ['Archivo', 'archivo', [700, 800]], ['Barlow Condensed', 'barlow-condensed', [500, 700]], ['Source Serif 4', 'source-serif-4', [400, 600]]];
const POLICES = FACES.map(([f, n, g]) => g.map(x => `@font-face{font-family:"${f}";font-weight:${x};src:url("../fonts/${n}-${x}.ttf")}`).join('')).join('')
  + '@font-face{font-family:"Source Serif 4";font-style:italic;font-weight:600;src:url("../fonts/source-serif-4-600-italic.ttf")}';

const svg = (w, h, fond, dedans) => ({ w, h, src: 'data:image/svg+xml;base64,' + Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}">${fond ? `<rect width="${w}" height="${h}" fill="${fond}"/>` : ''}${dedans}</svg>`).toString('base64') });
const mot = (x, y, t, taille, c, o = '') => `<text x="${x}" y="${y}" font-family="Arial, Helvetica, sans-serif" font-weight="700" font-size="${taille}" fill="${c}" ${o}>${t}</text>`;
const serif = (x, y, t, taille, c, o = '') => `<text x="${x}" y="${y}" font-family="Georgia, serif" font-weight="700" font-size="${taille}" fill="${c}" ${o}>${t}</text>`;
const N = '#1b1f24';

// Les dessins, chacun dans son cadre exact (sans marge).
const morel = c => `<rect x="4" y="14" width="92" height="92" rx="10" fill="${c}"/><path d="M26 82V40l24 26 24-26v42" fill="none" stroke="#fff" stroke-width="11"/>` + mot(118, 82, 'Peinture Morel', 62, N);
const vallon = c => serif(2, 54, 'MENUISERIE DU VALLON', 47, c, 'textLength="636" lengthAdjust="spacingAndGlyphs"');
const sorbier = c => `<path d="M110 14l96 196H14z" fill="${c}"/><path d="M110 96l66 114H44z" fill="#fff" opacity=".45"/>` + mot(232, 104, 'Jardins', 76, N) + mot(232, 190, 'Sorbier', 76, c);
const bc = c => `<rect width="240" height="240" rx="34" fill="${c}"/>` + mot(38, 162, 'BC', 118, '#fff');
const rond = c => `<circle cx="120" cy="120" r="118" fill="${c}"/><circle cx="120" cy="120" r="98" fill="none" stroke="#fff" stroke-width="5"/><path d="M120 50l52 96H68z" fill="#fff"/><rect x="110" y="146" width="20" height="34" fill="#fff"/>`;
const tour = c => `<path d="M30 150V40l50-36 50 36v110z" fill="${c}"/><rect x="62" y="70" width="36" height="46" fill="#fff"/>` + mot(80, 192, 'TOITURES', 31, N, 'text-anchor="middle"') + mot(80, 232, 'FAVRE', 40, c, 'text-anchor="middle"');
const pivoine = c => `<circle cx="42" cy="42" r="40" fill="${c}"/><circle cx="78" cy="78" r="40" fill="${c}" opacity=".45"/>` + mot(140, 84, 'Studio Pivoine', 66, N);
const goutte = c => `<path d="M120 6c56 76 84 116 84 152a84 84 0 0 1-168 0C36 122 64 82 120 6z" fill="${c}"/>`;
const clair = (c1, c2) => `<circle cx="120" cy="92" r="76" fill="${c2}"/><path d="M120 16a76 76 0 0 0 0 152z" fill="${c1}"/>` + mot(120, 224, 'Blanc Conseil', 33, '#fff', 'text-anchor="middle"');
const sombre = () => `<rect width="600" height="200" fill="#16263D"/><rect x="34" y="50" width="100" height="100" fill="none" stroke="#E8B34B" stroke-width="10"/>` + mot(164, 92, 'ÉLECTRICITÉ', 50, '#fff') + mot(164, 150, 'RICHARD', 50, '#E8B34B');
const dans = (dessin, x, y, e) => `<g transform="translate(${x} ${y}) scale(${e})">${dessin}</g>`;

const LOGOS = [
  { k: '01-large', titre: 'Logo large, emblème et nom', ent: 'Peinture Morel Sàrl', lieu: ['Rue de l’Exemple 12', '2800 Delémont'], c: '#1E6B34', auj: svg(600, 120, '#fff', morel('#1E6B34')) },
  { k: '02-tres-large', titre: 'Logo très large, texte seul', ent: 'Menuiserie du Vallon SA', lieu: ['Rue de l’Exemple 4', '2740 Moutier'], c: '#754C25', auj: svg(640, 70, '#fff', vallon('#754C25')) },
  { k: '03-deux-pour-un', titre: 'Logo intermédiaire, nom sur deux lignes', ent: 'Jardins Sorbier Sàrl', lieu: ['Rue de l’Exemple 18', '2854 Bassecourt'], c: '#3E6B1F', auj: svg(560, 224, '#fff', sorbier('#3E6B1F')) },
  { k: '04-carre', titre: 'Logo carré plein', ent: 'Blanc Conseil Sàrl', lieu: ['Rue de l’Exemple 30', '2000 Neuchâtel'], c: '#1D4E89', auj: svg(240, 240, '#fff', bc('#1D4E89')) },
  { k: '05-rond', titre: 'Logo rond, sans nom', ent: 'Paysages Tilleul Sàrl', lieu: ['Rue de l’Exemple 3', '2900 Porrentruy'], c: '#0C616D', auj: svg(240, 240, '#fff', rond('#0C616D')) },
  { k: '06-hauteur', titre: 'Logo en hauteur', ent: 'Toitures Favre SA', lieu: ['Rue de l’Exemple 9', '2350 Saignelégier'], c: '#973127', auj: svg(160, 240, '#fff', tour('#973127')) },
  { k: '07-marges-large', titre: 'Logo large exporté avec des marges blanches', ent: 'Studio Pivoine Sàrl', lieu: ['Rue de l’Exemple 7', '2900 Porrentruy'], c: '#8E2A5B',
    auj: svg(600, 240, '#fff', dans(pivoine('#8E2A5B'), 132, 88, .55)), prop: svg(610, 120, '#fff', pivoine('#8E2A5B')) },
  { k: '08-marges-carre', titre: 'Emblème perdu au milieu d’un carré blanc', ent: 'Sanitaire Girard Sàrl', lieu: ['Rue de l’Exemple 21', '2800 Delémont'], c: '#1565A8',
    auj: svg(240, 240, '#fff', dans(goutte('#1565A8'), 66, 66, .45)), prop: svg(168, 240, '#fff', dans(goutte('#1565A8'), -36, -6, 1)) },
  { k: '09-blanc', titre: 'Logo blanc sur fond transparent', ent: 'Blanc Conseil Sàrl', lieu: ['Rue de l’Exemple 30', '2000 Neuchâtel'], c: '#1D4E89',
    refuse: true, auj: svg(240, 240, '#fff', clair('#fff', '#fff')), prop: svg(240, 240, '#1D4E89', clair('#fff', '#9DB4D3')) },
  { k: '10-fond-sombre', titre: 'Logo livré sur son fond sombre', ent: 'Électricité Richard SA', lieu: ['Rue de l’Exemple 15', '2610 Saint-Imier'], c: '#16263D', auj: svg(600, 200, null, sombre()) },
];

// Les boîtes. Aujourd'hui : une seule par gabarit. Proposé : selon le rapport largeur / hauteur du logo rogné.
const BOITE = {
  auj: { sobre: () => [250, 50], bandeau: () => [250, 50], lateral: () => [170, 70], atelier: () => [250, 50] },
  prop: {
    sobre: r => r >= 6 ? [300, 50] : r >= 3 ? [250, 50] : r >= 1.5 ? [190, 64] : [114, 76],
    bandeau: r => r >= 6 ? [280, 50] : r >= 3 ? [250, 50] : r >= 1.5 ? [190, 64] : [114, 76],
    lateral: r => r >= 3 ? [170, 70] : r >= 1.5 ? [170, 90] : [120, 110],
    // Atelier : le logo et la ligne des coordonnées partagent 74 px. Plus haut, l'adresse du client descend.
    atelier: r => r >= 6 ? [300, 50] : [250, 50],
  },
};

const CSS = `${POLICES}
html,body{margin:0;background:#fff}
body{width:794px;font:12px/1.45 Roboto,Arial,sans-serif;color:#1b1f24}
.et{height:26px;line-height:26px;padding:0 12px;background:#2c3138;color:#fff;font:700 11px/26px Roboto,Arial,sans-serif;letter-spacing:.08em;text-transform:uppercase}
.tu{position:relative;overflow:hidden;background:#fff;border-bottom:1px solid #d9dde2}
.tu *{box-sizing:content-box}
.doc{position:relative;width:794px;padding:46px 0 0}
table{border-collapse:collapse}td{vertical-align:top;padding:0}
.doc-in{padding:0 64px}
.doc-haut{min-height:79px}
table.doc-tete{width:100%}.doc-tete td+td{text-align:right}
.doc-logo{display:block}
.doc-nom{font:800 19px/1.2 Archivo,Arial,sans-serif;color:#1b1f24}.l-carte .doc-nom{font-size:21px;line-height:1.1}.a .doc-nom{font:600 21px/1.2 "Source Serif 4",Georgia,serif}
.doc-coord{font-size:10.5px;line-height:1.5;color:#4b525b}.doc-coord b{color:#1b1f24;font-size:12px}
.doc-adresse{margin:0 0 0 382px;font-size:12.5px;line-height:1.5;height:70px}
.doc-lab{font-size:9px;text-transform:uppercase;letter-spacing:.07em;color:#4b525b;margin-bottom:2px}
.s-filet{height:3px;margin:14px 0 37px}.s-titre{font:700 22px/1.2 Roboto,Arial,sans-serif;margin-top:8px}.s-objet{font-size:14px;font-weight:700;margin-top:6px}
.b-bande{position:relative;height:112px;margin-top:-46px}
.b-carte{position:absolute;left:64px;top:0;max-width:280px;height:82px;padding:30px 18px 14px;background:#fff;border-bottom:4px solid}
.b-bande .doc-coord{position:absolute;right:64px;top:22px;text-align:right;color:#fff}.b-bande .doc-coord b{color:#fff}
.b-in{padding:70px 64px 0}.b-in .doc-adresse{height:66px}
.b-sur{font:700 40px/1 "Barlow Condensed",Arial,sans-serif;text-transform:uppercase;letter-spacing:.02em}.b-sur span{font-size:22px;font-weight:500;color:#1b1f24;letter-spacing:0}
.l-col{position:absolute;left:0;top:0;bottom:0;width:208px;color:#fff}
.l-carte{background:#fff;padding:46px 18px 20px;border-bottom:5px solid #1b1f24}
.l-bloc{padding:18px 20px 0;font-size:11px;line-height:1.5}.l-bloc .doc-lab{color:#fff;font-size:8.5px;letter-spacing:.12em;border-bottom:1px solid #fff;padding-bottom:3px;margin-bottom:5px}
.l-gros{font:800 26px/1.05 Archivo,Arial,sans-serif}
.l-in{margin-left:208px;padding:4px 56px 0 36px}.l-in .doc-adresse{margin:132px 0 0 202px;height:84px}
.l-titre{font:700 22px/1.2 Archivo,Arial,sans-serif}
.a{font-family:"Source Serif 4",Georgia,serif;font-size:12.5px}
.a .doc-in{padding:0 76px}.a .doc-haut{min-height:74px}.a-centre{text-align:center}.a-centre .doc-logo{margin:0 auto}
.a-ligne{text-align:center;font-size:10.5px;color:#4b525b;margin-top:8px;letter-spacing:.02em}
.a-double{border-top:3px double;margin:14px 0 45px}
table.a-tet{width:100%}.a-tet td{width:50%}.a .doc-adresse{margin-left:49px}
.a-titre{font:italic 600 40px/1 "Source Serif 4",Georgia,serif}.a-num{font-size:13px;color:#4b525b;margin-top:4px}`;

const CLIENT = 'Famille Exemple<br>Chemin des Essais 4<br>1700 Fribourg';
const coord = L => `<b>${L.ent}</b><br>${L.lieu.join('<br>')}<br>032 000 00 01<br>info@entreprise.example`;
const GABARITS = {
  sobre: { nom: 'Sobre, et les gabarits à en-tête courant', h: 262, corps: (L, img) => `<div class="doc"><div class="doc-in"><div class="doc-haut"><table class="doc-tete"><tr><td>${img}</td><td class="doc-coord">${coord(L)}</td></tr></table></div>
<div class="s-filet" style="background:${L.c}"></div><div class="doc-adresse">${CLIENT}</div><div class="s-titre" style="color:${L.c}">Offre n° 42</div><div class="s-objet">Objet de l’offre</div></div></div>` },
  bandeau: { nom: 'Bandeau : cartouche blanc sur la bande', h: 300, corps: (L, img) => `<div class="doc"><div class="b-bande" style="background:${L.c}"><div class="b-carte" style="border-color:${L.c}">${img}</div><div class="doc-coord">${coord(L)}</div></div>
<div class="b-in"><div class="doc-adresse">${CLIENT}</div><div class="b-sur" style="color:${L.c}">Offre <span>n° 42</span></div></div></div>` },
  lateral: { nom: 'Latéral : carte blanche en tête de la colonne', h: 330, corps: (L, img) => `<div class="doc" style="height:284px"><div class="l-col" style="background:${L.c}"><div class="l-carte">${img}</div>
<div class="l-bloc"><div class="doc-lab">Offre</div><div class="l-gros">42</div></div><div class="l-bloc"><div class="doc-lab">Date</div>04.12.2026</div></div>
<div class="l-in"><div class="doc-adresse">${CLIENT}</div><div class="l-titre">Objet de l’offre</div></div></div>` },
  atelier: { nom: 'Atelier : logo centré', h: 262, corps: (L, img) => `<div class="doc a"><div class="doc-in"><div class="doc-haut"><div class="a-centre">${img}</div><div class="a-ligne">${L.lieu.join(' · ')} · 032 000 00 01 · info@entreprise.example</div></div>
<div class="a-double" style="border-color:${L.c}"></div><table class="a-tet"><tr><td><div class="a-titre" style="color:${L.c}">Offre</div><div class="a-num">n° 42</div></td><td><div class="doc-adresse">${CLIENT}</div></td></tr></table></div></div>` },
};

(async () => {
  const pw = require(process.env.MK_PLAYWRIGHT);
  const nav = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const page = await nav.newPage({ viewport: { width: 794, height: 1300 }, deviceScaleFactor: 900 / 794 });
  const releve = {};
  let rouge = 0;
  for (const L of LOGOS) {
    releve[L.k] = {};
    for (const mode of ['auj', 'prop']) {
      const l = mode === 'prop' && L.prop ? L.prop : L.auj, r = l.w / l.h;
      const tuiles = Object.entries(GABARITS).map(([g, G]) => {
        const [bw, bh] = BOITE[mode][g](r);
        // Réponses de Xavier du 2026-12-04 : un logo plus bas que 50 px se centre dans cette hauteur ; dans Latéral, un logo
        // plus étroit que la carte se centre ; un logo clair est refusé, la feuille porte alors le nom de l'entreprise.
        const h = Math.min(bh, bw / r), marge = mode === 'prop' && g !== 'lateral' && h < 50 ? (50 - h) / 2 : 0; // en marge intérieure d'une enveloppe : une marge extérieure fusionne avec celle de l'en-tête et déplace l'adresse (constaté sur Atelier)
        const centre = mode === 'prop' && g === 'lateral' ? 'margin-left:auto;margin-right:auto;' : '';
        const img = mode === 'prop' && L.refuse ? `<span class="doc-nom">${L.ent}</span>` : `${marge ? `<div style="padding:${marge}px 0">` : ''}<img class="doc-logo" style="max-width:${bw}px;max-height:${bh}px;${centre}" src="${l.src}" alt="">${marge ? '</div>' : ''}`;
        return `<div class="et">${G.nom}</div><div class="tu" data-g="${g}" style="height:${G.h}px">${G.corps(L, img)}</div>`;
      }).join('');
      const html = `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>${L.k}</title><style>${CSS}</style></head><body>${tuiles}</body></html>`;
      if ([0x2013, 0x2014].some(c => html.includes(String.fromCharCode(c)))) throw new Error('tiret long dans ' + L.k);
      const f = path.join(ICI, 'feuilles', `logos10-${L.k}-${mode}.html`);
      fs.writeFileSync(f, html, 'utf8');
      await page.goto(pathToFileURL(f).href);
      await page.evaluate(() => document.fonts.ready);
      const m = await page.evaluate(() => [...document.querySelectorAll('.tu')].map(t => {
        const o = t.getBoundingClientRect(), i = t.querySelector('.doc-logo, .doc-nom'), b = i.getBoundingClientRect(), a = t.querySelector('.doc-adresse').getBoundingClientRect();
        return { g: t.dataset.g, w: Math.round(b.width), h: Math.round(b.height), adrHaut: Math.round(a.top - o.top), adrGauche: Math.round(a.left), charge: i.tagName !== 'IMG' || i.naturalWidth > 0, haut: Math.round(b.top - o.top), milieu: Math.round((b.left + b.right) / 2), deborde: b.right > 794 || b.bottom > o.bottom };
      }));
      releve[L.k][mode] = m;
      const haut = await page.evaluate(() => document.body.scrollHeight);
      await page.screenshot({ path: path.join(ICI, 'img', `logos10-${L.k}-${mode}.jpg`), type: 'jpeg', quality: 84, clip: { x: 0, y: 0, width: 794, height: haut } });
    }
    const a = releve[L.k].auj, p = releve[L.k].prop;
    const bouge = a.filter((x, i) => x.adrHaut !== p[i].adrHaut || x.adrGauche !== p[i].adrGauche).map(x => x.g);
    const mal = [...a, ...p].filter(x => !x.charge || x.deborde).length;
    if (bouge.length || mal) rouge++;
    console.log(`${bouge.length || mal ? 'ÉCHEC' : 'TIENT'} ${L.k.padEnd(16)} ` + a.map((x, i) => `${x.g} ${x.w}x${x.h} > ${p[i].w}x${p[i].h} (adresse ${x.adrHaut},${x.adrGauche} ; haut ${x.haut} > ${p[i].haut}, milieu ${p[i].milieu})`).join(' · ') + (bouge.length ? ` · ADRESSE DÉPLACÉE : ${bouge}` : '') + (mal ? ` · ${mal} image non chargée ou hors cadre` : ''));
  }
  fs.writeFileSync(path.join(ICI, 'logos10-releve.json'), JSON.stringify(releve), 'utf8');
  await nav.close();
  process.exit(rouge ? 1 : 0);
})();

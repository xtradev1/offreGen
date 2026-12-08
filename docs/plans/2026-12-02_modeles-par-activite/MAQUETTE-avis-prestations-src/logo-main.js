
// ---------- Essai des logos (2026-12-04) : l'en-tête de la feuille avec cinq formes de logo ----------
// « auj » reproduit la règle de public/css/document.css (.doc-logo : 50 px de haut, 250 px de large au plus) sur un
// logo aplati sur blanc (TraitementLogo). « prop » : marges rognées, taille selon la forme, logo clair sur la couleur.
const C = '#1D4E89';
const demi = (x, y, r, c, c2) => `<circle cx="${x}" cy="${y}" r="${r}" fill="${c2}"/><path d="M${x} ${y - r}a${r} ${r} 0 0 0 0 ${2 * r}z" fill="${c}"/>`;
const svg = (w, h, fond, dedans) => ({ w, h, src: 'data:image/svg+xml;base64,' + Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}">${fond ? `<rect width="${w}" height="${h}" fill="${fond}"/>` : ''}${dedans}</svg>`).toString('base64') });
const mot = (x, y, t, taille, c) => `<text x="${x}" y="${y}" font-family="Arial, Helvetica, sans-serif" font-weight="700" font-size="${taille}" fill="${c}">${t}</text>`;
const large = c => demi(60, 60, 56, c, '#9DB4D3') + mot(140, 82, 'Blanc Conseil', 66, '#1b1f24');
const LOGOS = {
  large: { nom: 'Logo large (5 pour 1)', auj: svg(600, 120, '#fff', large(C)), prop: svg(600, 120, '#fff', large(C)) },
  carre: { nom: 'Logo carré', auj: svg(240, 240, '#fff', `<rect x="4" y="4" width="232" height="232" rx="34" fill="${C}"/>` + mot(42, 158, 'BC', 112, '#fff')), },
  haut: { nom: 'Logo en hauteur (2 pour 3)', auj: svg(160, 240, '#fff', demi(80, 82, 76, C, '#9DB4D3') + mot(18, 198, 'BLANC', 36, '#1b1f24') + mot(4, 234, 'CONSEIL', 36, '#1b1f24')) },
  marges: { nom: 'Logo exporté avec de larges marges blanches', auj: svg(600, 240, '#fff', `<g transform="translate(150 90) scale(.5)">${large(C)}</g>`), prop: svg(600, 120, '#fff', large(C)) },
  clair: { nom: 'Logo blanc sur fond transparent (fait pour un site sombre)', auj: svg(240, 240, '#fff', demi(120, 96, 80, '#fff', '#fff') + mot(22, 226, 'Blanc Conseil', 30, '#fff')),
    prop: svg(240, 240, C, demi(120, 96, 74, '#fff', '#9DB4D3') + mot(22, 222, 'Blanc Conseil', 30, '#fff')) },
};
LOGOS.carre.prop = LOGOS.carre.auj; LOGOS.haut.prop = LOGOS.haut.auj;
// La règle proposée : la boîte dépend du rapport largeur / hauteur du logo rogné.
const boite = l => { const r = l.w / l.h; return r >= 3 ? [250, 50] : r >= 1.5 ? [190, 64] : [114, 76]; };

(async () => {
  const m = MODELES.proposition, pw = require(process.env.MK_PLAYWRIGHT);
  const nav = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const page = await nav.newPage({ viewport: { width: 794, height: 1123 }, deviceScaleFactor: 900 / 794 });
  for (const [k, l] of Object.entries(LOGOS)) for (const mode of ['auj', 'prop']) {
    const [bw, bh] = mode === 'auj' ? [250, 50] : boite(l.prop);
    const d = { ...m.d, c: m.c, logoHtml: `<img class="doc-logo" style="display:block;max-width:${bw}px;max-height:${bh}px" src="${l[mode].src}" alt="">` };
    const html = `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>${k}</title><style>${POLICES}${BASE}${m.css}</style></head><body>`
      + `<div class="doc m-proposition serre" style="--c:${d.c};--t:${teinte(d.c, 0.9)}"><div class="doc-flux">${m.corps(d)}</div>${adresse(d)}${pied(d)}</div></body></html>`;
    const f = path.join(ICI, 'feuilles', `logo-${k}-${mode}.html`);
    fs.writeFileSync(f, html, 'utf8');
    await page.goto(pathToFileURL(f).href);
    await page.evaluate(() => document.fonts.ready);
    const r = await page.evaluate(() => { const b = document.querySelector('.doc-logo').getBoundingClientRect(), a = document.querySelector('.doc-adresse').getBoundingClientRect(), h = document.querySelector('.doc-haut').getBoundingClientRect(); return { w: Math.round(b.width), h: Math.round(b.height), bas: Math.round(b.bottom), haut: Math.round(h.bottom), adr: Math.round(a.top), nat: document.querySelector('.doc-logo').naturalWidth }; });
    console.log(`${k.padEnd(7)} ${mode.padEnd(4)} boîte ${bw}x${bh} · logo affiché ${r.w}x${r.h} px · bas du logo ${r.bas}, bas de l'en-tête ${r.haut}, adresse à ${r.adr} · image chargée ${r.nat > 0}`);
    await page.screenshot({ path: path.join(ICI, 'img', `logo-${k}-${mode}.jpg`), type: 'jpeg', quality: 86, clip: { x: 0, y: 0, width: 794, height: 330 } });
  }
  await nav.close();
})();

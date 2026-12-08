// Feuilles des douze nouveaux modèles (maquette du 2026-12-02). Chaque feuille : une page HTML de 794 x 1123 px,
// polices du document (public/fonts), tableaux seulement, comme le veut dompdf. Puis capture et mesures.
'use strict';
const fs = require('fs');
const path = require('path');
const { pathToFileURL } = require('url');
const ICI = __dirname;

// ---------- Outils ----------
const M = n => { const [a, b] = (Math.round(n * 100) / 100).toFixed(2).split('.'); return a.replace(/\B(?=(\d{3})+(?!\d))/g, '’') + '.' + b; };
const Q = q => Number.isInteger(q) ? String(q) : q.toFixed(2);
const U = (q, u) => q >= 2 && (u === 'forfait' || u === 'jour') ? u + 's' : u;
const rvb = h => [1, 3, 5].map(i => parseInt(h.substr(i, 2), 16));
const teinte = (h, blanc) => '#' + rvb(h).map(c => Math.round(c + (255 - c) * blanc).toString(16).padStart(2, '0')).join('');
const li = a => a.map(x => `<li>${x}</li>`).join('');

function calculer(d) {
  d.groupes.forEach(g => { g.total = g.lignes.reduce((s, l) => s + l.q * l.pu, 0); });
  const ht = d.groupes.reduce((s, g) => s + g.total, 0);
  const tva = Math.round(ht * 8.1) / 100;
  const ttc = Math.round((ht + tva) * 20) / 20;
  d.t = { ht, tva, ttc, arrondi: Math.round((ttc - ht - tva) * 100) / 100 };
  return d;
}

// ---------- Les cinq offres inventées (lignes et prix du catalogue de l'application) ----------
const L = (des, q, u, pu, variante) => ({ des, q, u, pu, variante });
const INFO = calculer({
  ent: 'Morel Informatique Sàrl', nom: 'Morel Informatique', sous: 'Postes · Réseau · Web', coord: ['Rue de l’Exemple 12', '2800 Delémont'], tel: '032 000 00 01',
  mail: 'info@morel-informatique.example', localite: 'Delémont', contact: 'Luc Morel', ide: 'CHE-000.000.000', iban: 'CH00 0000 0000 0000 0000 0',
  svg: c => `<svg width="34" height="34" viewBox="0 0 34 34"><rect width="22" height="22" fill="${c}"/><rect x="12" y="12" width="22" height="22" fill="${c}" opacity=".45"/></svg>`,
  client: ['Cabinet Exemple SA', 'Chemin des Essais 4', '1700 Fribourg'], numero: 42, date: '02.12.2026', valable: '01.01.2027',
  objet: 'Nouveaux postes, messagerie et site', motDebut: 'Début', debut: 'janvier 2027', duree: '6 semaines', detail: 'Détail des prestations',
  avant: 'Vos six postes arrivent en fin de vie et la messagerie est encore hébergée au bureau. Cette offre couvre le remplacement des postes, la migration de la messagerie, un nouveau site et la maintenance de l’ensemble pendant douze mois.',
  paiement: '30&nbsp;% à la commande, 40&nbsp;% à mi-mandat, 30&nbsp;% à la clôture', fin: 'Clôture&nbsp;: mise en service des postes et du site, confirmée par écrit.', nonCompris: ['Licences des logiciels', 'Matériel (postes, écrans)'],
  groupes: [
    { nom: 'Conseil', lignes: [L('Analyse des besoins et cahier des charges', 1, 'forfait', 900), L('Heure de conseil', 4, 'h', 160)] },
    { nom: 'Installation', lignes: [L('Installation d’un poste de travail', 6, 'pce', 250), L('Migration de la messagerie, par boîte', 8, 'pce', 90)] },
    { nom: 'Développement', lignes: [L('Site vitrine, cinq pages', 1, 'forfait', 3500), L('Journée de développement', 2, 'jour', 1100)] },
    { nom: 'Maintenance', lignes: [L('Maintenance et mises à jour', 12, 'mois', 180), L('Sauvegarde externalisée', 12, 'mois', 45)] },
  ],
  options: [L('Sauvegarde locale sur un NAS, fourni et installé', 1, 'forfait', 1200)],
});
const CONSEIL = calculer({
  ent: 'Blanc Conseil Sàrl', nom: 'Blanc Conseil', sous: 'Organisation · Accueil', coord: ['Rue de l’Exemple 30', '2000 Neuchâtel'], tel: '032 000 00 11',
  mail: 'info@blanc-conseil.example', localite: 'Neuchâtel', contact: 'Claire Blanc', ide: 'CHE-000.000.000', iban: 'CH00 0000 0000 0000 0000 0',
  svg: c => `<svg width="34" height="34" viewBox="0 0 34 34"><circle cx="17" cy="17" r="17" fill="${c}" opacity=".45"/><path d="M17 0a17 17 0 0 0 0 34z" fill="${c}"/></svg>`,
  client: ['Fondation Exemple', 'Route du Modèle 21', '2800 Delémont'], numero: 42, date: '02.12.2026', valable: '01.01.2027',
  objet: 'État des lieux de l’accueil et plan d’action', motDebut: 'Début', debut: 'février 2027', duree: 'trois mois', detail: 'Détail des prestations',
  avant: 'À la suite de notre échange du 26 novembre, voici notre offre pour l’état des lieux de votre accueil, deux ateliers avec votre équipe et le plan d’action qui en découle.',
  paiement: '40&nbsp;% à la commande, solde à la remise du rapport, à 30 jours', nonCompris: ['Location de la salle des ateliers', 'Repas des participants'],
  groupes: [
    { nom: 'Diagnostic', lignes: [L('Entretien de cadrage', 1, 'forfait', 450), L('État des lieux et rapport', 1, 'forfait', 2400)] },
    { nom: 'Ateliers', lignes: [L('Préparation d’un atelier', 2, 'forfait', 600), L('Animation d’un atelier, demi-journée', 2, 'forfait', 1200)] },
    { nom: 'Accompagnement', lignes: [L('Journée de conseil', 3, 'jour', 1500), L('Heure de conseil', 6, 'h', 180)] },
    { nom: 'Livrables', lignes: [L('Rédaction du rapport final', 1, 'forfait', 1200)] },
  ],
});
const MARKETING = calculer({
  ent: 'Studio Pivoine Sàrl', nom: 'Studio Pivoine', sous: 'Identité · Contenus', coord: ['Rue de l’Exemple 7', '2900 Porrentruy'], tel: '032 000 00 21',
  mail: 'bonjour@studio-pivoine.example', localite: 'Porrentruy', contact: 'Inès Pivoine', ide: 'CHE-000.000.000', iban: 'CH00 0000 0000 0000 0000 0',
  svg: c => `<svg width="34" height="34" viewBox="0 0 34 34"><circle cx="11" cy="11" r="11" fill="${c}"/><circle cx="23" cy="23" r="11" fill="${c}" opacity=".45"/></svg>`,
  client: ['Boulangerie Exemple', 'Rue du Test 9', '2800 Delémont'], numero: 42, date: '02.12.2026', valable: '01.01.2027',
  objet: 'Nouvelle identité et lancement', motDebut: 'Début', debut: 'mi-janvier 2027', duree: 'quatre mois', detail: 'Détail des prestations',
  avant: '', paiement: '40&nbsp;% à la commande, 30&nbsp;% à mi-mandat, 30&nbsp;% à la clôture', fin: 'Clôture&nbsp;: remise des fichiers définitifs, au terme des trois mois de gestion des réseaux.', nonCompris: ['Impression des supports', 'Budget publicitaire'],
  groupes: [
    { nom: 'Stratégie', lignes: [L('Plan de communication', 1, 'forfait', 2400)] },
    { nom: 'Création', lignes: [L('Logo et identité visuelle', 1, 'forfait', 2800), L('Flyer ou affiche, création', 2, 'pce', 450)] },
    { nom: 'Contenus', lignes: [L('Reportage photo, demi-journée', 1, 'forfait', 900), L('Rédaction d’un article', 3, 'pce', 350)] },
    { nom: 'Réseaux sociaux', lignes: [L('Gestion des réseaux sociaux', 3, 'mois', 1500)] },
  ],
  options: [L('Lettre d’information, création et envoi', 3, 'pce', 400)],
});
const PAYSAGE = calculer({
  ent: 'Paysages Tilleul Sàrl', nom: 'Paysages Tilleul', sous: 'Jardins · Aménagements', coord: ['Rue de l’Exemple 3', '2900 Porrentruy'], tel: '032 000 00 31',
  mail: 'info@paysages-tilleul.example', localite: 'Porrentruy', contact: 'Hugo Tilleul', ide: 'CHE-000.000.000', iban: 'CH00 0000 0000 0000 0000 0',
  svg: c => `<svg width="34" height="34" viewBox="0 0 34 34"><path d="M2 32C2 13 13 2 32 2c0 19-11 30-30 30z" fill="${c}"/><path d="M2 32L20 14" stroke="#fff" stroke-width="2"/></svg>`,
  client: ['Famille Exemple', 'Chemin des Essais 4', '1700 Fribourg'], numero: 42, date: '02.12.2026', valable: '01.01.2027',
  objet: 'Aménagement du jardin', lieu: 'Rue du Test 9, 2900 Porrentruy', surPlace: 'Mme Exemple, 079 000 00 00', acces: 'Portail de 1,20 m, sans passage pour une machine',
  motDebut: 'Début des travaux', debut: 'mars 2027', duree: '5 jours ouvrables', detail: 'Détail des travaux',
  avant: '', paiement: '30&nbsp;% à la commande, solde à 30 jours dès la fin des travaux', nonCompris: ['Évacuation des terres excédentaires', 'Arrosage après la plantation'],
  groupes: [
    { nom: 'Devant la maison', lignes: [L('Allée en pavés, fournie et posée', 18, 'm²', 180), L('Bordure, fournie et posée', 14, 'm', 48)] },
    { nom: 'Terrasse', lignes: [L('Surface en gravier, fournie et posée', 22, 'm²', 85), L('Arbuste, fourni et planté', 6, 'pce', 65)] },
    { nom: 'Pelouse', lignes: [L('Gazon en rouleau, fourni et posé', 120, 'm²', 30, L('Semis de gazon, préparation comprise', 120, 'm²', 10))] },
    { nom: 'Haie nord', lignes: [L('Taille de haie, jusqu’à 2 m de haut', 35, 'm', 15)] },
  ],
  options: [L('Arrosage automatique de la pelouse', 1, 'forfait', 1850)],
});
const ENTRETIEN = calculer({
  ent: 'Jardins Sorbier Sàrl', nom: 'Jardins Sorbier', sous: 'Entretien · Taille', coord: ['Rue de l’Exemple 18', '2854 Bassecourt'], tel: '032 000 00 41',
  mail: 'info@jardins-sorbier.example', localite: 'Bassecourt', contact: 'Anne Sorbier', ide: 'CHE-000.000.000', iban: 'CH00 0000 0000 0000 0000 0',
  svg: c => `<svg width="34" height="34" viewBox="0 0 34 34"><path d="M17 0l13 22H4z" fill="${c}"/><path d="M17 10l15 24H2z" fill="${c}" opacity=".45"/></svg>`,
  client: ['Régie Exemple SA', 'Avenue des Essais 30', '2000 Neuchâtel'], numero: 42, date: '02.12.2026', valable: '01.01.2027',
  objet: 'Entretien des extérieurs, saison 2027', lieu: 'Rue du Test 9, 2900 Porrentruy', surPlace: 'M. Essai, concierge, 079 000 00 00', acces: 'Local à outils au sous-sol, clé chez le concierge',
  motDebut: 'Début des travaux', debut: 'mars 2027', duree: 'de mars à novembre', detail: 'Détail des travaux',
  avant: '', paiement: 'en trois factures, fin mai, fin août et fin novembre, à 30 jours', nonCompris: ['Arrosage', 'Déneigement'],
  groupes: [
    { nom: 'Printemps', lignes: [L('Taille d’arbuste', 12, 'pce', 45), L('Semis de gazon, préparation comprise', 40, 'm²', 10)] },
    { nom: 'Été', lignes: [L('Tonte du gazon, jusqu’à 300 m²', 10, 'forfait', 90), L('Heure de jardinier', 8, 'h', 85)] },
    { nom: 'Automne', lignes: [L('Taille de haie, jusqu’à 2 m de haut', 60, 'm', 15), L('Évacuation des déchets verts', 2, 'forfait', 80)] },
    { nom: 'Toute la saison', lignes: [L('Déplacement', 14, 'forfait', 60)] },
  ],
});

// ---------- Blocs communs (les mêmes que templates/document/_blocs.html.twig) ----------
const logo = d => `<table class="lg"><tr><td class="lg-i">${d.svg(d.c)}</td><td><span class="doc-nom">${d.nom}</span><div class="lg-s">${d.sous}</div></td></tr></table>`;
const coord = d => `<b>${d.ent}</b><br>${d.coord.join('<br>')}<br>${d.tel}<br>${d.mail}`;
const tete = d => `<div class="doc-haut"><table class="doc-tete"><tr><td>${logo(d)}</td><td class="doc-coord">${coord(d)}</td></tr></table></div>`;
const cases = (d, liste) => `<table class="doc-infos"><tr>${liste.map(([a, b]) => `<td><div class="doc-lab">${a}</div>${b}</td>`).join('')}</tr></table>`;
const meta = d => `${d.date} · valable jusqu’au ${d.valable}${d.lieu ? ` · lieu&nbsp;: ${d.lieu}` : ''} · votre contact&nbsp;: ${d.contact}`;

function lignes(d, o = {}) {
  const pos = o.pos, unite = o.unite, grpTot = o.grpTot, st = o.st ?? !grpTot;
  const cols = 4 + (pos ? 1 : 0) + (unite ? 1 : 0);
  const H = o.titres || ['Désignation', 'Quantité', 'Prix unit.', 'Montant'];
  const qte = l => `<td class="n">${Q(l.q)}${unite ? '' : '&nbsp;' + U(l.q, l.u)}</td>${unite ? `<td class="doc-u">${l.u}</td>` : ''}`;
  let h = `<table class="doc-lig"><thead><tr>${pos ? '<th class="doc-pos">Pos.</th>' : ''}<th>${H[0]}</th><th class="n">${H[1]}</th>${unite ? '<th class="doc-u">Un.</th>' : ''}<th class="n">${H[2]}</th><th class="n">${H[3]}</th></tr></thead><tbody>`;
  (o.groupes || d.groupes).forEach((g, gi) => {
    const titre = o.grp ? o.grp(g, gi) : g.nom;
    if (titre) h += `<tr class="doc-grp"><td class="${o.grpC || ''}" colspan="${grpTot ? cols - 1 : cols}">${titre}</td>${grpTot ? `<td class="n ${o.grpC || ''}">${M(g.total)}</td>` : ''}</tr>`;
    g.lignes.forEach((l, i) => {
      h += `<tr>${pos ? `<td class="doc-pos">${gi + 1}.${i + 1}</td>` : ''}<td>${l.des}</td>${qte(l)}<td class="n">${M(l.pu)}</td><td class="n">${M(l.q * l.pu)}</td></tr>`;
      if (l.variante) {
        const v = l.variante, e = v.q * v.pu - l.q * l.pu;
        h += `<tr class="doc-var">${pos ? '<td class="doc-pos"></td>' : ''}<td><span class="doc-case"></span>Variante&nbsp;: ${v.des}</td>${qte(v)}<td class="n">${M(v.pu)}</td><td class="n">${e > 0 ? '+' : '−'}${M(Math.abs(e))}</td></tr>`;
      }
    });
    if (st && titre && g.lignes.length > 1) h += `<tr class="doc-st"><td colspan="${cols - 1}">Total ${g.nom.toLowerCase()}</td><td class="n">${M(g.total)}</td></tr>`;
  });
  return h + '</tbody></table>';
}
const options = d => !d.options ? '' : `<div class="doc-options"><div class="doc-lab">Options</div><div class="doc-opt-aide">Hors du total ci-dessus. Cochez celles que vous retenez.</div><table class="doc-lig doc-opt"><tbody>${d.options.map(x => `<tr><td><span class="doc-case"></span>${x.des}</td><td class="n">${Q(x.q)}&nbsp;${U(x.q, x.u)}</td><td class="n">${M(x.pu)}</td><td class="n">${M(x.q * x.pu)}</td></tr>`).join('')}</tbody></table></div>`;
function totaux(d, o = {}) {
  const t = d.t;
  return `<table class="${o.classe || 'doc-totaux'}"><tr><td>Sous-total HT</td><td class="n">${M(t.ht)}</td></tr><tr${t.arrondi ? '' : ' class="doc-av"'}><td>TVA 8,1&nbsp;%</td><td class="n">${M(t.tva)}</td></tr>`
    + (t.arrondi ? `<tr class="doc-av"><td>Arrondi</td><td class="n">${t.arrondi < 0 ? '−' : ''}${M(Math.abs(t.arrondi))}</td></tr>` : '')
    + `<tr class="doc-tt"><td class="${o.tt || ''}">Total TTC</td><td class="n ${o.tt || ''}">CHF&nbsp;${M(t.ttc)}</td></tr></table>`;
}
const phrases = d => ({
  paiement: `Paiement&nbsp;: ${d.paiement}.`, delais: `${d.motDebut}&nbsp;: ${d.debut}. Durée&nbsp;: ${d.duree}.`,
  validite: `Offre valable jusqu’au ${d.valable}.`,
});
function conditions(d, o = {}) {
  const p = phrases(d), liste = [p.paiement, d.fin, o.sansDelais ? '' : (o.delais || p.delais), p.validite].filter(Boolean);
  const cond = `<div class="doc-lab">Conditions</div><ul>${li(liste)}</ul>`, non = `<div class="doc-lab">Non compris</div><ul>${li(d.nonCompris)}</ul>`;
  return o.pile ? `<div class="doc-condp">${cond}${non}</div>` : `<table class="doc-cond"><tr><td>${cond}</td><td>${non}</td></tr></table>`;
}
const signatures = (d, o = {}) => `<table class="doc-sign"><tr><td><div class="doc-lab">${o.nous || 'L’entreprise'}</div><div class="doc-sig-nom">${d.contact}</div><div class="doc-sig-l"></div><div class="doc-sig-s">${d.ent}, ${d.localite}, le ${d.date}</div></td>`
  + `<td><div class="doc-lab">Bon pour accord</div><div class="doc-sig-esp"></div><div class="doc-sig-l"></div><div class="doc-sig-s">Lieu, date et signature du client</div></td></tr></table>`;
const pied = d => `<table class="doc-pied"><tr><td>${d.ent} · ${d.ide} TVA · IBAN ${d.iban}</td><td class="n">Page 1 / 1</td></tr></table>`;
const adresse = d => `<div class="doc-adresse">${d.client.join('<br>')}</div>`;

// ---------- Feuille commune ----------
const FACES = [['Roboto', 'roboto', [400, 500, 700], ['400']], ['Archivo', 'archivo', [600, 700, 800], []], ['Barlow Condensed', 'barlow-condensed', [500, 600, 700], []],
  ['IBM Plex Sans', 'ibm-plex-sans', [400, 500, 600, 700], ['400']], ['IBM Plex Mono', 'ibm-plex-mono', [400, 500, 600, 700], []], ['Source Serif 4', 'source-serif-4', [400, 600, 700], ['400', '600']]];
const POLICES = FACES.map(([f, n, g, it]) => g.map(x => `@font-face{font-family:"${f}";font-weight:${x};src:url("../fonts/${n}-${x}.ttf")}`).join('')
  + it.map(x => `@font-face{font-family:"${f}";font-style:italic;font-weight:${x};src:url("../fonts/${n}-${x}-italic.ttf")}`).join('')).join('');
const BASE = `
html,body{margin:0;background:#fff}
.doc{position:relative;width:794px;height:1007px;padding:46px 0 70px;background:#fff;color:#1b1f24;font:12px/1.45 Roboto,Arial,sans-serif;overflow:hidden}
.doc table{width:100%;border-collapse:collapse}
.doc td,.doc th{vertical-align:top;padding:0;text-align:left;font-weight:400}
.doc .n{text-align:right;white-space:nowrap}
.doc ul{margin:3px 0 0;padding-left:15px}
.doc-in{padding:0 64px}
.doc-lab{font-size:9px;text-transform:uppercase;letter-spacing:.07em;color:#4b525b;margin-bottom:2px}
.doc-haut{height:79px}
.doc-tete td+td{text-align:right}
table.lg{width:auto}.doc .lg td{vertical-align:middle;text-align:left}.doc .lg td.lg-i{padding-right:11px}.lg-i svg{display:block}
.lg-s{font-size:8.5px;letter-spacing:.16em;text-transform:uppercase;color:#4b525b;margin-top:2px}
.doc-nom{font:800 19px/1.2 Archivo,Arial,sans-serif;color:#1b1f24}
.doc-coord{font-size:10.5px;line-height:1.5;color:#4b525b}
.doc-coord b{color:#1b1f24;font-size:12px;font-weight:700}
.doc-adresse{position:absolute;left:446px;top:182px;font-size:12.5px;line-height:1.5}
.doc-infos{margin:12px 0}
.doc-infos td{padding:7px 12px 7px 0;font-size:11.5px}
.doc-lig th{font-size:9.5px;text-transform:uppercase;letter-spacing:.06em;padding:7px 6px;font-weight:700}
.doc-lig th.n{text-align:right;width:92px}
.doc-lig td{padding:4.5px 6px;border-bottom:1px solid #e3e6ea}
.doc-lig .doc-grp td{font-weight:700;padding-top:10px;border-bottom:0}
.doc-lig .doc-st td{border-bottom:0;color:#4b525b;text-align:right;padding-top:4px}
.doc-lig .doc-pos{width:38px;color:#4b525b}
.doc-lig .doc-u{width:44px;color:#4b525b}
.doc-lig tr.doc-var td{font-style:italic;color:#4b525b}
.doc-case{display:inline-block;width:8px;height:8px;border:1px solid #1b1f24;margin:0 6px 0 0;vertical-align:1px}
.doc-options{margin:14px 0 0}
.doc-opt-aide{font-size:9.5px;color:#4b525b;margin:0 0 4px}
.doc-lig.doc-opt td.n{width:92px}
table.doc-totaux{width:300px;margin:12px 0 0 366px}
.doc-totaux td{padding:3.5px 6px}
.doc-tt td{font-weight:700;font-size:15px;padding-top:8px;padding-bottom:8px}
.doc-cond{margin-top:16px;font-size:10.5px;color:#2c3138}
.doc-cond td{width:58%;padding-right:18px}.doc-cond td+td{width:42%;padding-right:0}
.doc-condp{margin-top:14px;font-size:10.5px;color:#2c3138}.doc-condp ul{margin-bottom:8px}
.doc-sign{margin-top:12px}
.doc-sign td{width:50%;padding-right:28px;font-size:10.5px}
.doc-sig-nom{height:52px;padding-top:4px;font-size:12px;font-weight:700}
.doc-sig-esp{height:56px}.doc-sig-l{border-top:1px solid #6b727c}.doc-sig-s{padding-top:4px;color:#4b525b}
table.doc-pied{position:absolute;left:64px;bottom:26px;width:666px;font:9.5px/1.45 Roboto,Arial,sans-serif;color:#4b525b;border-top:1px solid #d9dde2}
.doc-pied td{padding:7px 0 0}
.doc-h2{font:700 10.5px/1.3 Archivo,Arial,sans-serif;text-transform:uppercase;letter-spacing:.1em;margin:0 0 5px}
.serre .doc-lig td{padding-top:3.2px;padding-bottom:3.2px}
.serre .doc-totaux td{padding-top:2.5px;padding-bottom:2.5px}
.serre .doc-tt td{padding-top:6px;padding-bottom:6px}
.serre table.doc-totaux{margin-top:8px}
.serre .doc-options{margin-top:8px}
.serre .doc-cond,.serre .doc-condp{margin-top:10px}
.serre .doc-sign{margin-top:8px}
.serre .doc-sig-esp{height:48px}.serre .doc-sig-nom{height:44px}
.c-texte{color:var(--c)}.c-fond{background:var(--c);color:#fff}.c-filet{border-color:var(--c)!important}.c-teinte{background:var(--t)}
`;

// ---------- Prestations ----------
const MODELES = {};

MODELES.proposition = { serre: true, d: CONSEIL, c: '#1D4E89', css: `
.m-proposition .x-ref{margin-top:57px;height:74px;width:340px;font-size:11.5px;color:#4b525b}
.m-proposition .x-num{font:700 13px/1.3 Archivo,Arial,sans-serif;letter-spacing:.12em;text-transform:uppercase;margin-bottom:4px}
.m-proposition .x-titre{font:800 30px/1.1 Archivo,Arial,sans-serif;letter-spacing:-.01em;margin:0 0 14px}
table.x-panneau{margin:0 0 14px}
.x-panneau td{padding:12px 14px;font-size:11.5px}
.x-panneau td.x-gros{width:250px}
.x-panneau .x-gros b{display:block;font:800 23px/1.2 Archivo,Arial,sans-serif}
.m-proposition .x-ctx{font-size:12.5px;line-height:1.55;margin:0 0 14px;width:600px}
.m-proposition .doc-lig th{border-bottom:1.5px solid #1b1f24;color:#4b525b}
.m-proposition .doc-lig .doc-grp td{font:700 10px/1.3 Archivo,Arial,sans-serif;text-transform:uppercase;letter-spacing:.1em;color:var(--c);padding-top:8px}
.m-proposition .doc-lig .doc-grp td.n{font:700 12px/1.3 Roboto,Arial,sans-serif;letter-spacing:0;color:#1b1f24}
.m-proposition .doc-tt td{border-top:2px solid var(--c)}`,
  corps: d => `<div class="doc-in">${tete(d)}
<div class="x-ref"><div class="x-num c-texte">Offre n° ${d.numero}</div>${d.localite}, le ${d.date}<br>Votre contact&nbsp;: ${d.contact}</div>
<div class="x-titre">${d.objet}</div>
<table class="x-panneau c-teinte"><tr><td class="x-gros"><div class="doc-lab">Montant de l’offre, TVA comprise</div><b class="c-texte">CHF&nbsp;${M(d.t.ttc)}</b></td>
<td><div class="doc-lab">${d.motDebut}</div>${d.debut}</td><td><div class="doc-lab">Durée</div>${d.duree}</td><td><div class="doc-lab">Valable jusqu’au</div>${d.valable}</td></tr></table>
<div class="doc-lab">Contexte</div><div class="x-ctx">${d.avant}</div>
<div class="doc-h2">Ce qui est compris</div>
${lignes(d, { grpTot: true })}${totaux(d)}${conditions(d, { sansDelais: true })}${signatures(d)}</div>` };

MODELES.etapes = { serre: true, d: INFO, c: '#0C616D', css: `
.m-etapes .x-filet{height:3px;margin:14px 0 122px}
.m-etapes .x-titre{font:700 21px/1.2 Archivo,Arial,sans-serif}
.m-etapes .doc-infos{border-top:1px solid #d9dde2;border-bottom:1px solid #d9dde2;margin:6px 0 8px}
table.x-frise{margin:0 0 6px;table-layout:fixed}
.x-frise td{border-top:3px solid var(--c);padding:6px 10px 5px 0;font-size:11px}
.x-frise .x-n{font:800 20px/1 Archivo,Arial,sans-serif}
.x-frise b{display:block;font-size:12px;font-weight:700;margin-top:3px}
.m-etapes .doc-lig th{border-bottom:1.5px solid #1b1f24;color:#4b525b}
.m-etapes .doc-lig td{padding-top:3.6px;padding-bottom:3.6px}
.m-etapes .doc-lig .doc-grp td{padding:4px 6px;border-top:6px solid #fff;font:700 11.5px/1.4 Archivo,Arial,sans-serif}
.m-etapes .doc-lig .doc-grp td.n{font:700 12px/1.4 Roboto,Arial,sans-serif;color:#1b1f24}
.m-etapes .doc-tt td{border-top:2px solid #1b1f24}
.m-etapes .doc-sig-esp{height:40px}.m-etapes .doc-sig-nom{height:36px}`,
  corps: d => `<div class="doc-in">${tete(d)}<div class="x-filet c-fond"></div>
<div class="x-titre"><span class="c-texte">Offre n° ${d.numero}</span> · ${d.objet}</div>
${cases(d, [['Date', d.date], ['Valable jusqu’au', d.valable], [d.motDebut, d.debut], ['Durée', d.duree], ['Votre contact', d.contact]])}
<table class="x-frise"><tr>${d.groupes.map((g, i) => `<td><div class="x-n c-texte">0${i + 1}</div><b>${g.nom}</b>${M(g.total)}</td>`).join('')}</tr></table>
${lignes(d, { grpTot: true, grpC: 'c-teinte', grp: (g, i) => `<span class="c-texte">0${i + 1}</span>&nbsp;&nbsp;${g.nom}` })}${totaux(d)}${conditions(d, { sansDelais: true })}${signatures(d)}</div>` };

const temps = d => {
  const s = { jour: 0, h: 0 }, tarifs = [];
  d.groupes.forEach(g => g.lignes.forEach(l => { if (l.u in s) { s[l.u] += l.q; tarifs.push([l.des, l.pu]); } }));
  const dit = [s.jour ? `${Q(s.jour)} jour${s.jour > 1 ? 's' : ''}` : '', s.h ? `${Q(s.h)} heure${s.h > 1 ? 's' : ''}` : ''].filter(Boolean).join(' et ');
  return { dit, tarifs };
};
MODELES.regie = { d: INFO, c: '#3B3F46', css: `
.doc.m-regie{font-family:"IBM Plex Sans",Arial,sans-serif;font-size:11.5px}
.m-regie .x-filet{height:1px;background:#1b1f24;margin:14px 0 124px}
.m-regie .x-titre{font-size:20px;font-weight:600;line-height:1.2}
.m-regie .x-titre span{font-weight:400}
.m-regie .doc-infos{margin:8px 0 12px;border-bottom:1px solid #d9dde2}
.m-regie .doc-lig th{border-top:1.5px solid #1b1f24;border-bottom:1.5px solid #1b1f24;font-weight:600}
.m-regie .doc-lig td.n,.m-regie .doc-totaux td.n,.m-regie .x-temps td.n{font-family:"IBM Plex Mono",monospace;font-size:11px}
.m-regie .doc-lig .doc-grp td{font-size:9.5px;font-weight:600;text-transform:uppercase;letter-spacing:.09em;color:#4b525b;padding-bottom:2px}
.m-regie .doc-lig tr.x-t td{font-weight:600}
table.x-duo{margin-top:14px}
.x-duo td.x-g{width:330px;padding-right:36px}
table.x-temps{border:1.5px solid #1b1f24}
.x-temps td{padding:5px 10px;font-size:11px;border-top:1px solid #d9dde2}
.x-temps tr:first-child td{border-top:0;padding:9px 10px}
.x-temps .x-gros{font-size:19px;font-weight:600;line-height:1.2}
.m-regie table.doc-totaux{width:300px;margin:0}
.m-regie .doc-totaux .doc-tt td{border-top:1.5px solid #1b1f24;border-bottom:1.5px solid #1b1f24}`,
  corps: d => {
    const t = temps(d);
    const tab = lignes(d, { st: false, titres: ['Désignation', 'Temps ou quantité', 'Tarif', 'Montant'] }).replace(/<tr>(<td>[^<]*<\/td><td class="n">[\d.]+&nbsp;(?:h|jours?)<\/td>)/g, '<tr class="x-t">$1');
    return `<div class="doc-in">${tete(d)}<div class="x-filet"></div>
<div class="x-titre">Offre n° ${d.numero} <span>· ${d.objet}</span></div>
${cases(d, [['Date', d.date], ['Valable jusqu’au', d.valable], [d.motDebut, d.debut], ['Durée', d.duree], ['Votre contact', d.contact]])}
${tab}
<table class="x-duo"><tr><td class="x-g"><table class="x-temps"><tr><td colspan="2"><div class="doc-lab">Temps prévu dans cette offre</div><div class="x-gros">${t.dit}</div></td></tr>
${t.tarifs.map(([a, b]) => `<tr><td>${a}</td><td class="n">${M(b)}</td></tr>`).join('')}</table></td><td>${totaux(d)}</td></tr></table>
${conditions(d, { sansDelais: true })}${signatures(d)}</div>`;
  } };

MODELES.abonnement = { serre: true, d: INFO, c: '#4A3580', css: `
.m-abonnement .x-filet{height:3px;margin:14px 0 122px}
.m-abonnement .x-titre{font:700 21px/1.2 Archivo,Arial,sans-serif}
.m-abonnement .x-meta{color:#4b525b;font-size:11px;margin:3px 0 12px}
table.x-deux{border-collapse:separate;border-spacing:0;margin:0 0 14px}
.x-deux td{width:50%;padding:11px 16px 12px;border:1.5px solid var(--c)}
.x-deux td+td{border-left:0}
.x-deux b{display:block;font:800 24px/1.2 Archivo,Arial,sans-serif}
.x-deux i{font-style:normal;font-size:10.5px;color:#4b525b}
.m-abonnement .doc-h2{margin-top:12px}
.m-abonnement .doc-lig th{border-bottom:1.5px solid #1b1f24;color:#4b525b;padding:5px 6px}
.m-abonnement .doc-lig td{padding:3.6px 6px}
.m-abonnement .doc-lig .x-cat{width:92px;color:#4b525b;font-size:10.5px}
.m-abonnement .doc-lig th.n{width:84px}
.m-abonnement .doc-lig tr.x-tot td{border-bottom:0;font-weight:700;padding-top:6px}
table.x-fin{margin-top:10px}
.x-fin td.x-g{padding-right:30px}
.m-abonnement table.doc-totaux{width:300px;margin:0}
.m-abonnement .doc-tt td{border-top:2px solid var(--c)}
.m-abonnement .doc-condp{margin-top:0}`,
  corps: d => {
    const une = [], mois = [];
    d.groupes.forEach(g => g.lignes.forEach(l => (l.u === 'mois' ? mois : une).push({ ...l, cat: g.nom })));
    const tUne = une.reduce((s, l) => s + l.q * l.pu, 0), parMois = mois.reduce((s, l) => s + l.pu, 0), tMois = mois.reduce((s, l) => s + l.q * l.pu, 0);
    const duree = [...new Set(mois.map(l => l.q))];
    return `<div class="doc-in">${tete(d)}<div class="x-filet c-fond"></div>
<div class="x-titre"><span class="c-texte">Offre n° ${d.numero}</span> · ${d.objet}</div><div class="x-meta">${meta(d)}</div>
<table class="x-deux"><tr><td><div class="doc-lab">Mise en place, une fois</div><b class="c-texte">CHF&nbsp;${M(tUne)}</b><i>hors TVA</i></td>
<td><div class="doc-lab">Puis chaque mois${duree.length === 1 ? `, pendant ${duree[0]} mois` : ''}</div><b class="c-texte">CHF&nbsp;${M(parMois)}</b><i>hors TVA</i></td></tr></table>
<div class="doc-h2">Mise en place</div>
<table class="doc-lig"><thead><tr><th class="x-cat"></th><th>Désignation</th><th class="n">Quantité</th><th class="n">Prix unit.</th><th class="n">Montant</th></tr></thead><tbody>
${une.map((l, i) => `<tr><td class="x-cat">${i === 0 || une[i - 1].cat !== l.cat ? l.cat : ''}</td><td>${l.des}</td><td class="n">${Q(l.q)}&nbsp;${U(l.q, l.u)}</td><td class="n">${M(l.pu)}</td><td class="n">${M(l.q * l.pu)}</td></tr>`).join('')}
<tr class="x-tot"><td colspan="4" class="n">Total de la mise en place</td><td class="n">${M(tUne)}</td></tr></tbody></table>
<div class="doc-h2">Chaque mois</div>
<table class="doc-lig"><thead><tr><th class="x-cat"></th><th>Désignation</th><th class="n">Durée</th><th class="n">Par mois</th><th class="n">Montant</th></tr></thead><tbody>
${mois.map((l, i) => `<tr><td class="x-cat">${i === 0 || mois[i - 1].cat !== l.cat ? l.cat : ''}</td><td>${l.des}</td><td class="n">${Q(l.q)}&nbsp;mois</td><td class="n">${M(l.pu)}</td><td class="n">${M(l.q * l.pu)}</td></tr>`).join('')}
<tr class="x-tot"><td colspan="3" class="n">Total par mois</td><td class="n">${M(parMois)}</td><td class="n">${M(tMois)}</td></tr></tbody></table>
<table class="x-fin"><tr><td class="x-g">${conditions(d, { pile: true, delais: `Mise en place&nbsp;: ${d.debut}, ${d.duree}. Abonnement&nbsp;: ${duree[0]} mois dès la mise en service.` })}</td><td>${totaux(d)}</td></tr></table>
${signatures(d)}</div>`;
  } };

MODELES.forfait = { d: MARKETING, c: '#973127', css: `
.m-forfait .x-ref{margin-top:57px;height:92px;width:350px}
.m-forfait .x-titre{font:800 46px/1 Archivo,Arial,sans-serif;letter-spacing:-.02em}
.m-forfait .x-objet{font:600 16px/1.3 Archivo,Arial,sans-serif;margin-top:8px}
.m-forfait .x-meta{color:#4b525b;font-size:11px;margin:8px 0 16px}
table.x-postes{border-bottom:2px solid #1b1f24}
.x-postes td{padding:12px 0 12px;border-top:2px solid #1b1f24}
.x-postes .x-nom{width:170px;font:700 15px/1.3 Archivo,Arial,sans-serif}
.x-postes .x-liste{font-size:12px;line-height:1.6}
.x-postes .x-liste span{display:inline-block;width:6px;height:6px;background:var(--c);margin:0 9px 1px 0}
.x-postes .x-prix{width:120px;font:700 15px/1.3 Archivo,Arial,sans-serif}
.m-forfait .doc-tt td{font:800 17px/1.2 Archivo,Arial,sans-serif;border-top:0}
.m-forfait .doc-tt td.n{padding-left:0}
.m-forfait .x-meta{margin:10px 0 22px}
.m-forfait .x-postes td{padding:16px 0 16px}
.m-forfait .x-postes .x-liste{line-height:1.8}
.m-forfait table.doc-totaux{margin-top:20px}.m-forfait .doc-totaux td{padding-top:5px;padding-bottom:5px}
.m-forfait .doc-options{margin-top:24px}
.m-forfait .doc-cond{margin-top:28px;font-size:11px;line-height:1.55}
.m-forfait .doc-sign{margin-top:30px}
.m-forfait .doc-sig-nom{height:60px}.m-forfait .doc-sig-esp{height:64px}`,
  corps: d => `<div class="doc-in">${tete(d)}
<div class="x-ref"><div class="x-titre c-texte">Offre</div><div class="x-objet">${d.objet}</div></div>
<div class="x-meta">N° ${d.numero} · ${meta(d)}</div>
<table class="x-postes">${d.groupes.map(g => `<tr><td class="x-nom">${g.nom}</td><td class="x-liste">${g.lignes.map(l => `<div><span></span>${l.q === 1 ? '' : (l.u === 'mois' ? '' : Q(l.q) + ' × ')}${l.des}${l.u === 'mois' ? `, ${Q(l.q)} mois` : ''}</div>`).join('')}</td><td class="n x-prix">${M(g.total)}</td></tr>`).join('')}</table>
${totaux(d, { tt: 'c-texte' })}${options(d)}${conditions(d)}${signatures(d)}</div>` };

MODELES.articles = { serre: true, d: CONSEIL, c: '#754C25', css: `
.doc.m-articles{font-family:"Source Serif 4",Georgia,serif;font-size:12.5px;line-height:1.5}
.m-articles .doc-in{padding:0 70px}
.m-articles .doc-nom{font:600 21px/1.2 "Source Serif 4",Georgia,serif}
.m-articles .lg-s,.m-articles .doc-coord,.m-articles .doc-lab,.m-articles .doc-sig-s,.m-articles .doc-lig th{font-family:Roboto,Arial,sans-serif}
.m-articles .x-filet{border-top:3px double var(--c);margin:14px 0 40px}
.m-articles .x-ref{height:96px;width:330px}
.m-articles .x-num{font-size:12px;font-weight:600;letter-spacing:.16em;text-transform:uppercase}
.m-articles .x-objet{font-size:21px;font-weight:600;line-height:1.2;margin-top:6px}
.m-articles .x-date{font-style:italic;color:#4b525b;margin:4px 0 0}
table.x-arts td{padding:6px 0 6px;border-top:1px solid #d9dde2}
.x-arts td.x-t{width:128px;padding-right:14px}
.x-arts .x-t b{display:inline;font-size:10px;font-weight:600;letter-spacing:.1em;text-transform:uppercase}
.x-arts .x-t span{font-size:13px;font-weight:600;line-height:1.1;margin-right:7px}
table.x-arts td{padding:5px 0 5px}
.m-articles .doc-lig{font-size:11.5px}
.m-articles .doc-lig th{border-bottom:1px solid #1b1f24;padding:0 6px 5px}
.m-articles .doc-lig td{padding:3.4px 6px;border-bottom:1px dotted #b9bec5}
.m-articles .doc-lig .doc-grp td{font-style:italic;font-weight:400;padding-top:7px;border-bottom:0}
.m-articles .doc-lig th.n{width:76px}
.m-articles table.doc-totaux{width:262px;margin:8px 0 0 264px;font-size:11.5px}
.m-articles .doc-tt td{border-top:3px double var(--c);font-size:14.5px;font-weight:600}
.m-articles .doc-sign{margin-top:16px}
.m-articles .doc-sig-nom{font-weight:600}
.m-articles .doc-pied{left:70px;width:654px}`,
  corps: d => {
    const p = phrases(d), art = (n, t, c) => `<tr><td class="x-t"><span class="c-texte">${n}</span><b>${t}</b></td><td>${c}</td></tr>`;
    return `<div class="doc-in">${tete(d)}<div class="x-filet"></div>
<div class="x-ref"><div class="x-num c-texte">Offre n° ${d.numero}</div><div class="x-objet">${d.objet}</div><div class="x-date">${d.localite}, le ${d.date}</div></div>
<table class="x-arts">
${art(1, 'Objet', d.avant)}
${art(2, 'Prestations et prix', lignes(d, { st: false }) + totaux(d))}
${art(3, 'Non compris', d.nonCompris.map((x, i) => i ? x.charAt(0).toLowerCase() + x.slice(1) : x).join('&nbsp;; ') + '.')}
${art(4, 'Validité', p.validite)}
${art(5, 'Paiement', d.paiement.charAt(0).toUpperCase() + d.paiement.slice(1) + '.' + (d.fin ? ' ' + d.fin : ''))}
${art(6, 'Réalisation prévue', `Dès ${d.debut}, sur ${d.duree} environ. Période indicative, confirmée à la commande.`)}
</table>${signatures(d)}</div>`;
  } };

// ---------- Extérieur ----------
MODELES.jardin = { serre: true, d: PAYSAGE, c: '#246227', css: `
.m-jardin .doc-in{padding:0 72px}
.m-jardin .doc-nom{font:600 21px/1.2 "Source Serif 4",Georgia,serif}
.m-jardin .x-filet{height:1px;margin:14px 0 42px}
.m-jardin .x-ref{height:84px;width:330px}
.m-jardin .x-titre{font:600 27px/1.15 "Source Serif 4",Georgia,serif}
.m-jardin .x-num{font:italic 400 13px/1.4 "Source Serif 4",Georgia,serif;color:#4b525b;margin-top:4px}
.m-jardin .doc-infos{margin:0 0 10px;border-top:1px solid #d9dde2;border-bottom:1px solid #d9dde2}
.m-jardin .doc-lig th{font-weight:400;color:#4b525b;border-bottom:0;padding-bottom:2px}
.m-jardin .doc-lig .doc-grp td{font:italic 600 15px/1.3 "Source Serif 4",Georgia,serif;color:var(--c);border-bottom:1px solid var(--c);padding:9px 6px 3px 0}
.m-jardin .doc-lig .doc-grp td.n{font:600 13px/1.5 "Source Serif 4",Georgia,serif;padding-right:6px}
.m-jardin .doc-lig td{padding-left:0}
.m-jardin .doc-lig th{padding-left:0}
.m-jardin table.doc-totaux{width:290px;margin-left:360px}
.m-jardin .doc-tt td{border-top:1px solid var(--c);font:600 18px/1.2 "Source Serif 4",Georgia,serif}
.m-jardin .doc-tt td:first-child{font-size:14px;padding-top:11px}
.m-jardin .doc-lab{font-family:"Source Serif 4",Georgia,serif;font-style:italic;text-transform:none;letter-spacing:0;font-size:11.5px}
.m-jardin .doc-pied{left:72px;width:650px}`,
  corps: d => `<div class="doc-in">${tete(d)}<div class="x-filet c-fond"></div>
<div class="x-ref"><div class="x-titre">${d.objet}</div><div class="x-num">Offre n° ${d.numero}</div></div>
${cases(d, [['Lieu d’intervention', d.lieu], ['Date', d.date], ['Valable jusqu’au', d.valable], ['Votre contact', d.contact]])}
${lignes(d, { grpTot: true })}${totaux(d)}${options(d)}${conditions(d)}${signatures(d)}</div>` };

MODELES.terrain = { d: PAYSAGE, c: '#754C25', css: `
.m-terrain .x-barre{height:6px;margin:12px 0 39px}
.m-terrain .x-ref{height:80px;width:350px}
.m-terrain .x-titre{font:700 34px/1 "Barlow Condensed",Arial,sans-serif;text-transform:uppercase;letter-spacing:.01em}
.m-terrain .x-titre span{font-size:20px;font-weight:500;color:#1b1f24}
.m-terrain .x-objet{font-size:14px;font-weight:700;margin-top:4px}
.m-terrain .x-date{font-size:11px;color:#4b525b;margin-top:2px}
table.x-fiche{border:1.5px solid var(--c);margin:0 0 12px}
.x-fiche th{font:600 14px/1.2 "Barlow Condensed",Arial,sans-serif;text-transform:uppercase;letter-spacing:.1em;padding:5px 10px}
.x-fiche td{padding:6px 10px 7px;font-size:11.5px;border-top:1px solid #fff;width:30%}
.x-fiche td.x-l{width:42%}
.x-fiche td.x-d{width:28%}
.m-terrain .doc-lig th{border-bottom:1.5px solid #1b1f24}
.m-terrain .doc-lig .doc-grp td{font:600 15px/1.2 "Barlow Condensed",Arial,sans-serif;text-transform:uppercase;letter-spacing:.08em;border-top:2px solid var(--c);padding:6px 6px 2px;color:var(--c)}
.m-terrain .doc-lig .doc-grp td.n{font:700 12px/1.5 Roboto,Arial,sans-serif;letter-spacing:0;color:#1b1f24}
.m-terrain .doc-lig tbody tr:first-child td{border-top:0}
.m-terrain .doc-lig td{padding-top:4px;padding-bottom:4px}
.m-terrain .doc-tt td{border-top:2px solid #1b1f24;font-size:16px}`,
  corps: d => `<div class="doc-in">${tete(d)}<div class="x-barre c-fond"></div>
<div class="x-ref"><div class="x-titre c-texte">Offre <span>n° ${d.numero}</span></div><div class="x-objet">${d.objet}</div><div class="x-date">${d.date} · valable jusqu’au ${d.valable} · votre contact&nbsp;: ${d.contact}</div></div>
<table class="x-fiche c-teinte"><tr><th class="c-fond" colspan="3">Lieu d’intervention</th></tr>
<tr><td class="x-l"><div class="doc-lab">Adresse</div>${d.lieu}</td><td><div class="doc-lab">Contact sur place</div>${d.surPlace}</td><td class="x-d"><div class="doc-lab">${d.motDebut}</div>${d.debut}</td></tr>
<tr><td class="x-l" colspan="2"><div class="doc-lab">Accès</div>${d.acces}</td><td class="x-d"><div class="doc-lab">Durée estimée</div>${d.duree}</td></tr></table>
${lignes(d, { grpTot: true })}${totaux(d)}${conditions(d, { sansDelais: true })}${signatures(d)}</div>` };

MODELES.zones = { serre: true, d: PAYSAGE, c: '#0C616D', css: `
.m-zones .x-filet{height:2px;background:#1b1f24;margin:14px 0 123px}
.m-zones .x-titre{font:700 21px/1.2 Archivo,Arial,sans-serif}
.m-zones .x-meta{color:#4b525b;font-size:11px;margin:3px 0 10px}
table.x-cols th{font-size:9.5px;text-transform:uppercase;letter-spacing:.06em;padding:0 10px 5px;font-weight:700;color:#4b525b}
.x-cols th.n,.x-zone td.n{width:88px;text-align:right}
table.x-zone{border-collapse:separate;border-spacing:0;border:1px solid #9aa0a8;margin:0 0 8px}
.x-zone td{padding:4px 10px;border-top:1px solid #e3e6ea}
.x-zone tr.x-tz td{border-top:0;padding:6px 10px;font:700 13px/1.4 Archivo,Arial,sans-serif}
.x-zone tr.x-tz + tr td{border-top:0}
.x-zone .x-n{display:inline-block;width:20px;height:20px;line-height:20px;text-align:center;font-size:11px;margin-right:9px}
.x-zone tr.doc-var td{font-style:italic;color:#4b525b}
.m-zones .doc-tt td{border-top:2px solid #1b1f24}`,
  corps: d => `<div class="doc-in">${tete(d)}<div class="x-filet"></div>
<div class="x-titre"><span class="c-texte">Offre n° ${d.numero}</span> · ${d.objet}</div><div class="x-meta">${meta(d)}</div>
<table class="x-cols"><tr><th>Désignation</th><th class="n">Quantité</th><th class="n">Prix unit.</th><th class="n">Montant</th></tr></table>
${d.groupes.map((g, i) => `<table class="x-zone"><tr class="x-tz"><td class="c-teinte" colspan="3"><span class="x-n c-fond">${i + 1}</span>${g.nom}</td><td class="n c-teinte">${M(g.total)}</td></tr>
${g.lignes.map(l => `<tr><td>${l.des}</td><td class="n">${Q(l.q)}&nbsp;${U(l.q, l.u)}</td><td class="n">${M(l.pu)}</td><td class="n">${M(l.q * l.pu)}</td></tr>`
    + (l.variante ? `<tr class="doc-var"><td><span class="doc-case"></span>Variante&nbsp;: ${l.variante.des}</td><td class="n">${Q(l.variante.q)}&nbsp;${l.variante.u}</td><td class="n">${M(l.variante.pu)}</td><td class="n">−${M(l.q * l.pu - l.variante.q * l.variante.pu)}</td></tr>` : '')).join('')}</table>`).join('')}
${totaux(d)}${options(d)}${conditions(d)}${signatures(d)}</div>` };

MODELES.plan = { serre: true, d: PAYSAGE, c: '#1D4E89', css: `
.m-plan .x-ref{margin-top:57px;height:78px;width:350px}
.m-plan .x-titre{font:800 38px/1 Archivo,Arial,sans-serif;letter-spacing:-.01em}
.m-plan .x-objet{font:600 15px/1.3 Archivo,Arial,sans-serif;margin-top:6px}
.m-plan .doc-infos{margin:0 0 12px}
.m-plan .doc-infos td{padding:9px 12px}
table.x-leg{border-collapse:separate;border-spacing:0;margin:0 0 10px;table-layout:fixed}
.x-leg td{border:1px solid #9aa0a8;border-left:0;padding:7px 10px 7px;font-size:11px}
.x-leg td:first-child{border-left:1px solid #9aa0a8}
.x-leg b{display:block;font-size:12px;font-weight:700}
.x-rond{display:inline-block;width:20px;height:20px;line-height:20px;border-radius:10px;text-align:center;font:700 11px/20px Archivo,Arial,sans-serif}
.x-leg .x-rond{margin-bottom:5px}
.m-plan .doc-lig th{border-bottom:1.5px solid #1b1f24;color:#4b525b}
.m-plan .doc-lig td{padding-top:3.6px;padding-bottom:3.6px}
.m-plan .doc-lig .doc-grp td{padding-top:8px}
.m-plan .doc-lig .doc-grp .x-rond{margin-right:8px}
.m-plan .doc-tt td{padding:8px 10px;font:700 15px/1.2 Archivo,Arial,sans-serif}`,
  corps: d => `<div class="doc-in">${tete(d)}
<div class="x-ref"><div class="x-titre c-texte">Offre</div><div class="x-objet">${d.objet}</div></div>
${cases(d, [['N°', d.numero], ['Date', d.date], ['Valable jusqu’au', d.valable], ['Lieu', d.lieu], ['Votre contact', d.contact]]).replace('<table class="doc-infos">', '<table class="doc-infos c-teinte">')}
<div class="doc-h2">Les zones</div>
<table class="x-leg"><tr>${d.groupes.map((g, i) => `<td><span class="x-rond c-fond">${i + 1}</span><b>${g.nom}</b>${M(g.total)}</td>`).join('')}</tr></table>
${lignes(d, { pos: true, st: false, grp: (g, i) => `<span class="x-rond c-fond">${i + 1}</span>${g.nom}` })}${totaux(d, { tt: 'c-teinte' })}${conditions(d)}${signatures(d)}</div>` };

const LE = { forfait: 'le forfait', m: 'le mètre', 'm²': 'le m²', pce: 'la pièce', h: 'l’heure', jour: 'le jour', mois: 'le mois' };
MODELES.carnet = { serre: true, d: ENTRETIEN, c: '#4F6220', css: `
.doc.m-carnet{font-family:"IBM Plex Sans",Arial,sans-serif}
.m-carnet .doc-in{padding:0 82px}
.m-carnet .x-ref{margin-top:57px;height:84px;width:330px}
.m-carnet .x-trait{width:44px;height:4px;margin:0 0 12px}
.m-carnet .x-titre{font-size:20px;font-weight:600;line-height:1.2}
.m-carnet .x-objet{color:#4b525b;font-size:13px;margin-top:3px}
.m-carnet .x-meta{color:#4b525b;font-size:11px;margin:0 0 14px}
table.x-liste td{padding:4px 0 5px;border-bottom:1px solid #e3e6ea}
.x-liste td.x-q{width:58px;text-align:right;padding-right:12px;font:600 13px/1.45 "IBM Plex Mono",monospace;white-space:nowrap}
.x-liste td i{display:block;font-style:normal;font-size:10.5px;color:#4b525b}
.x-liste td.n{font:500 12px/1.45 "IBM Plex Mono",monospace;width:110px}
.x-liste tr.x-g td{border-bottom:1.5px solid #1b1f24;padding:11px 0 4px;font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:.1em}
.x-liste tr.x-g td.n{font:600 12px/1.45 "IBM Plex Mono",monospace;letter-spacing:0}
.m-carnet table.doc-totaux{width:280px;margin-left:350px}
.m-carnet .doc-totaux td.n{font-family:"IBM Plex Mono",monospace;font-size:11.5px}
.m-carnet .doc-tt td{border-top:1.5px solid #1b1f24;font-size:15px}
.m-carnet .doc-tt td.n{font-size:14.5px;font-weight:600}
.m-carnet .doc-pied{left:82px;width:630px;border-top:0}`,
  corps: d => `<div class="doc-in">${tete(d)}
<div class="x-ref"><div class="x-trait c-fond"></div><div class="x-titre">Offre n° ${d.numero}</div><div class="x-objet">${d.objet}</div></div>
<div class="x-meta">${meta(d)}</div>
<table class="x-liste">${d.groupes.map(g => `<tr class="x-g"><td colspan="2" class="c-texte">${g.nom}</td><td class="n">${M(g.total)}</td></tr>`
    + g.lignes.map(l => `<tr><td class="x-q">${Q(l.q)}&nbsp;×</td><td>${l.des}<i>${M(l.pu)} ${LE[l.u]}</i></td><td class="n">${M(l.q * l.pu)}</td></tr>`).join('')).join('')}</table>
${totaux(d)}${conditions(d)}${signatures(d)}</div>` };

MODELES.saison = { d: ENTRETIEN, c: '#9A4A12', css: `
.m-saison .x-ref{margin-top:57px;height:84px;width:350px}
.m-saison .x-num{font:700 12px/1.3 Archivo,Arial,sans-serif;letter-spacing:.12em;text-transform:uppercase;margin-bottom:5px}
.m-saison .x-titre{font:800 25px/1.12 Archivo,Arial,sans-serif;letter-spacing:-.01em}
table.x-periode{border-collapse:separate;border-spacing:0;margin:0 0 14px}
.x-periode td{border:1.5px solid var(--c);border-left:0;padding:10px 14px 11px;font-size:11.5px}
.x-periode td:first-child{border-left:1.5px solid var(--c);border-radius:8px 0 0 8px;width:210px}
.x-periode td.x-a{width:130px;white-space:nowrap}
.x-periode td:last-child{border-radius:0 8px 8px 0}
.x-periode .c-fond .doc-lab{color:#fff}
.x-periode b{display:block;font:800 19px/1.2 Archivo,Arial,sans-serif}
.m-saison .doc-lig th{color:#4b525b;border-bottom:0;padding-bottom:3px}
.m-saison .doc-lig td{border-bottom:0;padding-top:4px;padding-bottom:4px}
.m-saison .doc-lig .doc-grp td{font:700 12.5px/1.4 Archivo,Arial,sans-serif;padding:5px 10px;border-top:7px solid #fff;color:var(--c)}
.m-saison .doc-lig .doc-grp td.n{font:700 12px/1.45 Roboto,Arial,sans-serif;color:#1b1f24}
.m-saison .doc-lig td{padding-left:10px;padding-right:10px}
.m-saison .doc-lig th{padding-left:10px;padding-right:10px}
.m-saison table.doc-totaux{border-top:1.5px solid #1b1f24}
.m-saison .doc-totaux td{padding-right:10px}
.m-saison .doc-tt td{font:800 16px/1.2 Archivo,Arial,sans-serif;border-top:1.5px solid #1b1f24}`,
  corps: d => `<div class="doc-in">${tete(d)}
<div class="x-ref"><div class="x-num c-texte">Offre n° ${d.numero}</div><div class="x-titre">${d.objet}</div></div>
<table class="x-periode"><tr><td class="c-fond"><div class="doc-lab">Période</div><b>${d.duree.charAt(0).toUpperCase() + d.duree.slice(1)}</b></td>
<td class="x-a"><div class="doc-lab">${d.motDebut}</div>${d.debut}</td><td><div class="doc-lab">Lieu d’intervention</div>${d.lieu}</td></tr></table>
${lignes(d, { grpTot: true, grpC: 'c-teinte' })}${totaux(d)}${conditions(d, { sansDelais: true })}${signatures(d)}</div>` };

// ---------- Écriture, capture, mesures ----------
(async () => {
  for (const k of Object.keys(MODELES)) if (!['proposition', 'etapes', 'regie', 'abonnement', 'forfait', 'articles'].includes(k)) delete MODELES[k];
  for (const [nom, m] of Object.entries(MODELES)) {
    const d = { ...m.d, c: m.c };
    const html = `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>${nom}</title><style>${POLICES}${BASE}${m.css}</style></head><body>`
      + `<div class="doc m-${nom}${m.serre ? ' serre' : ''}" style="--c:${d.c};--t:${teinte(d.c, 0.9)}"><div class="doc-flux">${m.corps(d)}</div>${adresse(d)}${pied(d)}</div></body></html>`;
    if ([0x2013, 0x2014].some(c => html.includes(String.fromCharCode(c)))) throw new Error('tiret long dans ' + nom);
    fs.writeFileSync(path.join(ICI, 'feuilles', nom + '.html'), html, 'utf8');
  }
  const pw = require(process.env.MK_PLAYWRIGHT);
  const nav = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const page = await nav.newPage({ viewport: { width: 794, height: 1123 }, deviceScaleFactor: 900 / 794 });
  let rouge = 0;
  for (const nom of Object.keys(MODELES)) {
    await page.goto(pathToFileURL(path.join(ICI, 'feuilles', nom + '.html')).href);
    await page.evaluate(() => document.fonts.ready);
    const r = await page.evaluate(() => {
      const b = e => e.getBoundingClientRect();
      const flux = b(document.querySelector('.doc-flux')), adr = b(document.querySelector('.doc-adresse'));
      const larges = [...document.querySelectorAll('.doc-in *')].filter(e => b(e).right > 794 - 55).map(e => e.className || e.tagName).slice(0, 3);
      // Ce qui passe sous l'adresse du client : un bloc de gauche qui déborde dans sa colonne.
      const sousAdresse = [...document.querySelectorAll('.doc-in *')].filter(e => { const x = b(e); return !e.children.length && x.width > 0 && x.right > adr.left - 8 && x.left < adr.right && x.bottom > adr.top && x.top < adr.bottom; }).map(e => e.className || e.tagName).slice(0, 3);
      const polices = [...new Set([...document.fonts].filter(f => f.status === 'loaded').map(f => f.family.replace(/"/g, '')))];
      const tous = [...document.querySelectorAll('.doc-in *')]; return { n: tous.length, maxDroite: Math.round(Math.max(...tous.map(e => b(e).right))), bas: Math.round(flux.bottom), adr: [Math.round(adr.top), Math.round(adr.left), Math.round(adr.bottom)], larges, sousAdresse, polices, w: document.documentElement.scrollWidth };
    });
    const ok = r.bas <= 1053 && !r.larges.length && !r.sousAdresse.length && r.w <= 794;
    if (!ok) rouge++;
    console.log(`${ok ? 'TIENT ' : 'ÉCHEC '} ${nom.padEnd(12)} ${r.n} éléments, bord droit max ${r.maxDroite}/730 · bas ${r.bas}/1053 · adresse ${r.adr.join(',')} · largeur ${r.w} · trop large [${r.larges}] · sous l'adresse [${r.sousAdresse}] · ${r.polices.join(', ')}`);
    await page.screenshot({ path: path.join(ICI, 'img', nom + '.jpg'), type: 'jpeg', quality: 84 });
  }
  await nav.close();
  process.exit(rouge ? 1 : 0);
})();

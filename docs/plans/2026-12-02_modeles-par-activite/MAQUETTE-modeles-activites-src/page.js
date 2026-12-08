// Monte MAQUETTE-modeles-activites.html (maquette du 2026-12-02) à partir des captures des feuilles.
'use strict';
const fs = require('fs');
const path = require('path');
const SORTIE = process.argv[2];
const IMG = 'MAQUETTE-modeles-activites-img';

const COMMUNS = [
  ['sobre', 'Sobre', 'En-tête, cases, tableau : sa structure vaut pour toute offre.'],
  ['lettre', 'Lettre', 'L’offre écrite comme un courrier, pour un peintre comme pour un consultant.'],
  ['bandeau', 'Bandeau', 'Une bande de couleur en tête et au pied : question de goût, tous métiers.'],
  ['moderne', 'Moderne', 'Grand titre, lignes teintées. Déjà proposé au marketing.'],
  ['lateral', 'Latéral', 'Une colonne de couleur sur la hauteur de la page : question de goût, tous métiers.'],
  ['epure', 'Épuré', 'Larges marges, peu de filets. Déjà proposé au paysagiste.'],
];
const BATIMENT = [
  ['chantier', 'Chantier', 'Par la structure', 'La fiche du chantier : adresse, contact sur place, accès, début, durée.'],
  ['recap', 'Récapitulatif', 'Par la structure', 'Les postes d’abord (A, B), le détail ensuite : pensé pour l’offre par pièce.'],
  ['marge', 'Marge', 'Par la structure', 'La pièce et son total dans la marge de gauche.'],
  ['technique', 'Technique', 'Par le ton', 'Positions numérotées et colonne d’unités, comme une soumission. Proposé aujourd’hui au sanitaire et à l’informatique.'],
  ['enseigne', 'Enseigne', 'Par le ton', 'Le nom en grandes capitales, pour l’artisan sans logo.'],
  ['atelier', 'Atelier', 'Par le ton', 'Empattements et filet double, le ton d’un atelier de menuiserie.'],
];
const PRESTATIONS = [
  { k: 'proposition', n: 'Proposition', ex: 'un cabinet de conseil', quoi: 'Le montant d’abord, sur un panneau teinté avec le début, la durée et la validité. Puis le contexte (le texte tapé avant les lignes) et le détail par catégorie.', pour: 'Conseil, marketing : le client lit le prix et l’objet avant le tableau.', code: 'Mise en page seule.' },
  { k: 'etapes', n: 'Étapes', ex: 'un informaticien', quoi: 'Les catégories dictées deviennent des étapes numérotées. Une frise les résume avec leur montant, le détail reprend les mêmes numéros.', pour: 'Informatique, projets menés en plusieurs temps.', code: 'Mise en page seule.' },
  { k: 'regie', n: 'Régie', ex: 'un informaticien', quoi: 'Les lignes à l’heure et au jour passent en gras. Un cadre additionne le temps prévu (« 2 jours et 4 heures ») et rappelle les tarifs.', pour: 'Qui vend surtout son temps : informatique, conseil.', code: 'Une addition de plus : les quantités des lignes en heures et en jours.' },
  { k: 'abonnement', n: 'Abonnement', ex: 'un informaticien', quoi: 'Deux prix en tête : la mise en place, une fois, et ce qui revient chaque mois. Les lignes à l’unité « mois » passent dans un second tableau. Le total de l’offre reste le même.', pour: 'Maintenance, hébergement, gestion de réseaux sociaux.', code: 'Une addition de plus : les lignes au mois. Sans ligne au mois, un seul tableau.' },
  { k: 'forfait', n: 'Forfait', ex: 'un studio de communication', quoi: 'Un prix par catégorie et la liste de ce qui est compris. Les quantités restent dans la liste (« 2 × Flyer »), le prix unitaire disparaît.', pour: 'Graphisme, communication, conseil au forfait.', code: 'Mise en page seule.', alerte: 'Même structure qu’« En bloc », que tu as écarté le 19 novembre pour le bâtiment. Je le repropose ici parce que le prix au forfait est courant dans ces métiers : avis de Claude, sans retour d’un prestataire.' },
  { k: 'articles', n: 'Articles', ex: 'un cabinet de conseil', quoi: 'L’offre en six articles numérotés : objet, prestations et prix, délais, paiement, non compris, validité. Empattements, filet double.', pour: 'Conseil, mandats : une offre qui se signe comme une convention.', code: 'Mise en page seule : les phrases des conditions, une par article.' },
];
const EXTERIEUR = [
  { k: 'jardin', n: 'Jardin', ex: 'un paysagiste', quoi: 'Empattements, zones en italique dans la couleur, le total de chaque zone sur sa ligne de titre. Le lieu d’intervention en première case.', pour: 'Paysagiste, création de jardins.', code: 'Mise en page seule.' },
  { k: 'terrain', n: 'Terrain', ex: 'un paysagiste', quoi: 'La fiche du lieu d’intervention sur toute la largeur : adresse, contact sur place, accès, début, durée.', pour: 'Chantiers où l’accès compte : portail étroit, machine, benne.', code: 'Mise en page seule. Cousin de Chantier, qui reste au bâtiment.' },
  { k: 'zones', n: 'Zones', ex: 'un paysagiste', quoi: 'Chaque zone dans son cadre, numérotée, avec son total en tête.', pour: 'Offres à plusieurs zones, que le client compare.', code: 'Mise en page seule.' },
  { k: 'plan', n: 'Plan', ex: 'un paysagiste', quoi: 'Les zones numérotées en légende avec leur montant, puis le détail avec les mêmes numéros et des positions (1.1, 1.2).', pour: 'Offres remises avec un plan ou un croquis numéroté.', code: 'Mise en page seule.' },
  { k: 'carnet', n: 'Carnet', ex: 'une entreprise d’entretien', quoi: 'La quantité d’abord (« 10 × »), le prix unitaire sous la désignation : une liste qui se lit sans colonnes.', pour: 'Entretien : beaucoup de passages, peu de lignes.', code: 'Mise en page seule.' },
  { k: 'saison', n: 'Saison', ex: 'une entreprise d’entretien', quoi: 'La période en tête, en grand, avec le début et le lieu. Les saisons ou les zones sur des bandes teintées.', pour: 'Contrats d’entretien à l’année.', code: 'Mise en page seule : la période est le champ « Durée » de l’offre.' },
];

const img = (f, alt) => `<img src="${IMG}/${f}.jpg" alt="${alt}" width="900" height="1273">`;
const vig = (f, nom, alt) => `<figure class="vig">${img(f, alt)}<figcaption>${nom}</figcaption></figure>`;
const vigsCommuns = COMMUNS.map(([k, n]) => vig('actuel-' + k, n, `Modèle ${n}, offre d’un peintre`)).join('');
const vigsBat = BATIMENT.map(([k, n]) => vig('actuel-' + k, n, `Modèle ${n}, offre d’un peintre`)).join('');
const vigsNeufs = l => l.map(m => vig(m.k, m.n, `Modèle ${m.n}, offre d’${m.ex}`)).join('');
const reponse = (id, titre, choix) => `<div class="reponse" data-decision="${id}" data-titre="${titre}" data-choix="${choix}"></div>`;
const carteActuel = ([k, n, a, b], groupe) => `<div class="modele"><figure>${img('actuel-' + k, `Modèle ${n} tel qu’il sort aujourd’hui, offre d’un peintre`)}</figure>
  <h3>${n} <span class="etat${groupe === 'Commun' ? '' : ' bat'}">${groupe}</span>${b ? ` <span class="etat pale">${a}</span>` : ''}</h3><p>${b || a}</p>
  ${reponse('tri-' + k, n + ' (proposé : ' + groupe + ')', 'Commun|Bâtiment')}</div>`;
const carteNeuf = m => `<div class="modele"><figure>${img(m.k, `Nouveau modèle ${m.n}, offre d’${m.ex}`)}</figure>
  <h3>${m.n} <span class="etat neuf">Nouveau</span></h3>
  <p>${m.quoi}</p><p><span class="lbl">Pour :</span> ${m.pour}</p><p><span class="lbl">Dans le code :</span> ${m.code}</p>${m.alerte ? `<p class="demande">${m.alerte}</p>` : ''}
  ${reponse('m-' + m.k, m.n, 'Garder|À retravailler|Écarter')}</div>`;

const html = `<!doctype html>
<html lang="fr-CH">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Douze modèles par métier · offreGen</title>
<style>
:root {
  --ink: #1B1F24; --muted: #5F6772; --line: #E1E4E8; --surface: #FFFFFF; --bg: #F3F4F6; --chip: #EDEFF2;
  --accent: #C4552D; --accent-soft: #FBEDE7; --on-accent: #fff; --ok: #1E7F4F; --ok-soft: #E6F4EC; --warn: #8A5A00; --bat: #1D4E89; --bat-soft: #E6EDF6;
  --mk-ink: var(--ink); --mk-bg: var(--bg); --mk-surface: var(--surface); --mk-line: var(--line); --mk-accent: var(--accent);
}
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) { --ink: #E7EAEE; --muted: #A3ABB6; --line: #30363D; --surface: #1C2026; --bg: #121519; --chip: #272C33; --accent: #F0906C; --accent-soft: #3A251D; --on-accent: #1A0E09; --ok: #5CC98F; --ok-soft: #173326; --warn: #E3B341; --bat: #8AB4EA; --bat-soft: #1B2A3D; }
}
:root[data-theme="dark"] { --ink: #E7EAEE; --muted: #A3ABB6; --line: #30363D; --surface: #1C2026; --bg: #121519; --chip: #272C33; --accent: #F0906C; --accent-soft: #3A251D; --on-accent: #1A0E09; --ok: #5CC98F; --ok-soft: #173326; --warn: #E3B341; --bat: #8AB4EA; --bat-soft: #1B2A3D; }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--ink); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
main { max-width: 1180px; margin: 0 auto; padding: 16px; }
h1 { font-size: 27px; line-height: 1.2; margin: 18px 0 8px; }
h2 { font-size: 22px; margin: 44px 0 8px; padding-top: 8px; }
h3 { font-size: 18px; margin: 0 0 6px; }
h4 { font-size: 13px; margin: 18px 0 8px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
p { margin: 0 0 10px; }
ul, ol { margin: 0 0 10px; padding-left: 20px; }
li { margin-bottom: 4px; }
.chapeau { color: var(--muted); max-width: 820px; }
.carte { background: var(--surface); border: 1px solid var(--line); border-radius: 14px; padding: 16px; margin: 14px 0; }
.note-p { font-size: 14px; color: var(--muted); }
.demande { font-size: 13px; color: var(--warn); }
figure { margin: 0; }
img { max-width: 100%; height: auto; }
.modele img, .vig img { width: 100%; display: block; border: 1px solid var(--line); border-radius: 4px; background: #fff; }

/* Les trois chiffres */
.trois { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin: 16px 0; }
.trois div { background: var(--surface); border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; }
.trois b { display: block; font-size: 30px; line-height: 1.1; }
.trois span { font-size: 14px; color: var(--muted); }
@media (max-width: 620px) { .trois { grid-template-columns: 1fr; } }

/* Démo : ce que voit chaque métier */
.onglets { display: flex; flex-wrap: wrap; gap: 8px; margin: 4px 0 6px; }
.onglets button { font: inherit; font-size: 15px; min-height: 44px; padding: 6px 16px; border-radius: 999px; border: 1px solid var(--line); background: var(--surface); color: var(--ink); cursor: pointer; }
.onglets button[aria-pressed="true"] { background: var(--ink); border-color: var(--ink); color: var(--surface); font-weight: 600; }
.vigs { display: grid; grid-template-columns: repeat(6, 1fr); gap: 10px; }
@media (max-width: 980px) { .vigs { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 460px) { .vigs { grid-template-columns: repeat(2, 1fr); } }
.vig figcaption { font-size: 13px; font-weight: 600; text-align: center; margin-top: 5px; }
.demo h4 { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.demo h4:first-child { margin-top: 6px; }
.compte { font-size: 11px; font-weight: 700; letter-spacing: .04em; border-radius: 6px; padding: 2px 8px; background: var(--chip); color: var(--muted); text-transform: none; }

/* Planche */
.planche { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px; margin-top: 12px; }
.modele { background: var(--surface); border: 1px solid var(--line); border-radius: 14px; padding: 12px; }
.modele figure { margin: 0 0 10px; }
.modele h3 { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.etat { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; border-radius: 6px; padding: 2px 8px; background: var(--ok-soft); color: var(--ok); }
.etat.neuf { background: var(--accent-soft); color: var(--accent); }
.etat.bat { background: var(--bat-soft); color: var(--bat); }
.etat.pale { background: var(--chip); color: var(--muted); }
.modele p { font-size: 14px; margin-bottom: 6px; }
.modele .lbl { color: var(--muted); }

/* Tableau des métiers */
.metiers { border-collapse: collapse; width: 100%; font-size: 15px; }
.metiers th { text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); padding: 6px 8px; border-bottom: 1px solid var(--line); }
.metiers td { padding: 7px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
.metiers b { color: var(--accent); }

/* Réponses */
.reponse { border-top: 1px dashed var(--line); margin-top: 12px; padding-top: 10px; }
.reponse .boutons { display: flex; gap: 8px; flex-wrap: wrap; }
.reponse button { font: inherit; font-size: 14px; min-height: 44px; padding: 6px 14px; border-radius: 10px; border: 1px solid var(--line); background: var(--surface); color: var(--ink); cursor: pointer; }
.reponse button[aria-pressed="true"] { background: var(--ink); border-color: var(--ink); color: var(--surface); }
.reponse textarea { width: 100%; margin-top: 8px; font: inherit; font-size: 14px; border: 1px solid var(--line); border-radius: 10px; padding: 8px; background: var(--surface); color: var(--ink); min-height: 44px; }
.recap textarea { width: 100%; min-height: 220px; font: 13px/1.4 ui-monospace, Consolas, monospace; border: 1px solid var(--line); border-radius: 10px; padding: 10px; background: var(--surface); color: var(--ink); }
.recap button { font: inherit; min-height: 44px; padding: 8px 16px; border-radius: 10px; border: 0; background: var(--accent); color: var(--on-accent); cursor: pointer; font-weight: 600; }
</style>
</head>
<body>
<main>
<h1>Douze modèles par métier : six communs, six du métier</h1>
<p class="chapeau">Aujourd’hui les douze modèles sont les mêmes pour tous : un informaticien y trouve Chantier et Marge, pensés pour des pièces. Proposition : chaque compte voit toujours douze modèles, six communs à tous et six de son activité. L’activité existe déjà dans les réglages (Bâtiment, Extérieur, Prestations) : c’est elle qui choisit les six.</p>
<div class="trois">
  <div><b>12</b><span>modèles à l’écran pour chaque compte, comme aujourd’hui</span></div>
  <div><b>6 + 6</b><span>six communs à tous les métiers, six propres à l’activité</span></div>
  <div><b>24</b><span>gabarits en tout : les douze d’aujourd’hui, douze nouveaux</span></div>
</div>
<nav id="mk-toc"></nav>

<h2 id="demo" data-toc="Par métier">Ce que voit chaque métier</h2>
<p class="chapeau">Touche un métier : les six du haut changent, les six du bas restent.</p>
<div class="carte demo">
  <div class="onglets" role="group" aria-label="Activité du compte">
    <button type="button" data-vue="auj" aria-pressed="false">Aujourd’hui</button>
    <button type="button" data-vue="batiment" aria-pressed="false">Bâtiment</button>
    <button type="button" data-vue="exterieur" aria-pressed="false">Extérieur</button>
    <button type="button" data-vue="prestations" aria-pressed="true">Prestations</button>
  </div>
  <div data-pour="prestations"><h4>Pour les prestations <span class="compte">6 nouveaux</span></h4><div class="vigs">${vigsNeufs(PRESTATIONS)}</div></div>
  <div data-pour="exterieur" hidden><h4>Pour l’extérieur <span class="compte">6 nouveaux</span></h4><div class="vigs">${vigsNeufs(EXTERIEUR)}</div></div>
  <div data-pour="batiment" hidden><h4>Pour le bâtiment <span class="compte">6</span></h4><div class="vigs">${vigsBat}</div></div>
  <div data-pour="batiment exterieur prestations"><h4>Pour tous les métiers <span class="compte">6</span></h4><div class="vigs">${vigsCommuns}</div></div>
  <div data-pour="auj" hidden>
    <h4>Les mêmes douze pour tous les métiers <span class="compte">12</span></h4>
    <div class="vigs">${vigsCommuns}${vigsBat}</div>
  </div>
  <p class="note-p" style="margin:12px 0 0">Les six communs sont montrés avec l’offre du peintre. Chez un prestataire, l’application y écrit déjà ses mots (« Détail des prestations », « Lieu ») : réglage du 22 novembre, lu dans le code, non recapturé ici.</p>
  ${reponse('principe', 'Principe : six communs et six par activité', 'Valider|Pas valider')}
</div>

<h2 id="tri" data-toc="Tri des douze">Les douze d’aujourd’hui, en deux groupes</h2>
<p class="chapeau">Trois sont du bâtiment par leur structure : Chantier, Récapitulatif, Marge. Pour arriver à six, j’y ajoute Technique, Enseigne et Atelier, par le ton : ce sont ces trois-là qui se discutent. Sous chaque modèle, garde mon groupe ou change-le.</p>
<h4>Communs à tous les métiers</h4>
<div class="planche">${COMMUNS.map(m => carteActuel(m, 'Commun')).join('\n')}</div>
<h4>Bâtiment</h4>
<div class="planche">${BATIMENT.map(m => carteActuel(m, 'Bâtiment')).join('\n')}</div>

<h2 id="prestations" data-toc="Prestations">Prestations : six nouveaux modèles</h2>
<p class="chapeau">Informatique, conseil, marketing. Trois entreprises inventées, des lignes et des prix pris au catalogue de l’application. Chaque modèle range autrement ce que l’offre porte déjà : lignes, catégories, texte avant les lignes, début, durée.</p>
<div class="planche">${PRESTATIONS.map(carteNeuf).join('\n')}</div>

<h2 id="exterieur" data-toc="Extérieur">Extérieur : six nouveaux modèles</h2>
<p class="chapeau">Paysagiste, jardinier, entretien. Deux entreprises inventées : un aménagement de jardin par zone, avec une variante et une option, et un entretien à la saison.</p>
<div class="planche">${EXTERIEUR.map(carteNeuf).join('\n')}</div>

<h2 id="questions" data-toc="Questions">Ce qui reste à trancher</h2>
<div class="carte">
  <h3>Q1. Un compte voit ses douze, ou aussi ceux des autres métiers ?</h3>
  <p>Un paysagiste qui pose aussi des dalles peut vouloir Chantier. Je propose A : douze, c’est ta consigne, et l’activité se change dans les réglages.</p>
  ${reponse('q1', 'Q1. Modèles des autres métiers', 'A. Ses douze seulement|B. Ses douze et un lien vers les autres')}
</div>
<div class="carte">
  <h3>Q2. Le compte dont le modèle actuel sort de ses douze</h3>
  <p>Exemples : un informaticien réglé sur Technique, un paysagiste passé sur Chantier. Je propose A, pour la raison retenue le 23 novembre sur les phrases : un document garde son allure tant que son auteur n’a rien demandé. Comptes concernés : ceux du site de test, non comptés.</p>
  ${reponse('q2', 'Q2. Modèle actuel hors des douze', 'A. Il le garde tant qu’il n’en change pas|B. Il passe au modèle proposé pour son métier')}
</div>
<div class="carte">
  <h3>Q3. Le modèle proposé à la création du compte</h3>
  <table class="metiers">
    <tr><th>Métier</th><th>Aujourd’hui</th><th>Proposé</th></tr>
    <tr><td>Paysagiste</td><td>Épuré</td><td><b>Jardin</b></td></tr>
    <tr><td>Informatique</td><td>Technique</td><td><b>Étapes</b></td></tr>
    <tr><td>Conseil</td><td>Lettre</td><td><b>Articles</b></td></tr>
    <tr><td>Marketing</td><td>Moderne</td><td><b>Proposition</b></td></tr>
    <tr><td>Autre prestation</td><td>Sobre</td><td>Sobre</td></tr>
    <tr><td>Les sept métiers du bâtiment</td><td colspan="2">Inchangé (peintre Marge, plâtrier Chantier, carreleur Sobre, maçon Bandeau, sanitaire Technique, menuisier Atelier, sols Moderne)</td></tr>
  </table>
  ${reponse('q3', 'Q3. Modèle proposé par métier', 'Valider|À revoir')}
</div>
<div class="carte">
  <h3>Q4. Les noms</h3>
  <p>Prestations : Proposition, Étapes, Régie, Abonnement, Forfait, Articles. Extérieur : Jardin, Terrain, Zones, Plan, Carnet, Saison. Les deux groupes de l’écran : « Pour votre métier » et « Pour tous les métiers », à la place des quatre familles d’aujourd’hui (Classiques, Couleur, Détaillés, Simples).</p>
  ${reponse('q4', 'Q4. Noms des modèles et des deux groupes', 'Valider|À revoir')}
</div>
<div class="carte">
  <h3>Q5. Par quoi commencer</h3>
  <p>Douze gabarits de plus, c’est le travail des lots 5, 6 et 8 de novembre une seconde fois : chaque modèle en offre et en facture avec sa section de paiement QR, ses tests, ses cas limites (logo haut, logo large, couleur claire, nom long, offre de plusieurs pages). Je propose A : tu peux recetter les prestations sur tes propres offres.</p>
  ${reponse('q5', 'Q5. Ordre', 'A. Prestations d’abord|B. Extérieur d’abord|C. Les douze ensemble')}
</div>

<h2 id="preuves" data-toc="Preuves">Ce qui est prouvé, ce qui reste à prouver</h2>
<div class="carte">
  <p><b>Mesuré sur les douze feuilles nouvelles</b> (Chromium, feuille de 794 px) : chacune tient sur une page avec son offre de six à huit lignes ; l’adresse du client est à 182 px du haut et 446 px du bord gauche, la place de la fenêtre d’enveloppe des douze modèles actuels ; rien ne dépasse des marges ni ne passe sous l’adresse. Polices : celles du document (Roboto, Archivo, Barlow Condensed, IBM Plex, Source Serif 4). Mise en page en tableaux, sans grille ni flexbox : la contrainte du générateur de PDF.</p>
  <p><b>Chaque feuille nouvelle porte</b> les conditions, les « non compris », les deux signatures, le pied avec l’IBAN et la page. Options sous le total : Forfait, Jardin, Zones. Variante sous sa ligne : Jardin, Terrain, Zones, Plan.</p>
  <p><b>Reste à prouver, avant d’écrire un gabarit :</b></p>
  <ul>
    <li>le rendu par dompdf (coins arrondis de Saison et de Plan, cadres de Zones d’une page à l’autre, interlignes) ;</li>
    <li>une offre de quarante lignes, une facture avec sa section QR, un logo réel, une couleur claire ;</li>
    <li>Abonnement et Régie sur une offre sans ligne au mois, à l’heure ou au jour ;</li>
    <li>l’avis d’un informaticien, d’un consultant et d’un paysagiste : aucun n’a vu ces feuilles.</li>
  </ul>
</div>

<h2 id="recap" data-toc="Copier">Tes réponses</h2>
<div class="recap carte">
  <textarea id="texte-recap" readonly aria-label="Récapitulatif de tes réponses"></textarea>
  <p style="margin-top:8px"><button type="button" id="copier">Copier le texte</button> <span class="note-p" id="copie"></span></p>
</div>
</main>

<script>
'use strict';
(function () {
  // Démo : les blocs « data-pour » se montrent selon le métier touché.
  var onglets = Array.prototype.slice.call(document.querySelectorAll('.onglets button'));
  var blocsVue = Array.prototype.slice.call(document.querySelectorAll('.demo [data-pour]'));
  function voir(vue) {
    onglets.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.vue === vue ? 'true' : 'false'); });
    blocsVue.forEach(function (b) { b.hidden = b.dataset.pour.split(' ').indexOf(vue) < 0; });
  }
  onglets.forEach(function (b) { b.addEventListener('click', function () { voir(b.dataset.vue); }); });

  var CLE = 'offregen-modeles-activites-2026-12-02';
  var etat = {};
  try { etat = JSON.parse(localStorage.getItem(CLE) || '{}') || {}; } catch (e) { etat = {}; }
  function garder() { try { localStorage.setItem(CLE, JSON.stringify(etat)); } catch (e) { /* stockage refusé : les réponses restent à l'écran */ } }
  var blocs = Array.prototype.slice.call(document.querySelectorAll('.reponse'));
  function recap() {
    var lignes = ['Douze modèles par métier, maquette du 2026-12-02', ''];
    blocs.forEach(function (b) {
      var r = etat[b.dataset.decision] || {};
      lignes.push(b.dataset.titre + ' : ' + (r.choix || 'sans réponse') + (r.note ? ' · ' + r.note : ''));
    });
    document.getElementById('texte-recap').value = lignes.join('\\n');
  }
  blocs.forEach(function (b) {
    var id = b.dataset.decision, r = etat[id] || (etat[id] = {});
    var boite = document.createElement('div'); boite.className = 'boutons';
    b.dataset.choix.split('|').forEach(function (c) {
      var bt = document.createElement('button'); bt.type = 'button'; bt.textContent = c;
      bt.setAttribute('aria-pressed', r.choix === c ? 'true' : 'false');
      bt.addEventListener('click', function () {
        r.choix = r.choix === c ? '' : c;
        Array.prototype.forEach.call(boite.children, function (x) { x.setAttribute('aria-pressed', x.textContent === r.choix ? 'true' : 'false'); });
        garder(); recap();
      });
      boite.appendChild(bt);
    });
    var ta = document.createElement('textarea'); ta.placeholder = 'Commentaire'; ta.value = r.note || '';
    ta.setAttribute('aria-label', 'Commentaire : ' + b.dataset.titre);
    ta.addEventListener('input', function () { r.note = ta.value.trim(); garder(); recap(); });
    b.appendChild(boite); b.appendChild(ta);
  });
  document.getElementById('copier').addEventListener('click', function () {
    var t = document.getElementById('texte-recap'), s = document.getElementById('copie');
    function fait() { s.textContent = 'Copié.'; }
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t.value).then(fait, function () { t.select(); s.textContent = 'Sélectionné : Ctrl+C pour copier.'; }); }
    else { t.select(); s.textContent = 'Sélectionné : Ctrl+C pour copier.'; }
  });
  recap();
})();
</script>
</body>
</html>
`;
fs.writeFileSync(SORTIE, html, 'utf8');
console.log('écrit', SORTIE, html.length, 'caractères');

// Monte MAQUETTE-logos.html (2026-12-04) à partir des captures et du relevé de logos10.js.
'use strict';
const fs = require('fs');
const path = require('path');
const SORTIE = process.argv[2];
const R = JSON.parse(fs.readFileSync(path.join(__dirname, 'logos10-releve.json'), 'utf8'));
const IMG = 'MAQUETTE-logos-img';
const G = { sobre: 'Sobre', bandeau: 'Bandeau', lateral: 'Latéral', atelier: 'Atelier' };
const LOGOS = [
  ['01-large', 'Logo large, emblème et nom', 'ok', 'Rien ne change : la règle actuelle est faite pour lui.', 'Dans Latéral, la colonne de 170 px le réduit à 34 px de haut. C’est la limite du gabarit, pas de la règle.', 'Bon'],
  ['02-tres-large', 'Logo très large, texte seul', 'mieux', 'Un peu plus large : 300 px au lieu de 250 dans l’en-tête courant et dans Atelier, 280 px dans le cartouche de Bandeau.', 'Dans Latéral, il reste à 19 px de haut : illisible à l’impression. Un compte qui a ce logo ne devrait pas se voir proposer Latéral en premier.', 'Bon, « centre verticalement »', 'Centré dans la hauteur de 50 px : en-tête courant, cartouche de Bandeau, Atelier. Dans Latéral, la carte prend la hauteur du logo : rien à centrer.'],
  ['03-deux-pour-un', 'Logo intermédiaire, nom sur deux lignes', 'mieux', '64 px de haut au lieu de 50 dans l’en-tête courant et dans Bandeau.', 'Atelier et Latéral ne changent pas.', 'Bon'],
  ['04-carre', 'Logo carré plein', 'mieux', '76 px au lieu de 50 dans l’en-tête courant et dans Bandeau, 110 px au lieu de 70 dans Latéral.', 'Atelier reste à 50 px (voir la décision plus bas).', 'Bon, « a centrer en lattéral »', 'Centré dans la carte de Latéral.'],
  ['05-rond', 'Logo rond, sans nom', 'mieux', 'Même gain que le carré. Le nom de l’entreprise ne figure que dans les coordonnées.', 'Dans Atelier, le logo rond centré de 50 px laisse l’en-tête sans nom lisible : la ligne du dessous ne porte que l’adresse.', 'Bon, « a centrer en latéral »', 'Centré dans la carte de Latéral.'],
  ['06-hauteur', 'Logo en hauteur', 'mieux', '51 × 76 px au lieu de 33 × 50 ; dans Latéral, 73 × 110 px.', 'Le texte du logo reste petit dans l’en-tête courant. Un logo en hauteur va mieux dans Latéral.', 'Bon', 'Par cohérence, centré lui aussi dans la carte de Latéral, comme tout logo plus étroit qu’elle. Tu ne l’avais pas demandé pour celui-ci.'],
  ['07-marges-large', 'Logo large exporté avec des marges blanches', 'corrige', 'Marges rognées à l’envoi : le dessin double de taille et s’aligne sur la marge de gauche.', 'Dans Latéral, l’image actuelle remplit la boîte mais le dessin n’en occupe que la moitié.', 'Bon'],
  ['08-marges-carre', 'Emblème perdu au milieu d’un carré blanc', 'corrige', 'Aujourd’hui la goutte fait 22 px de haut. Rognée, elle monte à 76 px, 110 px dans Latéral.', 'Dans Bandeau, le cartouche actuel est presque vide.', 'Bon', 'Par cohérence, centré lui aussi dans la carte de Latéral, comme tout logo plus étroit qu’elle. Tu ne l’avais pas demandé pour celui-ci.'],
  ['09-blanc', 'Logo blanc sur fond transparent', 'corrige', 'Aujourd’hui : blanc sur blanc, quatre en-têtes vides. Retenu : le fichier est refusé, la feuille porte le nom.', 'Dans le tableau, la colonne de droite donne la taille du nom affiché à la place du logo.', 'Bon, « centrer le latéral », et « Refuser avec un message »', 'Le fichier est refusé à l’envoi : le compte reste sans logo et la feuille porte le nom de l’entreprise, comme tout compte sans logo. Ton « centrer le latéral » n’a donc plus d’objet. Message : « Ce logo est clair : il ne se verrait pas sur une feuille blanche. Envoyez sa version foncée. »'],
  ['10-fond-sombre', 'Logo livré sur son fond sombre', 'ok', 'Rien ne change, et rien à corriger : le logo sort tel qu’il a été envoyé.', 'La couleur du compte, tirée du logo, donne un Bandeau et un Latéral presque noirs : beaucoup d’encre. Lu dans le code : cette couleur vient de la teinte la plus fréquente du logo.'],
];
const ETAT = { ok: ['Inchangé', ''], mieux: ['Plus grand', 'ok'], corrige: ['Défaut corrigé', 'ok'] };
const dim = x => `${x.w} × ${x.h}`;
const section = ([k, titre, e, quoi, limite, rep, fait], i) => {
  const a = R[k].auj, p = R[k].prop;
  const lignes = a.map((x, j) => `<tr><td>${G[x.g]}</td><td>${dim(x)}</td><td>${dim(p[j])}</td><td>${x.w === p[j].w && x.h === p[j].h ? 'identique' : (p[j].h > x.h || p[j].w > x.w ? 'plus grand' : 'rogné')}</td></tr>`).join('');
  return `<h2 id="l${i + 1}" data-toc="${i + 1}">${i + 1}. ${titre} <span class="etat ${ETAT[e][1]}">${ETAT[e][0]}</span></h2>
<div class="bloc">
<div class="mk-compare">
<figure><img src="${IMG}/logos10-${k}-auj.jpg" alt="${titre}, règle actuelle, dans quatre gabarits" width="900" height="1431"><figcaption>Aujourd’hui</figcaption></figure>
<figure><img src="${IMG}/logos10-${k}-prop.jpg" alt="${titre}, règle proposée, dans quatre gabarits" width="900" height="1431"><figcaption>Proposé</figcaption></figure>
</div>
<p>${quoi}</p><p class="limite">${limite}</p>
<table class="mes"><tr><th>Gabarit</th><th>Aujourd’hui (px)</th><th>Proposé (px)</th><th></th></tr>${lignes}</table>
${rep ? `<p class="regle-x"><b>Ta réponse du 4 décembre :</b> ${rep}.</p>` : ''}${fait ? `<p><b>Appliqué :</b> ${fait}</p>` : ''}
${!rep || fait ? `<div class="reponse" data-decision="logo-${k}" data-titre="Logo ${i + 1}, ${titre.toLowerCase()}${fait ? ' (corrigé)' : ''}" data-choix="${fait ? 'Valider|À revoir' : 'Bon|À revoir'}"></div>` : ''}
</div>`;
};

const html = `<!doctype html>
<html lang="fr-CH">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dix logos dans quatre gabarits · offreGen</title>
<style>
:root { --ink:#1B1F24; --muted:#5F6772; --line:#E1E4E8; --surface:#FFFFFF; --bg:#F3F4F6; --chip:#EDEFF2; --accent:#C4552D; --accent-soft:#FBEDE7; --on-accent:#fff; --ok:#1E7F4F; --ok-soft:#E6F4EC;
  --mk-ink:var(--ink); --mk-bg:var(--bg); --mk-surface:var(--surface); --mk-line:var(--line); --mk-accent:var(--accent); }
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) { --ink:#E7EAEE; --muted:#A3ABB6; --line:#30363D; --surface:#1C2026; --bg:#121519; --chip:#272C33; --accent:#F0906C; --accent-soft:#3A251D; --on-accent:#1A0E09; --ok:#5CC98F; --ok-soft:#173326; } }
:root[data-theme="dark"] { --ink:#E7EAEE; --muted:#A3ABB6; --line:#30363D; --surface:#1C2026; --bg:#121519; --chip:#272C33; --accent:#F0906C; --accent-soft:#3A251D; --on-accent:#1A0E09; --ok:#5CC98F; --ok-soft:#173326; }
* { box-sizing: border-box; }
body { margin:0; background:var(--bg); color:var(--ink); font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
main { max-width:1180px; margin:0 auto; padding:16px; }
h1 { font-size:27px; line-height:1.2; margin:18px 0 8px; }
h2 { font-size:21px; margin:40px 0 8px; padding-top:8px; }
p { margin:0 0 10px; } ul { margin:0 0 10px; padding-left:20px; } li { margin-bottom:4px; }
.chapo { color:var(--muted); max-width:860px; }
.bloc { background:var(--surface); border:1px solid var(--line); border-radius:10px; padding:16px; margin:0 0 16px; overflow-x:auto; }
.regle td, .regle th { min-width:88px; }
.etat { display:inline-block; font-size:12px; font-weight:600; padding:2px 8px; border-radius:20px; background:var(--chip); color:var(--muted); vertical-align:3px; }
.etat.ok { background:var(--ok-soft); color:var(--ok); }
.limite { color:var(--muted); }
.regle-x { background:var(--ok-soft); color:var(--ok); border-radius:8px; padding:6px 10px; }
.regle-x b { font-weight:600; }
.mk-compare { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin:4px 0 12px; }
.mk-compare figure { margin:0; } .mk-compare img { width:100%; height:auto; display:block; border:1px solid var(--line); border-radius:6px; background:#fff; }
figcaption { font-size:13px; color:var(--muted); padding-top:4px; }
@media (max-width:640px) { .mk-compare { grid-template-columns:1fr; } }
table.mes, table.regle { border-collapse:collapse; font-size:14px; width:100%; max-width:640px; margin:0 0 4px; }
.mes th, .mes td, .regle th, .regle td { text-align:left; padding:4px 12px 4px 0; border-top:1px solid var(--line); }
.mes th, .regle th { border-top:0; color:var(--muted); font-weight:600; }
.reponse { border-top:1px solid var(--line); margin-top:12px; padding-top:12px; }
.reponse .q { font-weight:600; margin-bottom:6px; }
.reponse .avis { color:var(--muted); font-size:14px; margin-bottom:8px; }
.reponse button { font:inherit; font-size:15px; padding:7px 14px; margin:0 6px 6px 0; border:1px solid var(--line); border-radius:8px; background:var(--surface); color:var(--ink); cursor:pointer; }
.reponse button[aria-pressed="true"] { background:var(--accent); border-color:var(--accent); color:var(--on-accent); }
.reponse textarea { display:block; width:100%; min-height:44px; font:inherit; font-size:15px; padding:8px; border:1px solid var(--line); border-radius:8px; background:var(--surface); color:var(--ink); }
#recap { width:100%; min-height:240px; font:13px/1.5 ui-monospace,Consolas,monospace; padding:10px; border:1px solid var(--line); border-radius:8px; background:var(--surface); color:var(--ink); }
#copier { font:inherit; padding:9px 16px; border:0; border-radius:8px; background:var(--accent); color:var(--on-accent); cursor:pointer; margin:8px 0; }
</style>
</head>
<body>
<main>
<h1>Dix logos dans quatre gabarits</h1>
<p class="chapo">Chaque logo est montré dans les quatre endroits où une feuille le pose : l’en-tête courant (Sobre et la plupart des modèles), le cartouche de Bandeau, la colonne de Latéral, le centre d’Atelier. À gauche la règle d’aujourd’hui, à droite la règle retenue, corrigée d’après tes réponses du 4 décembre. Clique une image pour l’agrandir.</p>
<nav id="mk-toc"></nav>

<h2 id="regle" data-toc="Règle">La règle, aujourd’hui et proposée</h2>
<div class="bloc">
<table class="regle">
<tr><th>Forme du logo</th><th>Aujourd’hui</th><th>En-tête et Bandeau</th><th>Latéral</th><th>Atelier</th></tr>
<tr><td>Très large (6 pour 1 et plus)</td><td>250 × 50</td><td>300 × 50 (280 dans Bandeau)</td><td>170 × 70</td><td>300 × 50</td></tr>
<tr><td>Large (3 pour 1 et plus)</td><td>250 × 50</td><td>250 × 50</td><td>170 × 70</td><td>250 × 50</td></tr>
<tr><td>Intermédiaire</td><td>250 × 50</td><td>190 × 64</td><td>170 × 90</td><td>250 × 50</td></tr>
<tr><td>Carré, rond, en hauteur</td><td>250 × 50</td><td>114 × 76</td><td>120 × 110</td><td>250 × 50</td></tr>
</table>
<p style="margin-top:10px">Boîtes maximales en pixels de la feuille ; aujourd’hui Latéral a déjà sa boîte de 170 × 70. S’y ajoutent deux traitements à l’envoi : les marges blanches sont rognées, un logo clair sur fond transparent est signalé.</p>
<ul>
<li><b>Mesuré</b> sur les quatre-vingts en-têtes : l’adresse du client reste à 182 px du haut et 446 px de la gauche, la place de la fenêtre de l’enveloppe. Aucun logo ne sort de son cadre.</li>
<li><b>Ce que ces images sont</b> : une reproduction des règles de <code>public/css/document.css</code> avec dix logos inventés. Elles ne sortent pas de l’application.</li>
<li><b>Sans preuve</b> : un vrai fichier passé par l’envoi, le rendu par dompdf, le rognage par ffmpeg, les huit autres gabarits (leur en-tête est celui de Sobre, à vérifier un par un).</li>
</ul>
</div>

${LOGOS.map(section).join('\n')}

<h2 id="decisions" data-toc="Réglé">Ce qui est réglé</h2>
<div class="bloc">
<table class="regle">
<tr><th>Décision</th><th>Ta réponse du 4 décembre</th></tr>
<tr><td>Boîte selon la forme du logo</td><td>Valider</td></tr>
<tr><td>Rogner les marges blanches à l’envoi</td><td>Valider</td></tr>
<tr><td>Logo clair sur fond transparent</td><td>Refuser avec un message</td></tr>
<tr><td>Atelier : le logo carré reste à 50 px</td><td>Laisser à 50 px</td></tr>
<tr><td>Couleur du compte tirée d’un logo sombre</td><td>Laisser</td></tr>
<tr><td>Conseiller un gabarit selon la forme du logo</td><td>À creuser : noté dans le journal du chantier, rien de dessiné</td></tr>
</table>
<p style="margin-top:10px">Deux règles ajoutées d’après tes commentaires : un logo plus bas que 50 px se centre dans cette hauteur ; dans Latéral, un logo plus étroit que la carte se centre. Reste ouvert : le logo 10, sans réponse, et ta validation des six feuilles corrigées.</p>
</div>

<h2 id="copie" data-toc="Copier">Tes réponses</h2>
<div class="bloc">
<button id="copier" type="button">Copier le texte</button>
<textarea id="recap" readonly></textarea>
</div>
</main>
<script>
(function () {
  var CLE = 'offregen-logos-dix-reprise', etat = {};
  try { etat = JSON.parse(localStorage.getItem(CLE) || '{}'); } catch (e) { etat = {}; }
  function garder() { try { localStorage.setItem(CLE, JSON.stringify(etat)); } catch (e) {} recap(); }
  function recap() {
    var l = ['Réponses à la maquette « Dix logos dans quatre gabarits », reprise', ''];
    document.querySelectorAll('.reponse').forEach(function (r) {
      var e = etat[r.dataset.decision] || {};
      l.push('- ' + r.dataset.titre + ' : ' + (e.choix || '(sans réponse)') + (e.note ? ' | ' + e.note : ''));
    });
    document.getElementById('recap').value = l.join('\\n');
  }
  document.querySelectorAll('.reponse').forEach(function (r) {
    var id = r.dataset.decision, e = etat[id] || (etat[id] = {});
    var q = document.createElement('div'); q.className = 'q'; q.textContent = r.dataset.titre; r.appendChild(q);
    if (r.dataset.avis) { var a = document.createElement('div'); a.className = 'avis'; a.textContent = r.dataset.avis; r.appendChild(a); }
    r.dataset.choix.split('|').forEach(function (c) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = c; b.setAttribute('aria-pressed', e.choix === c ? 'true' : 'false');
      b.addEventListener('click', function () {
        e.choix = e.choix === c ? '' : c;
        r.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x.textContent === e.choix ? 'true' : 'false'); });
        garder();
      });
      r.appendChild(b);
    });
    var t = document.createElement('textarea'); t.placeholder = 'Commentaire'; t.value = e.note || ''; t.setAttribute('aria-label', 'Commentaire : ' + r.dataset.titre);
    t.addEventListener('input', function () { e.note = t.value; garder(); });
    r.appendChild(t);
  });
  document.getElementById('copier').addEventListener('click', function () {
    var z = document.getElementById('recap'); z.select();
    if (navigator.clipboard) { navigator.clipboard.writeText(z.value).catch(function () { document.execCommand('copy'); }); } else { document.execCommand('copy'); }
    this.textContent = 'Copié';
  });
  recap();
})();
</script>
</body>
</html>
`;
fs.writeFileSync(SORTIE, html, 'utf8');
console.log('écrit', SORTIE, html.length, 'caractères');

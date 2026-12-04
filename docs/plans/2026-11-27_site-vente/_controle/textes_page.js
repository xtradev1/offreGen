// Page de correction des textes (choix M7 A, 30 novembre) : tous les textes de la page A, de l'essai, du script et du courriel,
// chacun dans une case que Xavier corrige ; ses corrections restent dans son navigateur et se copient pour la conversation.
// Usage : MK_PLAYWRIGHT=… MK_CHROMIUM=… node _controle/textes_page.js <dossier du chantier>
// Écrit MAQUETTE-textes.html ; l'injecteur du kit des maquettes passe ensuite dessus.
const pw = require(process.env.MK_PLAYWRIGHT);
const fs = require('fs');
const path = require('path');
const dossier = process.argv[2];
const url = (f) => 'file:' + path.join(dossier, f).replace(/\\/g, '/');

function extraire() {
  const BLOCS = new Set(['H1', 'H2', 'H3', 'H4', 'P', 'LI', 'BUTTON', 'SUMMARY', 'LABEL', 'FIGCAPTION', 'TH', 'TD', 'A', 'DT', 'DD', 'OPTION']);
  const NOMS = { lancement: 'Bandeau du haut', nav: 'Menu' };
  const zone = (el) => {
    const e = el.closest('.ecr[data-s]');
    if (e) return 'Essai : écran « ' + e.dataset.s + ' »';
    if (el.closest('dialog')) return 'Essai : en-tête et pied';
    const s = el.closest('section[id]');
    if (s) { const h = s.querySelector('h2'); return (h ? h.textContent.replace(/\s+/g, ' ').trim() : s.id) + (s.id === 'produit' ? ', masquée dans A et B (choix S4)' : '') + ' (#' + s.id + ')'; }
    if (el.closest('.lancement')) return NOMS.lancement;
    if (el.closest('nav')) return NOMS.nav;
    if (el.closest('header, .bande')) return 'Bande du logo';
    if (el.closest('footer')) return 'Pied de page';
    return 'Haut de page';
  };
  const sortie = [];
  for (const el of document.body.querySelectorAll('*')) {
    if (!BLOCS.has(el.tagName)) continue;
    if (el.closest('script, style, svg, .note-maquette, [aria-hidden="true"]')) continue;
    if ([...el.querySelectorAll('*')].some((d) => BLOCS.has(d.tagName))) continue;
    const t = el.textContent.replace(/\s+/g, ' ').trim();
    if (!t || !/[a-zàâçéèêëîïôûùüÿœ]{2}/i.test(t)) continue;
    sortie.push({ zone: zone(el), balise: el.tagName.toLowerCase(), texte: t });
  }
  return sortie;
}

function echapper(s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM });
  const page = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  const lire = async (f) => { await page.goto(url(f)); await page.waitForTimeout(500); return page.evaluate(extraire); };
  const a = await lire('MAQUETTE-site-vente-a.html');
  const bb = await lire('MAQUETTE-site-vente-b.html');
  const courriel = await lire('MAQUETTE-site-vente-courriel.html');
  await b.close();

  const vus = new Set(a.map((x) => x.texte));
  const seulB = bb.filter((x) => !vus.has(x.texte)).map((x) => ({ zone: 'Scénario B seulement : ' + x.zone, balise: x.balise, texte: x.texte }));
  const mails = courriel.map((x) => ({ zone: 'Le courriel qui apporte l\'offre', balise: x.balise, texte: x.texte }));
  // Les textes que le script affiche (essai, compte, messages) : chaînes françaises de sources/vente.js.
  const js = fs.readFileSync(path.join(dossier, 'sources', 'vente.js'), 'utf8');
  // Lecture caractère par caractère : les commentaires sont sautés, chaque chaîne est lue jusqu'à son vrai guillemet fermant.
  // Une barre oblique après un opérateur, une parenthèse ouvrante ou « return » ouvre une expression régulière : on la saute.
  const chaines = [];
  let avant = '';
  for (let i = 0; i < js.length; i++) {
    const c = js[i], d = js[i + 1];
    if (c === '/' && d === '/') { while (i < js.length && js[i] !== '\n') i++; continue; }
    if (c === '/' && d === '*') { i = js.indexOf('*/', i + 2); if (i < 0) break; i++; continue; }
    if (c === '/' && (avant === '' || '(,=:[!&|?{};+-*%<>~^'.includes(avant) || /\breturn$/.test(js.slice(Math.max(0, i - 8), i).trimEnd()))) {
      let j = i + 1, classe = false;
      for (; j < js.length; j++) {
        if (js[j] === '\\') { j++; continue; }
        if (js[j] === '[') classe = true; else if (js[j] === ']') classe = false;
        else if (js[j] === '/' && !classe) break;
        else if (js[j] === '\n') break;
      }
      while (/[a-z]/.test(js[j + 1] || '')) j++;
      i = j; avant = '/'; continue;
    }
    if (c === '\'' || c === '"' || c === '`') {
      let s = '', j = i + 1;
      for (; j < js.length && js[j] !== c; j++) { if (js[j] === '\\') { s += js[j + 1]; j++; } else s += js[j]; }
      chaines.push(s); i = j; avant = c; continue;
    }
    if (!/\s/.test(c)) avant = c;
  }
  const script = [];
  for (const brut of chaines) {
    const t = brut.replace(/\s+/g, ' ').trim();
    if (t.length < 8 || !/ /.test(t) || !/[a-zàâçéèêëîïôûùüÿœ]{3}/i.test(t)) continue;
    if (/[{}<>=;$|\\]|^\s*[.#(\[]|\)\s*$|^[a-z-]+:\s|\b(px|var|rgba|null|true|false)\b|^\(|reduce\)/.test(t)) continue;
    if (t === 'use strict' || /^[a-z]+(, ?[.#]?[a-z][\w-]*)+$/.test(t)) continue;
    script.push({ zone: 'Textes affichés par le script (essai, compte, messages)', balise: 'js', texte: t });
  }
  const tous = [];
  const deja = new Set();
  for (const x of a.concat(seulB, script, mails)) {
    const cle = x.zone + '|' + x.texte;
    if (deja.has(cle)) continue;
    deja.add(cle);
    tous.push(x);
  }

  // Regroupement par zone, dans l'ordre d'apparition.
  const zones = [];
  const parZone = new Map();
  for (const x of tous) {
    if (!parZone.has(x.zone)) { parZone.set(x.zone, []); zones.push(x.zone); }
    parZone.get(x.zone).push(x);
  }
  let n = 0;
  const corps = zones.map((z, i) => {
    const items = parZone.get(z).map((x) => {
      n++;
      const id = 't' + String(n).padStart(3, '0');
      return '<div class="txt" data-id="' + id + '" data-zone="' + echapper(z) + '"><p class="orig"><span class="num">' + id.slice(1) + '</span><span class="bal">' + x.balise + '</span>' + echapper(x.texte) + '</p>'
        + '<textarea rows="' + Math.min(6, Math.max(1, Math.ceil(x.texte.length / 90))) + '" aria-label="Texte ' + id.slice(1) + '" data-orig="' + echapper(x.texte) + '">' + echapper(x.texte) + '</textarea></div>';
    }).join('\n');
    return '<h2 id="z' + i + '" data-toc="' + echapper(z.replace(/ \(#.*\)$/, '').replace(/, masquée.*$/, '').slice(0, 28).trim()) + '">' + echapper(z) + '</h2>\n' + items;
  }).join('\n');

  const html = `<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dicta, site de vente : les textes à corriger</title>
<style>
:root{--mk-ink:#23262d;--mk-bg:#f4f1ea;--mk-surface:#fff;--mk-line:#d9d3c7;--mk-accent:#b5502e;--doux:#464a52;--chg:#fff6d6}
[data-theme="dark"]{--mk-ink:#ece8e0;--mk-bg:#1c1e22;--mk-surface:#26292f;--mk-line:#3a3e46;--doux:#b9bcc2;--chg:#3b3420}
body{margin:0;background:var(--mk-bg);color:var(--mk-ink);font:16px/1.5 system-ui,sans-serif}
main{max-width:920px;margin:0 auto;padding:20px 20px 80px}
h1{font-size:28px;line-height:1.2;margin:18px 0 8px}
h2{font-size:19px;margin:34px 0 10px;scroll-margin-top:110px}
.lead{color:var(--doux);margin:0 0 14px}
.barre{border-bottom:1px solid var(--mk-line);padding:10px 0;display:flex;flex-wrap:wrap;gap:10px 16px;align-items:center}
.barre.fin{border-bottom:0;border-top:1px solid var(--mk-line);margin-top:30px}
.barre button{min-height:44px;padding:0 18px;border-radius:10px;border:1px solid var(--mk-ink);background:var(--mk-ink);color:var(--mk-bg);font:600 15px system-ui,sans-serif;cursor:pointer}
.barre button.s{background:transparent;color:var(--mk-ink)}
.barre label{display:inline-flex;gap:8px;align-items:center;min-height:44px}
#compteur{font-weight:600}
.txt{background:var(--mk-surface);border:1px solid var(--mk-line);border-radius:12px;padding:10px 12px;margin:0 0 8px}
.txt.change{background:var(--chg);border-color:var(--mk-accent)}
.orig{margin:0 0 6px;color:var(--doux);font-size:14px}
.num{font-weight:700;margin-right:8px;color:var(--mk-ink)}
.bal{display:inline-block;font:600 11px system-ui,sans-serif;text-transform:uppercase;letter-spacing:.06em;border:1px solid var(--mk-line);border-radius:6px;padding:0 5px;margin-right:8px}
textarea{box-sizing:border-box;display:block;width:100%;font:16px/1.45 system-ui,sans-serif;color:var(--mk-ink);background:var(--mk-surface);border:1px solid var(--mk-line);border-radius:8px;padding:8px 10px;resize:vertical}
textarea:focus-visible,.barre button:focus-visible{outline:3px solid var(--mk-accent);outline-offset:2px}
body.filtre .txt:not(.change){display:none}
#copie{position:fixed;left:-9999px}
</style></head>
<body>
<nav id="mk-toc"></nav>
<main>
<h1>Dicta, site de vente : les textes à corriger</h1>
<p class="lead">Ta réponse M7 A du 30 novembre. Tous les textes de la page A, ceux qui ne sont que dans B, ceux de l'essai, ceux qu'affiche le script (compte, messages) et ceux du courriel : ${n} textes. Corrige directement dans les cases ; une case modifiée passe en jaune et reste gardée dans ce navigateur. Quand tu as fini, « Copier mes corrections », puis colle le texte dans la conversation : je les reporte dans les sources, mot pour mot.</p>
<p class="lead">Les numéros et le nom de chaque section servent à retrouver le texte. Les notes « Maquette : » ne sont pas reprises : elles ne partent pas en ligne. Dans « Textes affichés par le script », certaines phrases sont en morceaux, parce que le script les assemble avec un chiffre ou un nom : corrige le morceau, je recolle.</p>
<div class="barre"><button type="button" id="copier">Copier mes corrections</button><button type="button" class="s" id="effacer">Tout remettre comme avant</button><label><input type="checkbox" id="filtrer"> Seulement mes corrections</label><span id="compteur" role="status">0 correction</span></div>
${corps}
<div class="barre fin"><button type="button" id="copier-fin">Copier mes corrections</button></div>
<textarea id="copie" aria-hidden="true" tabindex="-1"></textarea>
</main>
<script>
(function () {
  var CLE = 'mk-dicta-textes-2026-11-30', etat = {};
  try { etat = JSON.parse(localStorage.getItem(CLE) || '{}'); } catch (e) { etat = {}; }
  var cases = Array.prototype.slice.call(document.querySelectorAll('.txt'));
  function garder() { try { localStorage.setItem(CLE, JSON.stringify(etat)); } catch (e) {} }
  function compter() { var k = Object.keys(etat).length; document.getElementById('compteur').textContent = k + (k > 1 ? ' corrections' : ' correction'); }
  cases.forEach(function (c) {
    var t = c.querySelector('textarea'), id = c.dataset.id;
    if (etat[id] !== undefined) { t.value = etat[id]; c.classList.add('change'); }
    t.addEventListener('input', function () {
      if (t.value === t.dataset.orig) { delete etat[id]; c.classList.remove('change'); } else { etat[id] = t.value; c.classList.add('change'); }
      garder(); compter();
    });
  });
  compter();
  document.getElementById('filtrer').addEventListener('change', function (e) { document.body.classList.toggle('filtre', e.target.checked); });
  document.getElementById('effacer').addEventListener('click', function () {
    if (!confirm('Remettre tous les textes comme avant ? Tes corrections seront perdues.')) return;
    etat = {}; garder();
    cases.forEach(function (c) { var t = c.querySelector('textarea'); t.value = t.dataset.orig; c.classList.remove('change'); });
    compter();
  });
  document.getElementById('copier-fin').addEventListener('click', function () { document.getElementById('copier').click(); });
  document.getElementById('copier').addEventListener('click', function () {
    var lignes = ['Corrections des textes du site de vente de Dicta (' + Object.keys(etat).length + ') :', ''];
    cases.forEach(function (c) {
      var id = c.dataset.id; if (etat[id] === undefined) return;
      var t = c.querySelector('textarea');
      lignes.push(id.slice(1) + '. ' + c.dataset.zone);
      lignes.push('   avant : \\u00ab\\u00a0' + t.dataset.orig + '\\u00a0\\u00bb');
      lignes.push('   après : \\u00ab\\u00a0' + etat[id] + '\\u00a0\\u00bb');
      lignes.push('');
    });
    var texte = lignes.join('\\n'), b = document.getElementById('copier');
    function fait() { b.textContent = 'Copié'; setTimeout(function () { b.textContent = 'Copier mes corrections'; }, 1600); }
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(texte).then(fait, secours); } else { secours(); }
    function secours() { var z = document.getElementById('copie'); z.value = texte; z.select(); try { document.execCommand('copy'); fait(); } catch (e) {} }
  });
})();
</script>
</body></html>
`;
  fs.writeFileSync(path.join(dossier, 'MAQUETTE-textes.html'), html, 'utf8');
  console.log('MAQUETTE-textes.html : ' + n + ' textes, ' + zones.length + ' sections (A : ' + a.length + ', B seul : ' + seulB.length + ', script : ' + script.length + ', courriel : ' + mails.length + ')');
})();

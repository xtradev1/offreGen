"""Retouche le script de v4-corps.html (monté par monter_v4.py) : approche B seule, jaune, fin sans réponse,
courriel groupé hors du téléphone, deux fenêtres (verrou, facturer). Chaque remplacement est compté.
Usage : python retouche_v4.py <v4-corps.html>"""
import io, re, sys
f = sys.argv[1]
t = io.open(f, encoding='utf-8').read()


def r(a, b, n=1):
    global t
    assert t.count(a) == n, (t.count(a), a[:80])
    t = t.replace(a, b)


def rx(motif, b):
    global t
    t, n = re.subn(motif, lambda m: b, t, flags=re.S)
    assert n == 1, (n, motif[:60])


# Le style : le point de l'onglet en jaune.
r("</style>\n</head>", ".inter .pt.j { background: var(--jaune); }\n.feuille p { margin: 0; }\n</style>\n</head>")

# Dates et règles
r("var BASE = new Date(2026, 10, 28);", "var BASE = new Date(2026, 10, 30);")
r("var R = { prete: 2, preteFin: 14, d1: 7, d2: 7, fin: 5, valid: 30 };", "var R = { prete: 2, preteFin: 14, d1: 7, d2: 7, fin: 5, valid: 30, classe: 14 };")
r("navB: false, offres: [", "navB: false, mail: null, aDire: [], offres: [")

rx(r"var PREP = \{.*?\n  \};", r"""var PREP = {
    'offre-avant': [['ouvrir', 1]],
    'offre-due': [['ouvrir', 1]],
    'due-onglet': [['ouvrir', 1], ['onglet', null, 'suivi']],
    'liste-jaune': [['ouvrir', 4], ['prix', 4, '0'], ['prix-plus'], ['prix-ok'], ['liste']],
    'verrou': [['ouvrir', 6], ['prix', 6, '0']],
    'facture': [['ouvrir', 4], ['facturer', 4]],
    'fin': [['avancer', null, 6], ['ouvrir', 5], ['onglet', null, 'suivi']],
    'classee': [['avancer', null, 21], ['ouvrir', 5], ['onglet', null, 'suivi']],
    'mail-lundi': [],
    'mail-classee': [['avancer', null, 21]]
  };""")

r("var S = depart(racine.getAttribute('data-var') || 'A');", "var montreMail = racine.getAttribute('data-montre') === 'courriel';\n    var S = depart(racine.getAttribute('data-var') || 'B');")

# La règle des états : jaune tant que l'offre n'est pas chez le client, dernier rappel après la fin de validité.
r("{ cle: 'envoyer', du: true, puce: 'À envoyer', cls: 'err', texte:", "{ cle: 'envoyer', du: true, jaune: true, puce: 'À envoyer', cls: 'att', texte:")
r(r"{ cle: 'modifiee', du: true, puce: 'À renvoyer', cls: 'err', texte:", "{ cle: 'modifiee', du: true, jaune: true, puce: 'À renvoyer', cls: 'att', texte:")
r(r"""      // Offre classée puis remise en attente : sa validité est passée, plus rien à relancer, seul un renvoi la relance.
      if (fin < 0) { return { cle: 'attente', puce: 'Envoyée', cls: '', texte: 'Plus valable depuis le ' + court(o.envoi + R.valid + 1) }; }
""", r"""      if (fin < 0) {
        // Offre classée puis remise en attente : plus rien à relancer, seul un renvoi la relance.
        if (o.rouverte) { return { cle: 'attente', puce: 'Envoyée', cls: '', texte: 'Plus valable depuis le ' + court(o.envoi + R.valid + 1) }; }
        // Validité dépassée : un dernier rappel, puis l'offre se classe seule 14 jours après la fin (V7, B).
        if (der === null || der <= o.envoi + R.valid) { return { cle: 'relancer', du: true, echue: true, puce: 'À relancer', cls: 'err', texte: 'Plus valable depuis le ' + court(o.envoi + R.valid + 1) }; }
        return { cle: 'attente', puce: 'Relancée', cls: '', texte: 'Relancée le ' + court(der) + ', sera classée le ' + court(o.envoi + R.valid + R.classe + 1) };
      }
""")
r("'<div class=\"ocard' + (s.du ? ' due' : '') + '\">'", "'<div class=\"ocard' + (s.du ? (s.jaune ? ' due-j' : ' due') : '') + '\">'")

# La liste : plus de courriel dessiné dans le téléphone ; les jaunes au-dessus des rouges.
rx(r"      if \(S\.courriel && d\.length\) \{ h \+= '<button type=\"button\" class=\"notif\"[^\n]*\n", "")
r("var F = { toutes: S.offres.filter(function (o) { return suivi(o).du; }).concat(S.offres.filter(function (o) { return !suivi(o).du; })), afaire: d, envoyees: attente(), acceptees: acc };",
  "var jaunes = d.filter(function (o) { return suivi(o).jaune; }), rouges = d.filter(function (o) { return !suivi(o).jaune; });\n      var F = { toutes: jaunes.concat(rouges, S.offres.filter(function (o) { return !suivi(o).du; })), afaire: jaunes.concat(rouges), envoyees: attente(), acceptees: acc };")

# Le courriel : lundi et jeudi, tout regroupé, avec le récapitulatif des offres classées.
r("    function attente() {", r"""    function courrielDuJour() {
      var d = dues(), jour = date(S.j).getDay();
      if ((jour !== 1 && jour !== 4) || (!d.length && !S.aDire.length)) { return; }
      var nj = d.filter(function (o) { return suivi(o).jaune; }).length, nr = d.length - nj, parts = [];
      if (nr) { parts.push(nOffres(nr) + ' à relancer'); }
      if (nj) { parts.push(nOffres(nj) + ' à envoyer'); }
      S.mail = { j: S.j, objet: parts.length ? parts.join(', ') + ' (' + rond(somme(d)) + ')' : nOffres(S.aDire.length) + (S.aDire.length > 1 ? ' classées' : ' classée') + ' sans réponse',
        dues: d.map(function (o) { return [suivi(o).texte, o.titre, o.client, total(o)]; }),
        classees: S.aDire.map(function (o) { return [o.titre, o.client, total(o), o.envoi + R.valid]; }) };
      S.aDire = [];
    }
    function mailHtml() {
      var m = S.mail;
      if (!m) { return '<div class="courriel"><p class="c-tete">Aucun courriel pour l\'instant. Dicta écrit le lundi et le jeudi à 7 h, quand une offre attend.</p></div>'; }
      var h = '<div class="courriel"><p class="c-tete">De Dicta · ' + long(m.j) + ', 7 h</p><p class="c-objet">' + ech(m.objet) + '</p>';
      if (m.dues.length) { h += '<ul>' + m.dues.map(function (l) { return '<li><span><b>' + ech(l[1]) + '</b> · ' + chf(l[3]) + '</span><small>' + ech(l[2]) + ' · ' + ech(l[0]) + '</small></li>'; }).join('') + '</ul>'; }
      if (m.classees.length) { h += '<p class="c-titre">' + (m.classees.length > 1 ? 'Classées' : 'Classée') + ' sans réponse</p><ul>' + m.classees.map(function (l) { return '<li><span><b>' + ech(l[0]) + '</b> · ' + chf(l[2]) + '</span><small>' + ech(l[1]) + ' · validité finie le ' + court(l[3]) + ', aucune réponse depuis</small></li>'; }).join('') + '</ul><p><small>Une offre classée se rouvre depuis son onglet « Suivi ».</small></p>'; }
      return h + '<p class="c-pied">Ouvrir mes offres</p></div>';
    }
    function attente() {""")

# Les messages de relance et ce qui suit une relance
r("      var s = suivi(o);\n      if (s.fin !== undefined) {", r"""      var s = suivi(o);
      if (s.echue) { return 'Bonjour, mon offre du ' + moyen(o.envoi) + ' pour ' + o.objet + ' est arrivée au terme de sa validité le ' + moyen(o.envoi + R.valid) + '. Si le projet vous intéresse toujours, je la mets à jour volontiers. Meilleures salutations, Luc Morand'; }
      if (s.fin !== undefined) {""")
r(r"""      if (S.j >= o.envoi + R.valid - R.fin) { return 'C\'était le dernier rappel de cette offre.'; }
      return relancesDepuis(o).length >= 2 ? 'Dernier rappel 5 jours avant la fin de validité.' : 'Prochain rappel ' + dans(Math.min(R.d2, o.envoi + R.valid - R.fin - S.j)) + '.';""",
  r"""      var fin = o.envoi + R.valid;
      if (S.j > fin) { return 'Sans réponse, l\'offre sera classée le ' + court(fin + R.classe + 1) + '.'; }
      if (S.j >= fin - R.fin) { return 'Dernier rappel à la fin de la validité, le ' + court(fin + 1) + '.'; }
      return relancesDepuis(o).length >= 2 ? 'Prochain rappel 5 jours avant la fin de validité.' : 'Prochain rappel ' + dans(Math.min(R.d2, fin - R.fin - S.j)) + '.';""")
r("var dernier = o.envoi + R.valid;", "var dernier = o.envoi + R.valid + R.classe;")

# L'offre : le point de l'onglet prend la couleur de l'état ; « Ligne » explique le verrou.
r("(s.du ? '<span class=\"pt\"></span>' : '')", "(s.du ? '<span class=\"pt' + (s.jaune ? ' j' : '') + '\"></span>' : '')")
r("<button type=\"button\" class=\"btn court\" data-a=\"hors\"' + (ferme ? ' disabled' : '') + '>'", "<button type=\"button\" class=\"btn court\" ' + (ferme ? 'data-a=\"verrou\"' + id + ' data-gris=\"1\"' : 'data-a=\"hors\"') + '>'")

# Deux fenêtres : le verrou, facturer une offre pas encore acceptée.
r("      } else if (f.genre === 'dictee') {", r"""      } else if (f.genre === 'verrou') {
        h += '<h2>Offre acceptée, verrouillée</h2><p class="note">' + ech(o.client) + ' · ' + ech(o.titre) + ' · ' + chf(total(o)) + '</p><p>Votre client a accepté cette version : ses lignes et ses prix ne changent plus.</p><p>Pour la corriger, remettez-la en attente. Après la correction, renvoyez-la à votre client.</p><button type="button" class="btn principal grand large" data-a="rouvrir" data-id="' + o.id + '">Remettre en attente et modifier</button><button type="button" class="lien" data-a="fermer">Laisser l\'offre telle quelle</button>';
      } else if (f.genre === 'facture') {
        h += '<h2>Cette offre n\'est pas encore acceptée</h2><p class="note">' + ech(o.client) + ' · ' + ech(o.titre) + ' · ' + chf(total(o)) + '</p><p>En la facturant, vous la notez acceptée : elle se verrouille et ses rappels s\'arrêtent.</p><button type="button" class="btn principal grand large" data-a="facturer-ok" data-id="' + o.id + '">Accepter et facturer</button><button type="button" class="lien" data-a="fermer">Annuler</button>';
      } else if (f.genre === 'dictee') {""")

# L'affichage : le courriel hors du téléphone.
r("      var h = S.vue === 'offre' ? offre() :", "      if (montreMail) { racine.innerHTML = fr(mailHtml()); return; }\n      var h = S.vue === 'offre' ? offre() :")
r("      if (banc === '1') {\n", "      if (banc === '1') {\n        document.getElementById('b-mail').innerHTML = fr(mailHtml());\n")
r("racine.className = 'tel';", "racine.className = montreMail ? '' : 'tel';")

# L'horloge : classement 14 jours après la fin de validité, courriel du lundi et du jeudi.
rx(r"    function avancer\(n\) \{.*?\n    \}\n    function agir\(", r"""    function avancer(n) {
      for (var k = 0; k < n; k++) {
        S.j++;
        S.offres.forEach(function (o) {
          if (!avant && o.envoi !== null && o.reponse === null && !o.rouverte && o.modifT <= o.envoiT && S.j > o.envoi + R.valid + R.classe) { o.reponse = 'classee'; o.repJ = S.j; o.hist.push([S.j, 'Classée sans réponse, 14 jours après la fin de validité']); S.aDire.push(o); }
        });
        if (!avant) { courrielDuJour(); }
      }
      S.vue = 'liste'; S.feuille = null; S.os = null;
      note('Horloge : ' + long(S.j), S.mail && S.mail.j === S.j ? 'courriel de 7 h : ' + S.mail.objet : 'pas de courriel ce matin');
    }
    function agir(""")
r("else if (a === 'zero') { S = depart(S.variante); }", "else if (a === 'zero') { S = depart(S.variante); if (!avant) { courrielDuJour(); } }")
r("    (PREP[racine.getAttribute('data-tel')] || []).forEach(", "    if (!avant) { courrielDuJour(); }\n    (PREP[racine.getAttribute('data-tel')] || []).forEach(")

# Les gestes
rx(r"      else if \(a === 'facturer'\) \{.*?\n      \}\n", r"""      else if (a === 'facturer') {
        if (!avant && o.reponse !== 'acceptee') { S.feuille = { genre: 'facture', id: id }; note('« Facturer »', 'dit que l\'offre n\'est pas encore acceptée'); }
        else { S.toast = 'La facture s\'ouvre ici : écran existant, hors de cette démo.'; note('« Facturer »', 'ouvre la facture'); }
      }
      else if (a === 'facturer-ok') { accepter(o, 'Acceptée (facture créée)'); S.annuler = null; S.toast = 'Offre acceptée. La facture s\'ouvre ici : écran existant, hors de cette démo.'; note('« Accepter et facturer »', 'offre acceptée et verrouillée, la facture s\'ouvre'); }
      else if (a === 'verrou') { S.feuille = { genre: 'verrou', id: id }; note('« Ligne »', 'explique le verrou'); }
""")
r(r"""if (!avant && o.reponse === 'acceptee') { S.toast = 'Offre acceptée, verrouillée. Pour la corriger : « Suivi », puis « Remettre en attente ».'; note('Un prix', 'rien : l\'offre est verrouillée'); }""",
  r"""if (!avant && o.reponse === 'acceptee') { S.feuille = { genre: 'verrou', id: id }; note('Un prix', 'explique le verrou'); }""")
r("S.feuille = null; S.toast = 'Offre remise en attente, de nouveau modifiable.';", "S.feuille = null; S.onglet = 'offre'; S.toast = 'Offre remise en attente, de nouveau modifiable.';")

# Les réponses
r("'maquette-relances-v3-2026-11-30'", "'maquette-relances-v4-2026-11-30'")
r("'Réponses, maquette Relance des offres v3 (30.11) :\\n'", "'Réponses, maquette Relance des offres v4 (30.11) :\\n'")

io.open(f, 'w', encoding='utf-8', newline='\n').write(t)
print('ok', len(t))

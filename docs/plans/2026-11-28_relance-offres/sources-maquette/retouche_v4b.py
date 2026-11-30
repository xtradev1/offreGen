"""Corrections du relecteur de ton (30.11), à jouer après retouche_v4.py sur v4-corps.html.
« Rappel » désigne en Suisse romande le courrier envoyé au client : les messages disent « Dicta vous la rappelle ».
Le classement tombe 14 jours après la fin de validité, jour pour jour.
Usage : python retouche_v4b.py <v4-corps.html>"""
import io, sys
f = sys.argv[1]
t = io.open(f, encoding='utf-8').read()


def r(a, b, n=1):
    global t
    assert t.count(a) == n, (t.count(a), a[:80])
    t = t.replace(a, b)


# Les deux fenêtres
r(r"<p>En la facturant, vous la notez acceptée : elle se verrouille et ses rappels s\'arrêtent.</p>", "<p>En la facturant, vous la notez comme acceptée : elle se verrouille et Dicta ne vous la rappelle plus.</p>")
r("Après la correction, renvoyez-la à votre client.", "Une fois corrigée, renvoyez-la à votre client.")
# Le message après la fin de validité
r("' est arrivée au terme de sa validité le ' + moyen(o.envoi + R.valid) + '. Si le projet", r"' était valable jusqu\'au ' + moyen(o.envoi + R.valid) + '. Si le projet")
# Ce qui suit une relance
r(r"""      if (S.j > fin) { return 'Sans réponse, l\'offre sera classée le ' + court(fin + R.classe + 1) + '.'; }
      if (S.j >= fin - R.fin) { return 'Dernier rappel à la fin de la validité, le ' + court(fin + 1) + '.'; }
      return relancesDepuis(o).length >= 2 ? 'Prochain rappel 5 jours avant la fin de validité.' : 'Prochain rappel ' + dans(Math.min(R.d2, fin - R.fin - S.j)) + '.';""",
  r"""      if (S.j > fin) { return 'Sans réponse d\'ici là, l\'offre sera classée le ' + court(fin + R.classe) + '.'; }
      if (S.j >= fin - R.fin) { return 'Dicta vous la rappelle une dernière fois le ' + court(fin + 1) + ', lendemain de la fin de validité.'; }
      return 'Dicta vous la rappelle ' + (relancesDepuis(o).length >= 2 ? '5 jours avant la fin de validité' : dans(Math.min(R.d2, fin - R.fin - S.j))) + '.';""")
r("', sera classée le ' + court(o.envoi + R.valid + R.classe + 1)", "', sera classée le ' + court(o.envoi + R.valid + R.classe)")
r("S.j > o.envoi + R.valid + R.classe) { o.reponse = 'classee';", "S.j >= o.envoi + R.valid + R.classe) { o.reponse = 'classee';")
r("var dernier = o.envoi + R.valid + R.classe;", "var dernier = o.envoi + R.valid + R.classe - 1;")
r("return 'Prochain rappel ' + dans(o.report - S.j) + '.';", "return 'Dicta vous la rappelle ' + dans(o.report - S.j) + '.';")
r("texte: 'Rappel le ' + court(o.report)", "texte: 'Dicta vous la rappelle le ' + court(o.report)")
r("' Rappel dans 7 jours si le client ne répond pas.'", r"' Sans réponse de votre client, Dicta vous rappelle l\'offre dans 7 jours.'")
r("Pas maintenant, rappel dans 3 jours", "Pas maintenant, me la rappeler dans 3 jours")
# Le courriel : montants sans centimes, rubrique au pluriel, même formule que dans l'offre
r("'</b> · ' + chf(l[3]) + '</span><small>'", "'</b> · ' + rond(l[3]) + '</span><small>'")
r("'</b> · ' + chf(l[2]) + '</span><small>' + ech(l[1]) + ' · validité finie le ' + court(l[3]) + ', aucune réponse depuis</small></li>'",
  "'</b> · ' + rond(l[2]) + '</span><small>' + ech(l[1]) + ' · Plus valable depuis le ' + court(l[3] + 1) + ', sans réponse</small></li>'")
r("(m.classees.length > 1 ? 'Classées' : 'Classée') + ' sans réponse</p>", "(m.classees.length > 1 ? 'Offres classées' : 'Offre classée') + ' sans réponse</p>")
# L'accueil de la fonction : plus de courriel chaque matin
r(r"Après 7 jours sans réponse, Dicta vous signale l\'offre le matin, avec un message prêt ou le numéro à appeler.", r"Après 7 jours sans réponse, l\'offre passe en rouge dans votre liste, avec un message prêt ou le numéro à appeler.")

io.open(f, 'w', encoding='utf-8', newline='\n').write(t)
print('ok', len(t))

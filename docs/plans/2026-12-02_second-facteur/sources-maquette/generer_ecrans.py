"""Écrans statiques du chantier second facteur, sur les vraies feuilles de Dicta (copiées de public/).
Chaque écran devient ecrans/<nom>.html, photographié ensuite par photographier.js."""
from pathlib import Path

D = Path(__file__).parent
(D / "ecrans").mkdir(exist_ok=True)

NOUVEAU = """
<style>
/* Éléments neufs du chantier (deviendront du CSS de l'application au lot de code). */
.etapes-2fa { margin: 0 0 18px; padding: 0; list-style: none; display: grid; gap: 16px; }
.etapes-2fa li { display: grid; grid-template-columns: 28px 1fr; gap: 10px; align-items: start; }
.etapes-2fa .n { width: 28px; height: 28px; border-radius: 50%; background: var(--ink); color: var(--surface); display: grid; place-items: center; font-weight: 700; font-size: 14px; }
.etapes-2fa p { margin: 2px 0 0; }
.qr-2fa { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 10px; width: 196px; margin: 10px 0 6px; }
.qr-2fa img { display: block; width: 100%; height: auto; }
.cle-2fa { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 15px; letter-spacing: .08em; background: var(--chip); padding: 6px 10px; border-radius: 8px; display: inline-block; }
.code-2fa::placeholder { font-style: normal; color: var(--muted); }
.code-2fa { font-size: 30px !important; letter-spacing: .35em; text-align: center; font-variant-numeric: tabular-nums; font-family: ui-monospace, Menlo, Consolas, monospace; }
.six-2fa { display: grid; grid-template-columns: repeat(6, 1fr); gap: 8px; }
.six-2fa input { font-size: 28px; text-align: center; min-height: 58px; border: 1.5px solid var(--bord); border-radius: 10px; background: var(--surface); color: var(--ink); width: 100%; }
.codes-secours { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 14px; background: var(--surface); border: 1px solid var(--line); border-radius: 12px; padding: 14px; margin: 12px 0; font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 17px; }
.deux-boutons { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px; }
.case-2fa { display: flex; gap: 12px; align-items: center; min-height: 48px; font-size: 15.5px; }
.case-2fa input { width: 24px; height: 24px; accent-color: var(--ink); }
.etat-2fa { display: grid; gap: 2px; padding: 12px 0; border-bottom: 1px solid var(--line); }
.etat-2fa:last-of-type { border-bottom: 0; }
.etat-2fa small { color: var(--muted); font-size: 13.5px; }
.carte-2fa { background: var(--surface); border: 1px solid var(--line); border-radius: 14px; padding: 6px 16px 16px; margin: 0 0 14px; }
.carte-2fa h2 { font-family: var(--titre); font-size: 18px; margin: 12px 0 2px; }
.pile-2fa { display: grid; gap: 10px; margin-top: 12px; }
@media (min-width: 900px) { .pile-2fa { display: flex; flex-wrap: wrap; } .pile-2fa .btn { width: auto; padding: 0 22px; } }
.btn.contour-bad { background: transparent; color: var(--bad); box-shadow: inset 0 0 0 1.5px var(--bad); }
.appareil { display: flex; justify-content: space-between; gap: 10px; font-size: 14.5px; padding: 6px 0; }
.appareil span:last-child { color: var(--muted); }
.bandeau-coupe { background: #B3261E; color: #fff; padding: 12px 16px; font-size: 15px; line-height: 1.35; border-radius: 0; margin: -12px -16px 14px; }
.bandeau-coupe b { display: block; font-size: 16px; }
.badge.dispense { background: #FCE8E6; color: #8C1D18; }
.courriel { max-width: 560px; margin: 0 auto; background: #fff; color: #1d1f22; border: 1px solid #ddd; border-radius: 8px; overflow: hidden; font: 15px/1.5 Inter, system-ui, sans-serif; }
.courriel .tete { background: #23272D; padding: 14px 20px; }
.courriel .tete img { height: 28px; width: auto; display: block; }
.courriel .corps { padding: 18px 22px; }
.courriel .meta { font-size: 13px; color: #555; border-bottom: 1px solid #eee; padding: 10px 22px; background: #fafafa; }
</style>
"""


def page_app(titre, contenu, actions="", feuilles=("app.css",), seule=True, retour=""):
    liens = "".join(f'<link rel="stylesheet" href="/css/{f}">' for f in feuilles)
    return f"""<!doctype html><html lang="fr-CH"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">{liens}{NOUVEAU}<title>{titre}</title></head>
<body><div class="app{' app-seule' if seule else ''}"><header class="bar">{retour}<h1>{titre}</h1></header>
<main class="screen">{contenu}</main><div class="bas">{actions}</div></div></body></html>"""


def page_admin(contenu, actions="", actif="equipe", retour=""):
    courant = ' aria-current="page"'
    ic = {
        "tableau": '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/>',
        "prospects": '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1"/>',
        "artisans": '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.3-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.4 3.6 5.2"/>',
        "equipe": '<circle cx="8" cy="9" r="3"/><circle cx="16" cy="9" r="3"/><path d="M2 20c.6-3 2.8-4.5 6-4.5s5.4 1.5 6 4.5M14 15.6c.6-.1 1.3-.1 2-.1 3.2 0 5.4 1.5 6 4.5"/>',
        "plus": '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>',
    }
    svg = '<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{}</svg>'
    menu = "".join(
        f'<a href="#"{courant if c == actif else ""}>{svg.format(ic[c])}{t}</a>'
        for c, t in [("tableau", "Tableau"), ("prospects", "Prospects"), ("artisans", "Clients"), ("equipe", "Équipe"), ("plus", "Plus")])
    retour = retour or '<img class="logo mobile-seul" src="/img/dicta-logo-sombre.svg" alt="Dicta" width="177" height="64">'
    return f"""<!doctype html><html lang="fr-CH"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/css/app.css"><link rel="stylesheet" href="/css/admin.css">{NOUVEAU}<title>Administration</title></head>
<body class="admin"><div class="app"><header class="bar">{retour}<span class="role-puce">Admin</span></header>
<main class="screen gris">{contenu}</main><div class="bas">{actions}<nav class="tabs" aria-label="Administration"><a class="marque-pc pc-seul" href="#"><img src="/img/dicta-logo-clair.svg" alt="" width="177" height="64"></a>{menu}</nav></div></div></body></html>"""


def barre(*boutons):
    return '<div class="actionbar">' + "".join(boutons) + "</div>"


E = {}

E["e1-installer"] = page_app("Sécurité du compte", """
<p>Votre compte d'équipe voit les données des clients. Il demande désormais, en plus du mot de passe, un code donné par votre téléphone.</p>
<ol class="etapes-2fa">
  <li><span class="n">1</span><div><b>Installez une application de codes</b><p class="muted">Google Authenticator ou Microsoft Authenticator, gratuites.</p></div></li>
  <li><span class="n">2</span><div><b>Scannez ce QR code avec elle</b>
    <div class="qr-2fa"><img src="/img/qr-maquette.svg" alt="QR code à scanner"></div>
    <p class="muted">Pas de scan possible ? Tapez cette clé dans l'application :<br><span class="cle-2fa">JBSW Y3DP EHPK 3PXP</span></p></div></li>
  <li><span class="n">3</span><div><b>Tapez le code qu'elle affiche</b>
    <div class="champ"><label for="c">Code à 6 chiffres</label><input id="c" class="code-2fa" inputmode="numeric" autocomplete="one-time-code" value="482 913"></div></div></li>
</ol>""", barre('<button class="btn primary">Valider</button>'))

E["e2-codes-secours"] = page_app("Codes de secours", """
<p class="alerte warn">Ces codes ne s'afficheront plus. Rangez-les hors du téléphone : imprimés, ou dans votre gestionnaire de mots de passe.</p>
<p>Si vous perdez votre téléphone, chaque code vous ouvre le compte <b>une seule fois</b>.</p>
<div class="codes-secours"><span>7k2m-9qx4</span><span>p3vd-8hw1</span><span>c6tn-2jz7</span><span>w9fb-4ks3</span><span>m1rq-7yd5</span><span>h8xg-3nc2</span><span>t4pw-6bv9</span><span>z2kd-5mf8</span><span>q7jc-1tr6</span><span>b5ns-9gw4</span></div>
<div class="deux-boutons"><button class="btn">Copier</button><button class="btn">Imprimer</button></div>
<label class="case-2fa"><input type="checkbox" checked> J'ai rangé mes codes de secours</label>""", barre('<button class="btn primary">Terminer</button>'))

CONNEXION = ("app.css", "connexion.css")
LOGO = '<img class="accueil-marque" src="/img/dicta-logo-clair.svg" alt="" width="177" height="64">'

E["e3-code-a"] = page_app("Code de vérification", LOGO + """
<p>Ouvrez votre application de codes et tapez le code de <b>Dicta</b>.</p>
<div class="champ"><label for="c">Code à 6 chiffres</label><input id="c" class="code-2fa" inputmode="numeric" autocomplete="one-time-code" value="" placeholder="000 000"></div>
<label class="case-2fa"><input type="checkbox"> Se souvenir de cet appareil 60 jours</label>
<p><a class="lien" href="#">Utiliser un code de secours</a></p>
<p class="muted">Pas votre compte ? <a class="lien" href="#">Se déconnecter</a></p>""", barre('<button class="btn primary">Valider</button>'), CONNEXION)

E["e3-code-b"] = page_app("Code de vérification", LOGO + """
<p>Ouvrez votre application de codes et tapez le code de <b>Dicta</b>.</p>
<div class="six-2fa" aria-label="Code à 6 chiffres"><input value="4"><input value="8"><input value="2"><input value="9"><input><input></div>
<label class="case-2fa"><input type="checkbox"> Se souvenir de cet appareil 60 jours</label>
<p><a class="lien" href="#">Utiliser un code de secours</a></p>
<p class="muted">Pas votre compte ? <a class="lien" href="#">Se déconnecter</a></p>""", barre('<button class="btn primary">Valider</button>'), CONNEXION)

E["e3-code-erreur"] = page_app("Code de vérification", LOGO + """
<p class="alerte bad" role="alert">Code incorrect. Tapez le code affiché maintenant ; s'il est toujours refusé, vérifiez que l'heure de votre téléphone est automatique.</p>
<div class="champ"><label for="c">Code à 6 chiffres</label><input id="c" class="code-2fa" inputmode="numeric" aria-invalid="true" value="482 913"></div>
<label class="case-2fa"><input type="checkbox" checked> Se souvenir de cet appareil 60 jours</label>
<p><a class="lien" href="#">Utiliser un code de secours</a></p>""", barre('<button class="btn primary">Valider</button>'), CONNEXION)

E["e4-secours"] = page_app("Code de secours", LOGO + """
<p>Tapez un de vos 10 codes de secours. Il ne servira qu'une fois.</p>
<div class="champ"><label for="c">Code de secours</label><input id="c" class="code-2fa" style="letter-spacing:.12em" value="7k2m-9qx4"></div>
<p class="muted">Après l'entrée, pensez à changer de téléphone ou à refaire vos codes dans « Sécurité ».</p>
<p><a class="lien" href="#">Revenir au code de l'application</a></p>""", barre('<button class="btn primary">Valider</button>'), CONNEXION)

SECURITE_CORPS = """
<div class="carte-2fa">
  <h2>Code du téléphone</h2>
  <div class="etat-2fa"><b>Actif depuis le 2 décembre 2026</b><small>Demandé à chaque connexion, sauf sur un appareil retenu</small></div>
  <div class="etat-2fa"><b>Codes de secours : 9 sur 10</b><small>Un code a servi le 4 décembre</small></div>
  <div class="pile-2fa"><button class="btn">Changer de téléphone</button><button class="btn">Refaire mes codes de secours</button></div>
</div>
<div class="carte-2fa">
  <h2>Appareils retenus</h2>
  <p class="muted" style="margin:2px 0 6px">Ils entrent sans code pendant 60 jours.</p>
  <div class="appareil"><span>iPhone, Safari</span><span>jusqu'au 31 janvier</span></div>
  <div class="appareil"><span>PC, Chrome</span><span>jusqu'au 2 février</span></div>
  <div class="pile-2fa"><button class="btn contour-bad">Oublier mes appareils</button></div>
</div>"""

E["e5-securite"] = page_admin('<div class="admin-tete"><h1>Sécurité</h1><p>Votre compte · xavier@exemple.ch</p></div>' + SECURITE_CORPS,
                              actif="plus", retour='<a class="back" href="#">Plus</a>')

FICHE = """
<div class="admin-tete"><h1>Nina Rossi</h1><p>Commerciale · nina@exemple.ch</p></div>
<div class="carte-2fa">
  <h2>Sécurité</h2>
  <div class="etat-2fa"><b>Code du téléphone installé le 2 décembre</b><small>Dernière connexion avec code : aujourd'hui, 08:42</small></div>
  <div class="etat-2fa"><b>1 appareil retenu · 7 codes de secours</b><small>Le dernier code de secours a servi le 3 décembre</small></div>
  <div class="pile-2fa"><button class="btn">Oublier ses appareils</button><button class="btn contour-bad">Réinitialiser son second facteur</button></div>
</div>
<div class="carte-2fa">
  <h2>Droit administrateur</h2>
  <p class="muted" style="margin:4px 0">Nina n'est pas administratrice. Un administrateur voit tout : argent, équipe, tous les clients.</p>
  <div class="pile-2fa"><button class="btn">Donner le droit administrateur</button></div>
</div>"""

E["e6-fiche-membre"] = page_admin(FICHE, retour='<a class="back mobile-seul" href="#">Équipe</a>')

E["e7-reinitialiser"] = page_admin(FICHE + """
<div class="feuille-fond ouvert" style="position:fixed"><div class="feuille" role="dialog" aria-label="Réinitialiser" style="padding-top:18px">
  <h2 style="font-family:var(--titre);font-size:20px;margin:0 0 8px">Réinitialiser le second facteur de Nina Rossi ?</h2>
  <p class="alerte warn">Appelez-la d'abord pour vérifier que c'est bien elle qui le demande.</p>
  <p>Son code, ses codes de secours et ses appareils retenus sont effacés, ses sessions fermées. Elle réinstallera l'application à sa prochaine connexion, et reçoit un courriel.</p>
  <div class="pile-2fa"><button class="btn danger">Réinitialiser</button><button class="btn">Annuler</button></div>
</div></div>""", retour='<a class="back mobile-seul" href="#">Équipe</a>')

E["e8-code-admin"] = page_admin(FICHE + """
<div class="feuille-fond ouvert" style="position:fixed"><div class="feuille" role="dialog" aria-label="Confirmer" style="padding-top:18px">
  <h2 style="font-family:var(--titre);font-size:20px;margin:0 0 8px">Donner le droit administrateur à Nina Rossi</h2>
  <p>Elle verra tout : argent, équipe, tous les clients. Confirmez avec le code de votre application.</p>
  <div class="champ"><label for="c">Votre code à 6 chiffres</label><input id="c" class="code-2fa" inputmode="numeric" value=""></div>
  <div class="pile-2fa"><button class="btn primary">Donner le droit</button><button class="btn">Annuler</button></div>
</div></div>""", retour='<a class="back mobile-seul" href="#">Équipe</a>')

E["e9-interrupteur-coupe"] = page_admin("""
<div class="bandeau-coupe" role="alert"><b>Second facteur coupé pour tous les comptes</b>Le mot de passe seul suffit. Pour le rallumer : réglage <code>second_facteur</code> à 1 dans la base, ou <code>bin/second-facteur --tous allumer</code>.</div>
<div class="admin-tete"><h1>Équipe</h1><p>Vous et 3 personnes</p></div>
<h2 class="groupe">Commerciaux</h2>
<nav class="plus" aria-label="Commerciaux">
  <a class="plus-ligne" href="#"><span><b>Nina Rossi</b><small>12 artisans · 200 offres</small></span><i class="va">›</i></a>
  <a class="plus-ligne" href="#"><span><b>Léo Berset <i class="badge dispense">Dispensé du code</i></b><small>3 artisans · 200 offres</small></span><i class="va">›</i></a>
</nav>
<h2 class="groupe">Modérateurs</h2>
<nav class="plus" aria-label="Modérateurs">
  <a class="plus-ligne" href="#"><span><b>Sarah Chappuis</b><small>Sans plafond</small></span><i class="va">›</i></a>
</nav>""")

E["e10-courriel"] = f"""<!doctype html><html lang="fr-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/app.css">{NOUVEAU}<title>Courriel</title></head><body style="background:#eceff1;padding:20px 12px">
<div class="courriel">
  <div class="tete"><img src="/img/dicta-logo-sombre.svg" alt="Dicta"></div>
  <div class="meta">De : Dicta &lt;notifications@dicta.ch&gt;<br>Objet : <b>Votre second facteur a été réinitialisé</b></div>
  <div class="corps">
    <p>Bonjour Nina,</p>
    <p>Xavier a réinitialisé le second facteur de votre compte Dicta aujourd'hui à 10:14. Vos codes de secours et vos appareils retenus ne servent plus.</p>
    <p>À votre prochaine connexion, Dicta vous montrera un nouveau QR code à scanner avec votre application de codes.</p>
    <p><b>Ce n'était pas prévu ?</b> Appelez Xavier tout de suite au 079 000 00 00.</p>
    <p style="color:#666;font-size:13px">Vous recevez ce courriel parce que vous faites partie de l'équipe Dicta. Il part à chaque changement de sécurité de votre compte.</p>
  </div>
</div></body></html>"""

for nom, html in E.items():
    (D / "ecrans" / f"{nom}.html").write_text(html, encoding="utf-8", newline="\n")
print(len(E), "écrans")

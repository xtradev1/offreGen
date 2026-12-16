# SPEC : suivi des affiches par code QR

Chantier ouvert le 2026-12-11, demande de Xavier : « le QR code amène sur un lien du site que je puisse tracer », puis « un mini scanner qui me permet de scanner un QR et de choisir le lieu auquel il est remis, pour avoir des statistiques ».

## Problème

Constaté sur `origin/chantier-voix-offre` (a9db736), le 11.12 :

- Le code QR de l'affiche (`docs/plans/2026-12-08_flyer/flyer-src/qr-dicta.svg`, 29 modules) mène à `https://dicta.ch/?source=flyer`. Aucun fichier de `src/`, `public/js/`, `templates/` ni `config/` ne lit `source` ou `utm_` (git grep) : une visite venue de l'affiche ne se distingue d'aucune autre.
- Toutes les affiches portent le même code : impossible de savoir quel magasin amène des visiteurs.
- `essai_site` n'a aucune colonne d'origine (déjà relevé par la mesure du tunnel, Origin 464).

## Utilisateurs

- Le visiteur (un artisan au comptoir) : il scanne et arrive sur la page de vente. Rien ne change pour lui.
- Xavier et l'équipe (rôle `equipe`) : ils remettent les affiches et lisent les chiffres.

## Fonctionnement proposé

1. **Un code par exemplaire imprimé.** Exemple : `HTTPS://DICTA.CH/A/K7F3Q` (5 signes, sans 0, O, 1 ni I). L'administration prépare un lot (« Préparer 20 codes ») ; le script de l'affiche reprend la liste et sort un PDF de 20 pages, une affiche par code. En capitales, l'adresse tient dans un code de 25 modules au lieu de 29 : à taille égale (35,5 mm en A4), chaque module grossit de 16 %, l'affiche se scanne de plus loin.
2. **Lien public `/a/{code}`.** Il note le passage (code et date, ni adresse IP ni navigateur) puis renvoie vers la page de vente avec `?o=K7F3Q`. Code inconnu : même renvoi, rien de noté. Robots connus (aperçus de liens dans les messageries) : renvoyés, pas comptés.
3. **Remise.** Xavier, connecté à Dicta sur son iPhone, scanne l'affiche avec l'appareil photo. Le lien ouvre alors l'écran « Affiche K7F3Q » au lieu de la page de vente : la liste de ses lieux, ou « Nouveau lieu » (nom, localité), et un bouton « Remettre ici ». Ses propres scans ne comptent pas comme passages. Une affiche déplacée se rescanne et change de lieu ; les passages déjà notés restent au lieu d'avant.
4. **Statistiques**, écran `/admin/affiches` : une ligne par lieu avec affiches posées, passages (total et 30 derniers jours), essais lancés, comptes créés ; une ligne « Pas encore remises » pour les codes scannés avant leur remise.
5. **De l'affiche à l'essai.** La page de vente garde `o` et l'envoie avec la première dictée de l'essai ; `essai_site.origine` le note. Un compte né de cet essai y est déjà rattaché (`essai_site.artisan_id`) : le compte des comptes créés en découle.

## Périmètre

- Tables des lieux, des codes et des passages ; colonne `essai_site.origine`.
- Route publique `/a/{code}` et écran de remise pour l'équipe.
- Écran `/admin/affiches` : préparation d'un lot (liste des codes à copier pour le script), tableau par lieu, liste des codes et de leur lieu.
- Page de vente : `o` transmis avec la première dictée.
- Script de l'affiche : un PDF de N pages, un code par page, chaque code décodé dans le PDF par le contrôle.
- Tests du lien, du compte des passages, de la remise, des droits.

## Hors périmètre

- Abonnements payés par lieu : à ajouter quand il y aura des abonnés.
- Les autres origines (réseaux sociaux, courriels, référencement), la relecture de session, Umami : chantier de la mesure du tunnel (Origin 464). Le journal des étapes se conçoit pour toutes les origines, pour qu'il le reprenne sans le refaire.
- Nouveau témoin (cookie) : aucun. Le parcours voyage dans l'adresse pendant la visite, puis dans le témoin de l'essai, qui existe déjà. Un visiteur qui revient un autre jour sans essai ni affiche n'est pas rattaché : les chiffres sont un plancher.
- Graphiques et carte : un tableau suffit tant que les lieux tiennent sur un écran.

## Critères de succès

- Un iPhone non connecté scanne une affiche remise : il arrive sur la page de vente, et la ligne du lieu compte un passage de plus.
- Le même scan par Xavier connecté ouvre l'écran de remise, sans passage compté.
- Un essai lancé juste après ce scan ajoute un essai à la ligne du lieu.
- Un membre sans le rôle `equipe` reçoit un refus sur `/admin/affiches` et sur l'écran de remise.
- Chaque page du PDF du lot porte un code différent, relu par le contrôle ; Xavier scanne une épreuve imprimée à la distance du comptoir.

## Contraintes

- Branche à soi, `affiches-qr`, depuis `origin/chantier-voix-offre` (règle des branches) ; recette sur le test, production par `outils/deployer-production.sh` sur accord.
- Les affiches ne se posent qu'une fois `/a/` en production : avant, le scan finit sur une page introuvable.
- Réutiliser `QrLien::svg` (endroid/qr-code) et les rôles de `Route` ; règles de `CODING_RULES.md` et `docs/SECURITE.md`.
- Bandeau du bas de l'affiche validé (D-0158) : le code garde sa place et sa taille, seul son dessin change.
- `public/js/essai.js` est aussi touché par l'accueil en blocs et la mesure du tunnel : changement réduit à la lecture de `o`.

## Risques et questions à trancher

- **Q1, le scanner.** Proposition : l'appareil photo de l'iPhone suffit (point 3), aucun scanner à construire ni bibliothèque à embarquer. Variante : un scanner dans la page d'administration, caméra ouverte dans Dicta, avec une bibliothèque de lecture à embarquer (Safari sur iPhone ne lit pas les codes QR seul, à vérifier), environ 1,5 h de plus.
- **Q2, un code par exemplaire.** Proposition du point 1. Variante : un code par lieu, préparé avant l'impression ; plus de scanner du tout, mais une affiche à imprimer pour chaque magasin, et deux affiches du même magasin se confondent.
- **Q3, protection des données.** Le passage noté ne contient aucune donnée personnelle ; l'origine notée sur l'essai, si (l'essai garde l'adresse IP). Proposition : une phrase dans la page de protection des données, nouvelle version et diff (règle des pages juridiques), passée au relecteur.
- **Q4, quelle affiche.** La 02 A retouchée attend toujours sa validation sur `MAQUETTE-retouche.html` (D-0182 à D-0184). Le lot se fabrique sur l'affiche qu'il validera.
- **Q5, suivi.** Aucune tâche Origin. Estimation de Claude : 9 h (conception 1, code et tests 5, script du lot 1,5, revue et recette 1,5).
- Risque : un lecteur de code QR qui refuse une adresse en capitales. À vérifier sur iPhone et Android avant d'imprimer ; repli en minuscules, code de 25 modules au niveau de correction M.
- Risque : chiffres faibles et lents à venir (quelques scans par mois et par magasin). Le tableau dit « aucun passage » plutôt qu'un pourcentage sur zéro.

## Évolution du 11.12 : entonnoir et parcours horodatés (D-0259)

Demande de Xavier : voir combien de personnes ont fait quoi, suivre quel client et jusqu'où, noter l'heure de chaque étape pour estimer un parcours.

- **Parcours.** Chaque scan ouvre un parcours (jeton aléatoire, lieu et affiche du moment). `/a/{code}` renvoie vers la page de vente avec `?p=<jeton>` au lieu de `?o=<code>`.
- **Étapes horodatées**, dans l'ordre : scan ; page de vente affichée ; essai ouvert ; micro accordé ou refusé ; dictée envoyée ; offre d'essai affichée ; métier choisi ; courriel donné ; compte créé ; première offre dans le compte ; abonnement payé. Les quatre premières sont écrites par la page (envoi discret au serveur) ; les suivantes existent déjà dans la base (`essai_site`, `artisan`, `offre`, paiements) et se lisent à travers le lien `essai_site.parcours_id`.
- **Qui.** Anonyme jusqu'au courriel ; ensuite le courriel, puis l'entreprise du compte.
- **Écrans.** Le tableau par lieu devient un entonnoir (une colonne par étape). Un lieu ouvre la liste de ses parcours (heure du scan, étape atteinte, qui, durée). Un parcours ouvre sa frise : chaque étape avec son heure et le temps écoulé depuis la précédente.
- **Protection des données.** La phrase de Q3 couvre l'origine et les étapes horodatées de l'essai.
- **Estimation revue** : 15 h au lieu de 9 (journal des étapes 3 h, écrans entonnoir, parcours et frise 3 h). Tâche Origin 705 à rallonger par Xavier, l'outil ne modifie pas une estimation.
- **À trancher sur la maquette** : la liste des étapes ; la durée de conservation des parcours anonymes (proposition : 12 mois).

## Évolution du 11.12 : le PDF des affiches dans l'administration (D-0262, D-0263)

Réponses à la maquette : remise B, tableau A, onze étapes, parcours anonymes gardés 12 mois, hors chantier validé (D-0262).

- **« Préparer des affiches »** (ancien « Préparer des codes ») : combien, format A4 ou A3, puis « Préparer le PDF ». Dicta crée les codes et fabrique un PDF d'une page par affiche ; les lots déjà faits restent téléchargeables. Le script de l'affiche ne sert plus au lot.
- **Fabrication.** L'affiche validée (`hie r02g`) entre dans l'application en PDF vectoriel, sans code QR, aux formats A4 et A3 (sortie du chantier de l'affiche, contrôlée par `controle-pdf.py`). Pour chaque code, la page est reprise telle quelle et le code QR dessiné par-dessus, en rectangles pleins qui se recouvrent (pas de filets clairs), à la place et à la taille du code validé (35,5 mm en A4, 50 mm en A3).
- **Dépendance.** dompdf ne reprend pas un PDF existant : ajout de `setasign/fpdi` et `setasign/fpdf` (licences MIT et libre), versions verrouillées dans `composer.lock`. À vérifier en phase 4 : le lecteur gratuit de FPDI lit le PDF de l'affiche (pas de flux d'objets compressés).
- **Preuve.** Chaque page du PDF produit est décodée par un lecteur de code QR dans les tests, et le code lu doit être celui de la page.
- **Ouvert sur la maquette** : imprimante de bureau seulement (X) ou case « Pour un imprimeur » qui ajoute 3 mm de fond perdu (Y).
- **Estimation revue** : 18 h (PDF des affiches 3 h de plus).


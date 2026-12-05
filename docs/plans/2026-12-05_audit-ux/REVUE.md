# REVUE du lot 1 : versions de l'offre

Une relecture indépendante (un agent Opus, lecture seule, sans rien exécuter), le 2026-12-05, sur le diff entre `origin/chantier-voix-offre` et la branche `audit-ux` avant corrections. Une seule lentille pour les trois sujets (sécurité, justesse, régressions) : la revue lourde à trois lentilles du profil n'a pas été faite. Chaque trouvaille a été vérifiée dans le code par la session principale avant d'être corrigée.

## Verdicts

| Trouvaille | Verdict | Suite |
|---|---|---|
| Sécurité | rien trouvé | isolation, verrou, CSRF et échappement relus ; tests d'isolation et de verrou verts |
| J1, TVA figée pour la moitié de la facture | juste | corrigé : la facture suit les réglages du compte de bout en bout, comme avant le lot ; l'offre sortie garde les siens pour son total et son PDF |
| J2, TVA figée à 0 avant qu'elle soit choisie | juste | corrigé : rien ne se fige tant que la TVA n'est pas définie (`VersionsSortieTest::testSansTvaChoisieLAcceptationNeFigeAucunTaux`) |
| J3, état lu contre la dernière version sortie | juste | corrigé : colonne `offre.envoyee_empreinte`, l'état se lit contre la dernière version envoyée (`VersionsSuiviTest`, trois tests) |
| J4, envoi retiré sur la seule dernière version | juste | corrigé autrement que proposé : chaque envoi note la version qu'il envoie et sa date d'avant, « Pas envoyée » la lui rend (`DepotVersions::remettreEnvoi`) ; aucune règle sur les heures |
| J5, empreinte liée à la fiche du client | juste | corrigé pour le carnet : une fiche compte par son identité, corriger son adresse ne change aucune offre. Le taux de TVA d'un produit du catalogue reste dans le contenu : s'il change, le total de l'offre change vraiment (comportement d'avant le lot), à trancher par Xavier |
| J6, course entre téléchargement et « Marquer » | juste, étroit | non traité |
| J7, rendu du PDF dans l'envoi et dans la facture | juste | non traité : un rendu en panne fait échouer l'envoi noté |
| J8, nom du fichier et mention du PDF | juste | corrigé : `Offre-1-B.pdf` au partage et au téléchargement ; la mention ne paraît que si le client a déjà reçu l'offre. Les noms de fichier du panneau « Suivi » et de la relance restent `Offre-N.pdf` |
| J9, libellé « Version acceptée » | juste, rare | non traité |
| J10, reprise d'une version | en partie | corrigé : des conditions vides valent aucune condition. Non traité : la reprise ne rend ni la TVA ni l'arrondi de la version, ni le taux d'un produit disparu |

Après corrections : suite complète verte, analyse propre, recette locale au navigateur rejouée (voir `ETAT.md`, Preuves).

---

Rapport de l'agent, tel qu'il l'a rendu (typographie reprise) :

## Revue du lot « versions de l'offre » (audit-ux, lot 1)

Diff relu : `origin/chantier-voix-offre` contre l'arbre de travail de `/home/xavie/offreGen-audit-ux` (78b1b1f, 1502485, fichiers non commités). Lecture seule : aucun test lancé, aucune base touchée. « Vérifié » veut dire : chemin suivi dans le code ligne par ligne ; rien n'a été exécuté.

### 1. Sécurité

Rien de bloquant trouvé.

- Isolation : `DepotVersions` filtre chaque requête par `artisan_id` (lecture, `pdf`, `dernierPdf` par jointure `v.artisan_id = p.artisan_id`, `noterEnvoi`, `recalerEnvoi`). `VersionControleur::version()` passe par `DepotOffres::parId` puis `parRang`, tous deux filtrés. `DepotOffres::reprendre` verrouille l'offre filtrée par artisan, et repasse `client_id`, `representant_id`, `produit_id` du JSON par `clientDeLArtisan` / `produitDeLArtisan`. Vérifié. Les tests d'isolation existent (`tests/Http/IsolationRoutesTest.php:111-114, 182-183`), non lancés.
- Verrou : `offre_version_reprendre` (POST, hors PERMISES, sans préfixe `suivi_`) est enveloppé par `verrouiller` et répond 409 sur une offre acceptée. Les trois routes `suivi_version_*` sont en GET et n'écrivent pas. Vérifié.
- GET qui écrit : aucun nouveau (`apercu`, `pdf`, `ecarts`, `panneau` ne font que lire ; le cache `pdfGarde` existait déjà).
- Échappement : Twig en `autoescape: html` et `strict_variables: true` (`src/Http/Conteneur.php:566-567`), aucun `|raw` dans les gabarits touchés. Le JSON d'une version n'est jamais rendu brut : seules les chaînes d'`Ecarts` arrivent au gabarit, échappées.
- CSRF : chaque formulaire nouveau porte `_csrf` ; `noterSortie` (apercu-pdf.js) soumet le formulaire qui le porte.
- Remarque mineure : `offre_sortir` est dans PERMISES, donc une offre acceptée peut recevoir une version de plus et voir `version_empreinte` réécrite (le contenu ne bouge pas). Voir J9.

### 2. Justesse

#### J1. Important : la TVA « figée » ne l'est que pour la moitié de la facturation (vérifié)
- `FactureControleur::lireFacturer` (l. 272) calcule `reste`, les parts d'acompte et le contrôle « plus que le reste » avec `figesPour($offre)`.
- Mais `donneesDe` (l. 775), `emettreFacture` (l. 513-515) et `liste` (l. 64) lisent les réglages du compte, non figés ; `Montants::de` (src/Facture/Montants.php:29-30) prend alors le taux et l'arrondi du compte pour tout brouillon, et l'émission fige ces valeurs-là.
- Scénario : offre envoyée à 8.1 %, arrondi oui (tva_figee = 810, arrondi_fige = 1). L'artisan passe ses réglages à « au centime » ou change de taux. Facture finale : ses lignes copiées ont `tva_pour_dix_mille` null quand la ligne suit le taux de l'offre (l. 341), donc la finale se calcule et s'émet au taux et à l'arrondi du compte. Total de la finale différent du total de l'offre affiché, alors que `reste` a été contrôlé sur le total figé. Avant le lot, tout suivait le compte : c'était cohérent. Régression introduite par un gel partiel.
- Piste : figer aussi dans `donneesDe`/`emettreFacture` (taux et arrondi de l'offre liée), ou écrire le taux explicite sur chaque ligne de la finale.

#### J2. Important : TVA figée à 0 pour toujours si l'offre est acceptée avant que la TVA soit définie (vérifié dans le code, parcours d'écran non joué)
- `VersionsOffre::accepter` appelle `sortir` sans tester `envoiBloque` (contrairement à `envoyee` et `sortir` du contrôleur).
- Sans TVA définie, `Reglages` porte `tvaPourDixMille = 0` (src/Compte/Reglages.php:182-183).
- Chemins : `FactureControleur::creer` avec `suite=corriger` (le brouillon ne passe pas par `emettreFacture`, seul endroit qui teste `envoiBloque`, l. 491), ou un POST `reponse=acceptee` (accepter n'exige pas d'envoi, point 18). La version d'acceptation écrit `tva_figee = 0`.
- Ensuite chaque sortie réécrit la valeur déjà figée (`$d['r']` vient de `figesPour`, VersionsOffre.php:67-68) : l'offre reste à 0 % même après que l'artisan a défini 8.1 %, et même remise en attente et renvoyée.
- Piste : ne rien figer tant que `tvaDefinie` est faux, ou refuser l'acceptation-version dans ce cas.

#### J3. Important : l'état compare à la dernière version SORTIE, pas à la dernière ENVOYÉE (vérifié ; conforme à la lettre du point 8, contraire au point 16)
Trois chemins où le client a encore l'ancienne version et où « Mes offres » dit « Envoyée / En attente / À relancer » au lieu de « Modifications à envoyer » :
1. PC : offre envoyée (v1), modifiée, « Télécharger le PDF » (v2, TELECHARGEMENT), jamais marquée. `version_empreinte = v2`, `differe = false`. Seul le panneau Suivi montre « pas encore marquée envoyée » ; la liste et le courriel de suivi (`RappelsOffres`) non.
2. Téléphone : v1 envoyée, modifiée, partagée (v2), puis « Pas envoyée ». v2 reste la référence ; l'offre redevient « Envoyée le (date de v1) » sans signal de modifications.
3. v1 envoyée, modifiée, « Acceptée » par erreur puis « Annuler » : la version ACCEPTATION reste la dernière, `DepotSuiviOffres::annuler` ne touche ni `version_empreinte` ni la version ; l'offre repart « en attente » et les modifications disparaissent de l'état. `a_marquer` exclut ACCEPTATION, donc rien ne le dit nulle part.
- Piste : comparer à l'empreinte de `derniereEnvoyee` pour l'état « Modifications à envoyer » quand l'offre est envoyée, et garder la dernière sortie pour « ne pas refaire le PDF ».

#### J4. Important : `recalerEnvoi` ne recale que la dernière version (vérifié)
- `DepotVersions::recalerEnvoi` : `ORDER BY rang DESC LIMIT 1`.
- Scénario : partage de v1 (v1.envoyee_le = D1, premier envoi). Modification, téléchargement sur PC (v2, aucun geste au journal, donc « Je ne l'ai pas envoyée » reste proposé). « Je ne l'ai pas envoyée » : l'offre revient à `envoyee_le = NULL`, la requête ne touche que v2 (déjà NULL), v1 garde D1.
- Résultat : `derniereEnvoyee` rend v1 pour une offre jamais envoyée ; « Version envoyée, envoyée le D1 » dans les options avancées ; la relance (si l'offre est renvoyée plus tard sans changement) joindrait v1.
- Piste : `UPDATE ... SET envoyee_le = NULL WHERE envoyee_le > :e` (ou `IS NOT NULL` quand `:e` est NULL) sur toutes les versions de l'offre.

#### J5. Important : l'empreinte dépend de données hors de l'offre (vérifié ; à trancher par Xavier)
- `client_nom` / `client_adresse` viennent de la fiche client (`DepotOffres::SELECT_OFFRE`, l. 31) ; le taux d'une ligne vient de `COALESCE(l.tva_pour_dix_mille, p.tva_pour_dix_mille)` (l. 42).
- Conséquences : corriger l'adresse d'un client passe d'un coup toutes ses offres envoyées en « Modifications à envoyer » et leur PDF (`pdf()`) n'est plus le PDF gardé. Changer le taux d'un produit (`DepotProduits.php:156`), supprimer un produit (l. 167, le lien passe à NULL) ou remplacer le catalogue (`remplacerTout`, l. 174) change le taux des lignes, donc l'empreinte ET le total d'offres envoyées ou acceptées : la promesse « un PDF déjà créé ne change plus » (point 11) ne couvre que le taux du compte.
- Le changement de total sur suppression d'un produit existait avant le lot ; le lot l'amplifie en changeant l'état en masse.

#### J6. Mineur : création de version, rejeu et concurrence
- Pas de doublon trouvé : `ajouter` verrouille l'offre (`FOR UPDATE`), compare l'empreinte sous verrou, calcule le rang sous verrou, et l'index unique `(artisan_id, offre_id, rang)` tranche en dernier. Transaction imbriquée dans `FactureControleur::creer` : `Base::transaction` réutilise la transaction ouverte, l'annulation de l'émission retire version et acceptation ensemble. Vérifié.
- Course réelle mais étroite : « Marquer comme envoyée » après un téléchargement, si l'offre a changé entre-temps (autre onglet, autre appareil) : `envoyee()` crée une version PARTAGE du contenu nouveau, jamais téléchargé, et la note envoyée. Vérifié dans le code, scénario non joué.
- `SuiviOffreControleur::reponse` : `sortir` valide sa version avant `accepter`, hors transaction commune ; un échec d'`accepter` laisse une version ACCEPTATION sans acceptation. Sans effet visible grave.

#### J7. Mineur : rendu PDF ajouté sur des chemins qui n'en faisaient pas (supposé)
- `envoyee()` rend désormais le PDF côté serveur quand le contenu a changé. Normalement servi par `pdfGarde` (même HTML que le GET `/pdf` juste avant). Si le moteur de rendu tombe ou si la date du jour a changé entre l'aperçu et le partage (la mention « Mise à jour du … » et la validité dépendent du jour), le partage a abouti mais l'envoi n'est pas noté (500).
- `FactureControleur::creer` avec `corriger` rend maintenant le PDF de l'offre dans la transaction (verrou tenu pendant le rendu) ; avant, ce chemin ne rendait rien.

#### J8. Mineur : écarts avec la spécification (vérifié)
- Point 5 : le fichier qui part s'appelle toujours `Offre-N.pdf` (`OffreControleur::apercu` `fichier`, `_panneau.html.twig:35` `data-fichier`, `relancer.html.twig:13`). Seuls les PDF ouverts depuis les options avancées portent `Offre-N-B.pdf`.
- Points 6 et 22 : une offre envoyée avant le lot, modifiée puis renvoyée, donne sa première version (référence `N`, sans « Mise à jour du … ») alors que le client a déjà un PDF du même numéro.
- Point 6 à l'inverse : une offre téléchargée sur PC jamais envoyée, puis modifiée, porte « Remplace la version précédente » alors que le client n'a rien reçu.

#### J9. Mineur : libellés des versions
- `VersionControleur::liste` nomme « Version acceptée » la version la plus récente, même quand c'est un téléchargement fait après l'acceptation (possible par `offre_sortir`, permis sur une offre acceptée, si la fiche client a changé, cf. J5) ; la vraie version d'acceptation devient « Ancienne version ».

#### J10. Mineur : « Reprendre cette version »
- Ne restaure pas `tva` ni `arrondi` de la version (`tva_figee` de l'offre reste celui de la dernière sortie) : reprendre une version faite à un autre taux ne redonne pas son total. Choix défendable, non écrit dans la spec.
- Une ligne dont le produit a disparu perd le taux du produit (seul `tva_ligne` est restauré) : total différent de la version reprise, sans message.
- `$json` réécrit `[]` en NULL : une offre dont `conditions` vaut `"[]"` passerait de `[]` à `null` dans le contenu, donc « Modifications à envoyer », alors qu'`Ecarts` compare `conditions` avec `!=` (`[] != null` est faux) et affiche « Aucune différence ». Supposé : je n'ai pas vérifié si `"[]"` est stocké un jour.
- `prix_dicte_centimes`, `entendu`, `a_verifier` sont perdus à la reprise (les questions sous la ligne ne reviennent pas). Probablement voulu.

### Empreinte : stabilité
Pas de défaut trouvé. PDO en préparations natives (`ATTR_EMULATE_PREPARES => false`) : entiers rendus en `int`, et `Contenu::de` caste tout ce qui compte ; ordre des clés fixé par construction ; lignes triées `rang, id` ; rabais et conditions décodés gardent l'ordre stocké (stable tant que l'écriture ne réordonne pas les clés, non vérifié) ; pas de flottant dans le contenu.

### Coût en requêtes
- Liste « Mes offres » : une requête `lignesDe` de plus (les lignes sont déjà chargées par `totauxEtARelire` ; on pourrait les passer). Calcul d'empreinte en mémoire, négligeable jusqu'à 500 offres. Pas de N+1.
- Écran d'une offre : `differe` calculé trois fois (etats, panneau, vueDocument), lignes lues trois ou quatre fois, `deOffre` charge le JSON de toutes les versions. Acceptable, à surveiller.

### 3. Régressions sur l'existant
- Facturation : J1 (taux et arrondi de la finale), J2, J7.
- Suivi et relances : la relance joint la dernière version envoyée, correct ; J3 et J4 faussent l'état et la version « envoyée ».
- Aperçu d'une facture (même gabarit, même script) : rien trouvé. Les variables nouvelles sont gardées par `?? false` / `?? null` (strict_variables), `noterSortie` ne fait rien sans `form[data-apres-telechargement]`, le libellé reste « Envoyer » / « Renvoyer » pour une facture, et `!navigator.canShare` garde le comportement d'avant pour elle.
- Document : `_blocs.html.twig` lit `d.facture`, défini par `document/_base.html.twig:9`, donc sans erreur en strict_variables.
- Migration : additive, types des clés étrangères cohérents (`INT UNSIGNED`), cascade sur suppression d'offre et de compte (`DepotDemosFinies` efface `offre`, la cascade suit).

### Ce que je n'ai pas vérifié
- Aucun test exécuté (consigne). Les scénarios J1 à J5 sont tirés du code, pas joués.
- Le parcours d'écran exact qui mène à une facture « corriger » sans TVA définie (J2).
- Le format réel stocké de `offre.conditions` et `offre.rabais` (J10, stabilité).

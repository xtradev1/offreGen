# SPEC : suites de l'audit d'ergonomie du 5 décembre 2026

Écrite le 2026-12-05, après l'audit (`docs/audits/2026-12-05-easy-offres/rapport.html`, copie SynologyDrive, non suivie par git), une planche avant / après, puis cinq tours de prototype cliquable. Elle relève ce que Xavier a validé et dit ce que le chantier livre, en trois lots. Référence visuelle : `PROTOTYPE-cliquable.html` de ce dossier (variante « Proposé » de chaque parcours). Mots exacts de Xavier et journal : `ETAT.md` ; sa note sur les versions : `NOTE-gestion-des-versions.md`.

## Problème

Constaté dans le dépôt (`origin/chantier-voix-offre`, commit `1330a7a`) et sur le site de test pendant l'audit :

- **Un PDF envoyé n'existe plus après l'envoi.** `Offre\PdfGarde` ne garde que le dernier rendu d'une offre, comme cache (`var/cache/offres-pdf`). Une offre se recalcule à chaque ouverture : changer un prix, la TVA ou l'arrondi du compte change le document que le client a déjà reçu, sans trace de l'ancien.
- **Sur un PC, l'envoi ne se note jamais.** Sans partage de fichier, « Envoyer » télécharge le PDF et rien n'est noté (`OffreControleur::envoyee`, commentaire de la décision D8). L'offre reste « Prête », le suivi et les relances ne démarrent pas.
- **L'état « À renvoyer » compare deux dates** (`modifiee_le > envoyee_le`, `SuiviOffre::etat`). Un prix changé puis remis laisse l'offre « À renvoyer », et l'artisan ne voit nulle part ce qui a changé ni ce que son client a en main.
- **La vérification se fait deux fois.** L'écran de relecture au pouce (`RelectureControleur`, `/offres/{id}/relire`) montre une ligne à la fois, hors de l'offre ; les mêmes doutes sont déjà écrits sous les lignes de l'offre (`templates/offre/_rangee.html.twig`), jusqu'à trois notes empilées.
- **La mise en route bute en trois endroits** : une entreprise absente du registre du commerce, le premier client (liste vide, puis fiche), « Mes offres » sans offre.
- **Les réglages** annoncent « 4 rubriques sur 5 complètes » sans dire ce qui manque ni à quoi cela sert ; la page des courriels demande un bouton « Enregistrer » que les autres n'ont pas.

## Utilisateurs

- **L'artisan** (droit `Route::ARTISAN`), sur son téléphone d'abord, sur un PC au bureau. « L'artisan ne doit jamais avoir besoin de comprendre le système de révision » (note de Xavier).
- **Le compte gratuit et le compte d'essai** : comme un compte normal.
- **Le compte de démonstration d'un commercial** : l'envoi y est bloqué (existant), donc aucune version.
- **Le client de l'artisan** ne voit que le PDF. Il n'a ni lien ni écran dans Dicta (hors périmètre du suivi, inchangé).

## Périmètre

Chaque phrase se vérifie à l'écran ou par un test.

### Lot 1 : versions automatiques de l'offre, envoi sur PC

Le parcours tient en trois gestes : modifier, vérifier, envoyer. Le mot « révision » et les lettres A, B, C ne paraissent nulle part.

**Ce qui fait une version**

1. Une version naît quand un PDF sort de Dicta : partage abouti sur le téléphone, ou téléchargement sur un PC. Elle garde le fichier PDF tel qu'il est sorti, le contenu de l'offre à cet instant (lignes, rabais, TVA, arrondi, conditions, textes, client), son total, sa date et la façon dont elle est sortie.
2. Un PDF gardé ne se refait jamais et ne s'écrase jamais, même si le modèle, la marque ou le code du rendu changent ensuite.
3. Ouvrir l'aperçu ne crée aucune version. Sortir deux fois le même contenu n'en crée qu'une : le second téléchargement rend le fichier gardé.
4. Une offre jamais sortie se modifie librement, sans version.
5. Le numéro de l'offre ne change jamais. Chaque version porte une référence interne (1, 1-B, 1-C), visible seulement dans « Options avancées » et dans le nom du fichier (`Offre-1-B.pdf`).
6. À partir de la deuxième version, le PDF porte sous son titre : « Mise à jour du 05.12.2026. Remplace la version précédente. »

**Modifier une offre déjà sortie**

7. Aucun bouton, aucune fenêtre : l'artisan change une ligne comme sur une offre neuve.
8. L'offre passe « Modifications à envoyer » dès que son contenu diffère de la dernière version sortie, et redevient « Envoyée » si le contenu redevient le même. La comparaison porte sur le contenu, plus sur les dates. Cet état remplace « À renvoyer » ; la couleur (jaune), l'ordre dans « Mes offres » et la pastille de bloc « Modifiée » restent ceux du suivi.
9. Le bandeau au-dessus du total dit : « Modifications à envoyer. Votre offre précédente est conservée automatiquement. » Il remplace « Modifiée depuis l'envoi du… » et ne bloque rien.
10. Rien ne part tout seul : une modification n'envoie rien au client et ne crée pas de version.
11. Un changement de TVA ou d'arrondi dans les réglages ne change pas une offre déjà sortie : elle garde ceux de sa dernière version. Une offre jamais sortie suit les réglages. La page « TVA et arrondi » le dit : « Vaut pour vos prochaines offres. Un PDF déjà créé ne change plus. »

**Envoyer**

12. Sur le téléphone, le bouton de l'aperçu s'appelle « Partager le PDF ». Partage abouti : version créée et envoi noté, comme aujourd'hui, avec « Pas envoyée » dans le message.
13. Sur un PC sans partage de fichier, le bouton s'appelle « Télécharger le PDF ». Il crée la version, puis la barre propose « Marquer comme envoyée », qui note l'envoi (date, relances remises à zéro : règle 18 du suivi). Tant que l'offre n'est pas marquée, le suivi dit : « PDF téléchargé le …, pas encore marquée envoyée. »
14. « Je ne l'ai pas envoyée » retire l'envoi et garde la version : le PDF est quand même sorti.
15. Quand des modifications attendent, l'aperçu montre le nouveau PDF avec la phrase : « Ce PDF contient vos modifications. Votre offre précédente est conservée automatiquement. »

**Suivi**

16. Tant que des modifications attendent, l'onglet « Suivi » dit ce que le client a en main : « Votre client a la version du 05.12.2026, CHF 1'060.00. », puis « Vos modifications ne partent pas toutes seules : générez l'offre, puis envoyez le nouveau PDF. »
17. Le message de relance joint le PDF de la dernière version envoyée, jamais le brouillon.
18. « Acceptée » porte sur l'offre telle qu'elle est à cet instant, envoyée ou pas : le client a pu dire oui au téléphone (Xavier, 05.12). Aucune fenêtre. Si le contenu diffère de la dernière version, ou s'il n'y a aucune version, Dicta en garde une sans rien demander : c'est la copie de ce qui est accepté. L'historique note sa référence et son montant, et l'offre se verrouille (règle 22 du suivi, inchangée).
19. Sous les gestes du suivi, « Options avancées », fermées par défaut, avec le nombre de versions. Ouvertes, elles montrent, de la plus récente à la plus ancienne : le nom (« Brouillon en cours », « Version envoyée », « Version téléchargée », « Ancienne version »), la référence, le montant et l'écart avec la précédente, les dates de sortie et d'envoi, « Voir le PDF », « Télécharger », et « Ce qui a changé ». L'historique des gestes y descend aussi.
20. « Ce qui a changé » ouvre une fenêtre à la demande : une carte par produit, une ligne par changement (ancienne valeur barrée, flèche, nouvelle valeur), puis le total avant et après. Croix en haut à droite.
21. « Reprendre cette version », sur l'aperçu d'une ancienne version, recopie son contenu dans l'offre. Aucun PDF gardé n'est touché ; l'offre passe « Modifications à envoyer » si le contenu repris diffère de la dernière version.

**Offres d'avant ce lot**

22. Une offre envoyée avant la livraison n'a pas de PDF gardé. Sa première version s'affiche « Envoyée le …, PDF non conservé », et son état « Modifications à envoyer » se lit sur les dates, comme aujourd'hui, jusqu'à sa prochaine sortie.

### Lot 2 : vérifier dans l'offre, sans écran de relecture

23. L'écran de relecture au pouce disparaît : routes `/offres/{id}/relire`, gabarit, contrôleur. Le compte des lignes à relire (`Offre\Arrivee`) reste le seul, partout.
24. Tant qu'une ligne est à vérifier, le bouton du bas dit « Vérifier N lignes » ; il amène la première à l'écran et la fait clignoter. Sans ligne à vérifier, il dit « Générer l'offre ».
25. Sous une ligne, une seule question à la fois, sur une seule ligne de texte, avec deux réponses et pas plus. L'ordre : le produit, l'unité, le prix, puis le catalogue.
26. Le produit : « Dicté « Protection du sol » : ce produit ? » avec « Oui » et « Autre ». « Oui » relie le nom dicté au produit pour les prochaines dictées, sans autre question, avec « Annuler » dans le message. « Autre » ouvre le choix d'un produit du catalogue ; le produit choisi remplace celui de la ligne et reçoit le lien.
27. L'unité : « Dicté en m², catalogue au forfait », avec les deux unités pour réponses.
28. Le prix : « Prix dicté 5.00 » avec « Juste » et « Changer ». Quand le catalogue n'a pas de prix, le prix dicté est déjà dans la case. « Changer » met le curseur dans la case et la question devient « Tapez le bon prix dans la case », avec « Valider » et « Annuler » ; « Annuler » remet l'ancienne valeur.
29. Le catalogue : « Mettre 5.00 au catalogue ? » avec « Oui » et « Non ». Cette question ne compte pas dans les lignes à vérifier et ne retient pas « Générer l'offre ».
30. Une ligne seulement marquée « À vérifier » : « C'est juste » et « Changer », même mécanique.
31. Les réponses sont des pastilles fines dans une zone de toucher de 48 px (`CODING_RULES.md`, Ergonomie).

### Lot 3 : mise en route, premier client, « Mes offres » vides, réglages

**Mon entreprise**

32. Quand la recherche au registre du commerce ne trouve rien, ou que le registre ne répond pas, un bouton « Saisir mon entreprise » ouvre la fiche à remplir à la main.

**Modèle du document**

33. L'écran propose deux cartes : le modèle proposé pour le métier, et le modèle choisi quand il diffère. Un lien ouvre la grille des douze.
34. Toucher un modèle l'ouvre en grand. On passe au suivant et au précédent par deux flèches, ou en glissant du doigt (l'image suit le doigt, le modèle change au-delà de 40 px). « Je prends celui-là » le choisit ; un lien ramène au modèle proposé.

**« Mes offres » sans offre**

35. Sur le téléphone : une carte « Votre première offre », avec « Dicter une offre » (orange, la couleur du micro, qui se met à battre) et « Importer un audio ».
36. Arrivé par l'essai du site, l'artisan a déjà une offre : elle est dans la liste et la carte dit « Votre première offre depuis l'application ».
37. Sur un PC : la carte explique en une phrase et renvoie aux deux boutons du menu de gauche, sans les répéter.

**Premier client**

38. Carnet vide : « Choisir le client » ouvre directement la fiche d'un nouveau client, sans passer par une liste vide.
39. Arrivé par la carte du client : « Enregistrer » ramène à l'offre, client rempli ; il reste à toucher « Générer l'offre ».
40. Arrivé par « Générer l'offre » sans client : l'écran s'appelle « Pour qui est cette offre ? » et le bouton « Enregistrer et voir le PDF » mène à l'aperçu.

**Réglages**

41. En tête, deux états remplacent les cinq points : « Prêt à créer des offres », et « Prêt à facturer » ou « Pour facturer, ajoutez votre IBAN ».
42. Toucher l'état de l'IBAN ouvre « Mon entreprise », le curseur dans la case de l'IBAN. Un IBAN refusé (`Compte\Iban::lire`) le dit sous la case et n'est pas enregistré ; un IBAN juste fait passer l'état à « Prêt à facturer ».
43. Les rubriques se rangent en trois groupes : Entreprise (Mon entreprise, TVA et arrondi), Documents (Ma marque, Phrases du document, Conditions de l'offre), Compte (Courriels, Mot de passe).
44. La page « Courriels » s'enregistre à chaque case, comme les autres réglages ; son bouton « Enregistrer » disparaît. Aucune page ne porte la phrase « Chaque changement est enregistré aussitôt ».

## Hors périmètre

- **Tout lien ou écran pour le client de l'artisan, l'acceptation en ligne.** Inchangé depuis le suivi : aucun envoi au nom de l'artisan n'existe. Les versions gardées préparent l'acceptation en ligne (roadmap, 24.11 : « elle exige une copie figée de la version acceptée »), sans la livrer.
- **Des frais en plus après l'acceptation.** Ils se posent sur la facture, qui a déjà « + Ligne » sur son brouillon ; l'offre acceptée reste verrouillée.
- **Le réglage du rythme des courriels et des relances** (choisir de quoi être prévenu et quand) : tâche Origin 676.
- **Les versions d'une facture.** Une facture émise est déjà figée (`DepotFactures::emettre`).
- **Comparer deux PDF à l'image.** « Ce qui a changé » compare les contenus.
- **Les propositions de l'audit absentes du prototype.** Elles n'ont pas été soumises à Xavier dans leur forme finale.

## Critères de succès

- Sur le site de test, avec des données inventées, Xavier joue sans aide : envoyer depuis un PC et marquer envoyée ; modifier un prix, lire « Modifications à envoyer », remettre le prix, lire « Envoyée » ; envoyer la mise à jour et retrouver l'ancien PDF dans « Options avancées » ; vérifier une offre dictée de trois lignes sans quitter l'offre ; créer son premier client par les deux chemins ; choisir un modèle en glissant du doigt sur un iPhone.
- Un test prouve qu'un PDF gardé est rendu à l'octet près après un changement de prix, de TVA du compte, de modèle et de version du code.
- Un test prouve qu'ouvrir l'aperçu dix fois ne crée aucune version, et que deux sorties du même contenu n'en créent qu'une.
- Un artisan ne lit ni ne télécharge la version d'un autre (test d'isolation sur chaque route nouvelle, fichiers compris).
- Les mots « révision » et « Révision » sont absents des gabarits et des PDF (grep).
- Les routes de relecture répondent 404 et plus aucun gabarit ne les cite (grep sur tout le dépôt) ; `Offre\Arrivee` et le guide de la démo sont rejoués.
- Modifier une offre envoyée puis l'envoyer : aucun toucher de plus qu'aujourd'hui sur le téléphone ; un de plus sur un PC (« Marquer comme envoyée »).
- La suite complète, PHPStan et la sonde d'exposition sont verts.

## Contraintes

- `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md` : accès aux données par `src/Donnees/` avec l'identifiant de l'artisan, droit déclaré sur chaque route, jeton CSRF, migration additive.
- Les PDF gardés vivent hors de `public/` et hors du cache (`var/cache` se vide), rangés par artisan ; ils partent avec l'offre supprimée et avec le compte supprimé, et entrent dans la sauvegarde.
- Réutiliser : `envoyee_le`, `premier_envoi_le`, `offre_evenement` et « Annuler » (`DepotSuiviOffres`), l'état jaune et le bandeau du suivi, le verrou de l'offre acceptée (`SuiviOffreControleur::verrouiller`), `OffreControleur::rendrePdf`, la file des gestes à clé unique (`DepotEnvois`), la fenêtre `_feuille.html.twig`, le choix d'un produit depuis la fiche d'une ligne (`77fef9a`), `Compte\Iban`.
- Ne pas casser : les règles 15 à 22 du suivi (`docs/plans/2026-11-28_relance-offres/SPEC.md`), la facturation, le compte de démonstration, le guide de la démo, la hauteur des lignes de l'offre.
- Ce chantier amende deux textes : `CODING_RULES.md`, Ergonomie, qui cite la relecture d'une ligne (décision D5 du 15.11) ; la SPEC du suivi, points 8, 9 et 16, pour l'état renommé. Chaque amendement s'écrit dans les décisions du roadmap.
- Carte : bordure de couleur entière ou aucune. Cibles de 48, 56 et 64 px.
- Production fermée à Claude ; déploiement sur le test après accord de Xavier, à chaque fois. Une branche par lot, fusionnée après sa recette.

## Risques

Tranchés par Xavier le 05.12 (« oui pour les sept points ») ; les points 2, 5 et 7, qu'il a demandé d'expliquer, gardent le choix écrit ici :

1. **Accepter une offre dont les modifications ne sont pas envoyées** (point 18). Tranché : pas de fenêtre, c'est l'offre du moment qui est acceptée. Xavier : « Ce n'est pas le job de l'application de fliquer les utilisateurs juste de mettre a disposition, ça doit rester simple. »
2. **La ligne « Mise à jour du … Remplace la version précédente. »** sur le PDF (point 6). Validée de fait avec le parcours, jamais commentée.
3. **TVA et arrondi figés à la sortie** (point 11). L'audit disait « vaut pour vos prochaines offres » ; ma lecture : une offre jamais sortie est encore un brouillon et suit les réglages.
4. **Un PDF téléchargé et jamais marqué envoyé compte comme version** (points 1 et 14). La note de Xavier ne parle que de l'offre « envoyée » ; un fichier sorti a pu partir.
5. **« Prête » ou « Brouillon ».** La note propose « Brouillon » ; l'application et le suivi disent « Prête ». Retenu : « Prête ».
6. **Le prix dicté repris d'office** quand le catalogue n'en a pas (point 28). Présent dans le prototype validé, question posée deux fois sans réponse directe.
7. **« Reprendre cette version »** (point 21). Utile rarement ; premier candidat à sortir du lot 1 si le temps manque.

Incertains, portés par le chantier :

8. **La note parle d'un « système de versionnement existant » : il n'existe pas.** Le lot 1 construit le stockage des versions. C'est le plus gros des trois lots.
9. **La place sur le disque.** Un PDF d'offre pèse quelques dizaines de kilo-octets ; à mesurer avec les douze modèles et un logo, puis à suivre.
10. **Les données.** Les versions gardent des adresses et des prix plus longtemps qu'aujourd'hui : durée de conservation à écrire dans la politique de confidentialité (Origin 463).
11. **Le lien entre un nom dicté et un produit** (point 26). Je n'ai pas vérifié qu'une table le porte déjà : à lire au plan, avant d'estimer le lot 2.
12. **Le retrait de la relecture touche 13 fichiers** (routes, contrôleur, deux gabarits, huit suites de tests, `Offre\Arrivee`). L'arrivée d'une dictée ouvre aujourd'hui la relecture quand il reste des lignes : ce chemin est à redessiner vers l'offre.
13. **Le glissement du doigt** n'est prouvé que dans un téléphone simulé. À recetter sur un vrai iPhone.
14. **La recette.** Rien de ce qui est sur la branche commune n'est recetté par Xavier, sauf quatre points ; ce chantier ajoute trois recettes à la pile.

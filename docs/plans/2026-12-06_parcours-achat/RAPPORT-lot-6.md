# Parcours d'achat : rapport du lot 6 (rappels de fin d'offres gratuites)

Branche `parcours-achat-rappels`, copie `~/offreGen-parcours-rappels`, base `offregen_parcoursrappels_test`. Rien n'est
poussé ni déployé, aucun courriel réel : les tests écrivent des fichiers `.eml`.

## Ce qui est fait

- `src/Compte/RappelsGratuits.php` (`Conteneur::rappelsGratuits()`) et `bin/rappeler-gratuits` (exécutable, sur le
  modèle de `bin/rappeler-demos`) : les quatre courriels de la SPEC (D1), textes de la section « Textes » repris mot
  pour mot, signés comme `BienvenueGratuite` (`cg.b.signature`, réponse à l'adresse de contact), pied « Pour ne plus
  recevoir ce courriel : Réglages, puis Courriels. » (D3).
  - r4 : toutes les dictées du plafond sauf une sont reçues (hors échecs, comme `DepotEnregistrements::recus`) et
    chacune a son offre. Bouton « Voir les formules » vers `/formules`.
  - r5 : le plafond est atteint et la dernière offre existe. Bouton « S'abonner à Solo » vers `/abonnement/nouveau`.
  - j2 : deux jours après la réception de la dernière dictée gratuite. Objet chiffré par `BilanGratuit::calculer`,
    total arrondi au franc par `Abonnement::prix` (« CHF 13’400 chiffrés en 42 minutes »).
  - j7 : sept jours après.
  - Le prix « CHF 44 » vient de `Abonnement::montant('solo', 'mois')`, pas d'un texte en dur.
- `src/Donnees/DepotRappelsGratuits.php` : la liste des comptes à examiner, les dictées d'un compte avec l'heure de leur
  offre, et `noter()` : un `UPDATE … WHERE colonne IS NULL` posé avant l'envoi, qui relit dans la même requête la case
  des réglages, le mot de passe et l'absence d'abonnement.
- Conditions communes : `CompteGratuit::est` (relu en PHP sur chaque ligne, et filtré en SQL), `acces_en_attente = 0`,
  case cochée, aucun abonnement en `attente` ou `paye`.
- Un rappel dû depuis plus de 3 jours (`RappelsGratuits::JOURS_DE_VALIDITE`) est noté sans envoi. Trois jours tout juste :
  il part.
- Migration additive `migrations/Version20261206170001.php` : `artisan.courriel_rappels_gratuits TINYINT(1) NOT NULL
  DEFAULT 1`, jouée sur la base de test (`migrations:up-to-date` : « Up-to-date »).
- `DepotReglages::courrielRappelsGratuits()` et `changerCourrielRappelsGratuits()`, sur le modèle des trois autres.
- `ReglagesCourrielsControleur` et `templates/reglages_courriels.html.twig` : la quatrième case « Rappels de fin
  d'offres gratuites », cochée par défaut, affichée au seul compte qui peut recevoir les rappels. Sans case à l'écran,
  l'enregistrement ne touche pas la colonne.
- `outils/deployer-test.sh` et `outils/deployer-production.sh` : ligne `gratuits="*/10 * * * * … test -f
  bin/rappeler-gratuits && $php bin/rappeler-gratuits …"`, ajoutée à la table des tâches, sur le modèle de
  `rappeler-offres`. `bash -n` passe sur les deux scripts.
- `docs/DEPLOIEMENT.md` : une ligne sur la tâche, la migration, et ce que fait le premier passage.

## Tests

`tests/Compte/RappelsGratuitsTest.php`, 11 tests, vus rouges avant le code (9 erreurs, 2 échecs), puis verts :

- les quatre rappels, chacun une fois, au bon moment (horloge de test), aucun avant l'heure (dictée reçue mais offre
  pas prête, 2 jours moins une minute, 7 jours moins une minute) ; texte entier de chaque courriel comparé à l'attendu,
  objet décodé, lien et libellé du bouton dans le HTML ;
- arrêt par un abonnement en attente, puis payé ; payé puis annulé (remboursé) : toujours rien ; annulé sans paiement :
  le rappel dû repart ;
- case décochée : rien, et rien n'est noté ; recochée : seul le dernier rappel dû part ;
- rien sans mot de passe, pour une démo, un compte sans plafond, un mois gratuit, un commercial, un modérateur, un
  administrateur ;
- rappel trop ancien noté sans envoi ; compte en retard sur trois rappels : un seul courriel, le dernier dû ;
- isolation : A et B au plafond le même jour, chacun reçoit ses chiffres et jamais ceux de l'autre ;
- plafond de 7 offres : « Vous avez dicté 6 offres. La septième est encore gratuite. », « Vos 7 offres gratuites sont
  faites » ;
- deux passages simultanés : `noter()` ne laisse gagner que le premier ; noter un rappel note les précédents ;
- écran : la case cochée par défaut, décochée puis recochée par le formulaire, absente pour un compte abonné, remboursé
  ou sans plafond, et leur envoi du formulaire ne change pas la colonne ;
- la commande existe et les deux scripts de déploiement posent sa ligne.

Échantillon imprimé depuis la base de test (pas seulement lu par les assertions) : objet
`CHF 13’400 chiffrés en 42 minutes` (espace insécable après CHF, apostrophe U+2019), texte, lien, pied et signature
conformes ; les quatre colonnes notées comme prévu.

Suite complète et analyse : voir la fin de ce rapport.

## Écarts et choix, avec leur raison

1. **Textes dans le code, pas dans `config/textes-onboarding.json`.** L'agent du lot 5 ajoute ses textes en fin du même
   fichier en ce moment : deux ajouts au même endroit font un conflit à la fusion. `CourrielsAbonnement` (lot 3) a fait
   de même pour ses courriels.
2. **Le titre du courriel reprend l'objet.** La SPEC donne un objet et un texte ; `Courriel` demande aussi un titre.
   Même choix que « Paiement reçu, merci » au lot 3.
3. **Le nombre suit le plafond du compte.** Les textes de la SPEC disent 5 ; un compte gratuit peut avoir jusqu'à 10
   offres (commercial) et l'administration pose ce qu'elle veut. Le 5 et le « cinquième » deviennent le plafond du
   compte, comme `cg.h.texte` et `cg.d.refus` le font déjà (`{offres}`). À 5, les mots sont exactement ceux de la SPEC.
   Un plafond d'une seule offre ne reçoit aucun rappel : les textes parlent de plusieurs offres.
4. **Un seul rappel par passage, le dernier dû.** Les précédents encore vides sont notés sans envoi. En marche normale
   (passage toutes les 10 minutes) rien ne change ; le cas vient d'un compte qui dicte sa 4e et sa 5e offre à moins de
   10 minutes d'écart (il ne reçoit pas « Il vous reste 1 offre » alors qu'il n'en reste plus), d'une case recochée,
   ou de la mise en service.
5. **Un compte qui a déjà payé une fois n'en reçoit plus**, même si l'abonnement a été annulé ensuite (remboursement par
   l'administration). Le rappel des deux jours promet le remboursement sous 30 jours, que le lot 3 réserve au premier
   abonnement (`premierPaiement()`). La SPEC dit « attente ou payé » ; un annulé sans paiement fait repartir les rappels.
6. **« Abonnement existant » s'entend de tout abonnement en attente ou payé, même terminé**, comme le dit la SPEC (D2).
   Un compte dont l'abonnement payé est arrivé à son terme ne reçoit plus ces rappels.
7. **Sans durée de dictée connue** (`duree_ms` vide partout), l'objet du rappel des deux jours devient « CHF … chiffrés en
   N offres » (texte relu de la carte, SPEC C2), au lieu de « en 0 minutes ».
8. **Heure de la « 4e offre » et de la « 5e offre »** : la création de l'offre (`offre.cree_le`) de la dictée concernée.
   Une offre supprimée ensuite compte encore comme faite.

## Ce qui n'est pas vérifié

- **Connexion puis retour.** La SPEC dit « après la connexion si besoin » : l'application n'a pas de retour à la page
  demandée après la connexion. Un artisan déconnecté qui touche le bouton arrive sur `/connexion`, puis sur l'accueil.
  Le construire touche la connexion (redirection ouverte à éviter) : hors de ce lot, à décider.
- **Total à zéro.** Un compte qui a supprimé toutes ses offres recevrait « CHF 0 chiffrés en … ». Non traité.
- Aucun envoi réel (SMTP), aucun rendu du courriel regardé dans une messagerie ; aucun écran regardé au navigateur (la
  case des réglages est vérifiée par le HTML rendu).
- `NumberFormatter` en règle `%spellout-ordinal-feminine` : vérifié avec l'ICU de WSL (« cinquième », « septième »),
  pas avec celui de l'hébergement. Il ne sert qu'au rappel r4.
- Migration jouée sur la base de test seulement (ni développement, ni site de test).
- `bin/rappeler-gratuits` n'a pas été lancé en ligne de commande : la classe qu'il appelle est testée, le fichier
  lui-même seulement par son existence.
- Les lignes de cron ne sont posées sur aucun serveur : aucun déploiement.
- Textes relus par la SPEC ; les deux variantes neuves (nombre autre que 5, « en N offres ») ne sont pas passées par
  `relecteur-xtradev`.

## Fichiers

Nouveaux : `src/Compte/RappelsGratuits.php`, `src/Donnees/DepotRappelsGratuits.php`, `bin/rappeler-gratuits`,
`migrations/Version20261206170001.php`, `tests/Compte/RappelsGratuitsTest.php`, ce rapport.
Modifiés : `src/Http/Conteneur.php` (une méthode), `src/Donnees/DepotReglages.php`,
`src/Http/Controleur/ReglagesCourrielsControleur.php`, `templates/reglages_courriels.html.twig`,
`outils/deployer-test.sh`, `outils/deployer-production.sh`, `docs/DEPLOIEMENT.md`.

## Résultats

Après la dernière modification du code, sur la base de test de cette copie, aucun test exclu (les tests des droits de
l'utilisateur d'application, exclus au rapport des lots 0 à 4, passent ici) :

```
APP_ENV=test vendor/bin/phpunit
OK (2156 tests, 18573 assertions)     Time: 05:51.839

vendor/bin/phpstan analyse --no-progress
 [OK] No errors
```

La suite de départ, avant ce lot : `OK (2145 tests, 18405 assertions)`.

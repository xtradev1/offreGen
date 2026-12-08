# Paiement de l'abonnement par Payrexx (SPEC)

Chantier ouvert le 2026-11-23, conception le 2026-12-07. Tâche Origin 469 (projet 44). Branche `payrexx-essai`.

## Problème (constaté dans le code, tête de `chantier-voix-offre`, 560e97e)

- Le seul paiement est la QR-facture (`src/Compte/FactureAbonnement.php`, `VENTE_*`) : Xavier lit son compte et clique « Marquer payé », chaque mois, pour chaque abonné.
- Un abonnement ne se renouvelle pas : à la fin de la période, le compte retombe sur le parcours d'achat (SPEC du parcours d'achat, A4).
- Aucune ligne ne parle à Payrexx, sauf la branche `payrexx-essai` (`079bcd1`) : commande d'essai et webhook qui écrit dans un journal, sans effet sur les comptes.

Demande de Xavier, 2026-12-07 : « avoir le système de paiement qui puisse fonctionner en, disons, 1 ou 2 heures de travail, parce qu'il est déjà prêt, une fois que j'ai la clé API et que mon compte est validé », « un système qui fonctionne, que je peux tester, que je peux donner à 2-3 personnes que je connais avec les cartes [d'essai] qui passent ou qui passent pas ».

## Utilisateurs

- L'artisan d'un compte gratuit qui s'abonne, puis l'abonné (son téléphone d'abord).
- Deux ou trois testeurs que Xavier choisit, sur le site de test, avec les cartes d'essai de Payrexx.
- Xavier, administrateur.

## Comment ça marche (voie A, choisie le 2026-11-23 : Payrexx porte l'abonnement)

1. L'artisan touche « S'abonner · CHF 44 » (ou 468). L'application crée l'abonnement en `attente`, demande à Payrexx une page de paiement liée à cet abonnement (référence `<préfixe>-<numéro>`), et y envoie l'artisan.
2. L'artisan paie par carte ou TWINT sur la page de Payrexx, puis revient dans Dicta.
3. Payrexx prévient Dicta par webhook signé. Seul le webhook ouvre l'accès : le retour du navigateur ne prouve rien.
4. À chaque échéance, Payrexx prélève seul. Chaque prélèvement confirmé ajoute une période payée. Un prélèvement qui échoue n'en ajoute pas.
5. L'application décide de l'accès d'après les périodes payées : la règle d'aujourd'hui (`Abonnement::etat`, quota de 20 offres par mois) ne change pas.

## Périmètre

### A. Paiement à la souscription

1. Trois régimes, choisis par le `.env` : `PAYREXX_*` présents, Payrexx ; sinon `VENTE_*`, QR-facture (inchangée) ; sinon « Réserver un appel » (inchangé). La production reste ainsi fermée tant que ses réglages n'y sont pas.
2. « S'abonner » crée l'abonnement (`attente`) et renvoie vers la page de paiement de Payrexx. Montant et rythme : ceux de `Abonnement::FORMULES`.
3. Retour dans Dicta : « Paiement en cours de confirmation » tant que le webhook n'est pas arrivé (la page se relit seule quelques secondes), puis « Abonnement ouvert ». Retour sur échec ou abandon : « Le paiement n'a pas abouti », bouton pour réessayer.
4. Webhook `transaction` confirmée avec notre référence : l'abonnement passe `paye`, la date du paiement et l'identifiant de l'abonnement Payrexx sont notés. **La dictée ne s'ouvre qu'à ce moment** (Xavier, 2026-12-07 : « il faut que la personne elle ait payé ») : pas de dictée avant paiement par Payrexx. Les 5 jours restent à la seule QR-facture.
5. Un webhook rejoué (Payrexx renvoie jusqu'à 10 fois) ne compte qu'une fois.
6. **Changement de formule** (Solo vers Équipe, ou l'inverse) : la nouvelle formule ne s'applique qu'au paiement confirmé. Paiement refusé ou abandonné : rien ne change, le compte reste sur sa formule (Xavier, 2026-12-07 : « il n'y a que quand l'abonnement il est payé qu'elle obtient l'abonnement supplémentaire »). L'ancien abonnement Payrexx n'est résilié qu'après ce paiement. La nouvelle formule court dès ce paiement, sans attendre l'échéance (Xavier, 2026-12-07 : « quand il clique, il paye. Une fois qu'il a payé, la formule elle est effective ») ; sa période et son compteur partent de ce jour. **Le premier paiement déduit les jours payés et non utilisés de l'ancienne formule** : exemple de Xavier, 60 francs pour 30 jours font 2 francs par jour ; 3 jours restants, 6 francs déduits ; Équipe à 88 coûte 82 la première fois, puis 88. Façon de faire prévue : créer l'abonnement Payrexx au montant réduit, puis, dès le webhook du premier paiement, le passer au montant plein (`modifierMontant`, déjà dans `bin/payrexx`). L'essai C5 dit si ce changement ne touche que les prélèvements suivants ; sinon, question 35 de l'appel. Le code de ce changement suit les comptes Équipe. Distinct de D-0016 : la date programmée vaut pour les prix que Xavier change lui-même, pas pour le changement de formule d'un client.
7. **Sur mesure** : un lien de la fenêtre d'abonnement ouvre un court formulaire : offres par mois (environ), utilisateurs (environ), entreprise, courriel, téléphone. Entreprise et courriel sont préremplis par le compte. « Demander une offre » envoie un courriel à Xavier et note la demande dans l'administration ; Xavier reprend contact par courriel. Aucune promesse d'appel à l'écran.

### B. Renouvellement

1. **Personne n'est bloqué sans réponse de Payrexx** (Xavier, 2026-12-07 : « il ne faut pas bloquer un client si on n'a pas de réponse de Prex. Mais il faut me le notifier »). À l'échéance, l'abonné garde l'accès tant que Payrexx n'a pas annoncé de refus.
2. Un prélèvement confirmé ouvre la période suivante à l'heure où le webhook arrive, et le compteur d'offres repart à ce moment (Xavier : « c'est quand il y a renouvellement qu'il récupère ses offres »).
3. Prélèvement refusé (transaction refusée ou abonnement `overdue`), daté par l'heure de réception du webhook : **Solo, dictée bloquée tout de suite** (Xavier : « Solo bloqué direct ») ; Équipe, bandeau « paiement refusé » tout de suite et dictée bloquée 2 jours plus tard. Ce délai ne vaut qu'au renouvellement d'un abonnement Équipe déjà payé une fois : le premier paiement, ou un changement de formule, n'ouvre rien avant d'être confirmé (A4, A6). Le délai vit à côté des prix, dans `Abonnement::FORMULES`. Payrexx retente seul ; un prélèvement réussi rouvre la dictée dès son webhook.
4. Échéance dépassée de 24 heures sans nouvelle : Dicta demande l'état de l'abonnement à Payrexx (à l'ouverture de l'application, au plus une fois par heure et par compte) et applique la réponse. Pas de réponse, ou pas de prélèvement : l'accès reste ouvert et Xavier reçoit une alerte (F). C'est lui qui tranche : un retard de Payrexx ne lui coûte que le temps de réagir à l'alerte.
5. Abonnement arrêté (`in_notice`, `cancelled`) ou abandonné par Payrexx (`failed`) : aucune attente, l'accès s'arrête à la date de fin de la période payée, puis le compte retrouve le parcours d'achat (Xavier : « si un abonnement est annulé, il faut que là on n'attend pas. C'est la date qui finit »).

### C. Côté de l'abonné

1. Réglages, Abonnement : formule, prochaine échéance, moyen de paiement tel que Payrexx le décrit, « Arrêter le renouvellement » (résiliation chez Payrexx, accès jusqu'au bout de la période payée).
2. Prélèvement en échec : une bannière « Votre dernier paiement n'est pas passé » avec le lien de Payrexx pour changer de carte.
3. Les reçus de paiement sont les courriels de Payrexx (voir R4). Dicta n'envoie pas de facture PDF pour un paiement par Payrexx.
4. **Membre d'une équipe** (pas titulaire) : il n'a pas de compte à lui, pas d'offres gratuites, ne voit ni les formules, ni les prix, ni l'écran Abonnement, et ne peut pas s'abonner. Il voit seulement l'état de la dictée : « Dictée ouverte jusqu'au 9 janvier : abonnement géré par Luc Essai », puis « Dictée fermée : abonnement géré par Luc Essai » (Xavier, 2026-12-07 : « il faut qu'il n'y ait pas accès. Sinon, ça devient trop compliqué »). Règle à reporter au chantier `comptes-equipe`.

### D. Administration

1. Bloc « Abonnement » de la fiche : moyen (Payrexx ou QR-facture), statut Payrexx, dernier prélèvement, prochain. « Marquer payé » reste réservé à la QR-facture.
2. **Reprendre la main** (Xavier : « il me faut un moyen de overrule ») :
   - sur une fiche : « Ouvrir la dictée jusqu'au … » (date choisie), qui passe avant tout blocage pour paiement, et « Fermer la dictée » pour un compte dont Payrexx ne dit rien ;
   - pour tous les comptes : « Payrexx en panne : ne bloquer personne pour paiement jusqu'au … », pour qu'une panne de Payrexx de plusieurs jours n'arrête pas la dictée de ceux qui ne peuvent plus payer (Xavier : « il faut éviter que Prex ait un problème pendant 3 jours et que mon app ne puisse plus fonctionner »).
   Chaque geste est noté au journal d'administration.

### F. Alertes à Xavier

Xavier : « dès qu'il y a un système qui ne passe pas, il faut le notifier pour voir s'il y a un problème dans l'app ». Un courriel à Xavier, et une ligne dans l'administration, pour :

1. une échéance dépassée de 24 heures sans prélèvement ni refus (B4) ;
2. un prélèvement abandonné par Payrexx (`failed`) ;
3. un appel à l'API de Payrexx en erreur (page de paiement, état d'un abonnement, résiliation) ;
4. un webhook refusé (signature fausse ou absente), d'une référence inconnue, ou que Dicta n'a pas pu enregistrer.

Au plus un courriel par sorte et par heure, qui compte les cas de l'heure : une panne ne remplit pas la boîte. Le courriel dit ce qui se passe et le geste possible (D2).

### E. Test et passage en production

1. Sur le site de test, `PAYREXX_INTERVALLE_TEST=P1D` raccourcit le rythme : un abonnement « au mois » se renouvelle chaque jour, au même montant fictif. Refusé hors du mode test.
2. Préfixe de référence par site (`PAYREXX_PREFIXE` : `test` et `dicta`). Un webhook dont la référence n'a pas le préfixe du site est noté au journal et ignoré : le test ne touche jamais un compte de production, et l'inverse.
3. `bin/payrexx` garde l'essai (A1 à C10 d'`ESSAI.md`) et gagne `resilier-essais` : résilier en bloc les abonnements de test avant de passer le compte en Live.
4. Mode simulé (`PAYREXX_MODE=simule`) : une page de paiement imitée par Dicta, deux boutons « Paiement accepté » et « Paiement refusé », qui passe par le même traitement que les vrais webhooks (même signature, même code). Il sert aux tests automatiques et au navigateur, et garde le site de test utilisable par les testeurs quand le compte Payrexx est en Live (idée de Xavier, 2026-12-07 : « en mode test, les paiements sont considérés comme confirmés par défaut »). Refusé si `APP_ENV` vaut `prod`.
5. `docs/DEPLOIEMENT.md` reçoit la liste « Ouvrir Payrexx en production » : réglages, webhook, contrôle. C'est elle qui tient en 1 à 2 heures.

## Hors périmètre

- La garantie « satisfait ou remboursé » : le remboursement se fait à la main dans Payrexx ; la date du premier paiement reste notée pour plus tard.
- Le prix de lancement des 50 premiers, les codes de réduction (Origin 641), le code du changement de formule (règle posée en A6, code avec les comptes Équipe).
- Le code du paiement en ligne de la formule Équipe : il attend les comptes à plusieurs (chantiers `comptes-equipe` et `formules-reglables`, en cours). Ce chantier en dessine les écrans (maquette, à la demande de Xavier le 2026-12-07) et pose le délai de 2 jours ; le paiement prend la formule en paramètre pour qu'Équipe s'y branche. Si ces chantiers changent `Abonnement::FORMULES` avant celui-ci, le montant suit.
- Le paiement par l'API avec un jeton enregistré (voie B, écartée le 2026-11-23).
- La QR-facture : gardée telle quelle comme régime de repli, sans changement.

## Critères de succès

1. Sur le test, en mode test de Payrexx : un compte gratuit s'abonne avec 4242 4242 4242 4242 et dicte dès que le webhook est reçu ; avec 4000 0000 0000 0002, il reste sur « Le paiement n'a pas abouti » et ne dicte pas.
2. Avec `PAYREXX_INTERVALLE_TEST=P1D`, le lendemain, une deuxième période payée existe sans aucun geste.
3. « Arrêter le renouvellement » : plus aucune période ne s'ajoute ; l'accès dure jusqu'à la fin de la période payée.
4. Un webhook mal signé, d'un autre site ou rejoué ne change rien (tests automatiques).
5. Deux ou trois testeurs font le parcours sur leur téléphone et Xavier valide (recette).
6. Le jour J, Xavier suit la liste de `DEPLOIEMENT.md` et la vente par carte est ouverte en production en 2 heures au plus.

## Contraintes

- `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md`. SQL dans `src/Donnees/`, portée par compte ; le webhook n'a pas de session : il retrouve le compte par la référence, puis passe par la `Portee` de ce compte.
- Migration additive seulement (colonnes Payrexx sur `abonnement`, table des événements reçus).
- Ne doit pas casser : la QR-facture, le quota mensuel, la dictée des comptes sans plafond, les démos, l'équipe.
- Aucun secret dans le dépôt ; la clé du test vient d'un fichier que Xavier crée lui-même.
- Écrans neufs : maquette cliquable avant le code (règle de Xavier), textes relus par `relecteur-xtradev`.

## Risques et décisions à prendre par Xavier

- **P1. Tranché le 2026-12-07** (maquette) : après le paiement, retour sur « Mes offres », bandeau d'attente puis « Abonnement ouvert » (version B ; Xavier : « une expérience plus sympa »).
- **P2. Tranché le 2026-12-07** (maquette) : prélèvement refusé, le ruban et une fenêtre du bas qui s'ouvre d'elle-même (version B).
- **P7 à P9. Tranchés le 2026-12-07** (maquette, quatrième passage) : sur mesure, changement de formule avec prorata, vue du membre validés. La maquette est l'aspect retenu.
- **P4 à P6. Tranchés le 2026-12-07** (maquette, troisième passage) : fenêtre d'abonnement et refus chez Équipe validés ; Équipe : **100 offres par mois**, 3 utilisateurs (à porter dans `Abonnement::FORMULES`). Ajouts demandés : sur mesure (A7), changement de formule payé avant d'être appliqué (A6), membre sans accès à l'abonnement (C4).
- **P3. Tranché le 2026-12-07** (maquette, second passage) : textes raccourcis validés ; fenêtre d'abonnement refaite d'après l'image de Xavier (deux cartes côte à côte, sans « au lieu de », à l'année : « CHF 468 facturés annuellement » à la place de « Résiliable à tout moment »). Mêmes écrans pour Équipe, « 20 offres par mois · 1 utilisateur » mis en avant.
- **R1. Tranché le 2026-12-07** : dictée ouverte au paiement confirmé seulement (A4).
- **R2. Tranché le 2026-12-07** : B1 à B5, D2, F. Solo bloqué au refus, Équipe 2 jours après, abonnement arrêté coupé à sa date ; sans réponse de Payrexx, personne n'est bloqué et Xavier est alerté. Non vérifié : l'heure du prélèvement de Payrexx et la forme du webhook de refus ; essais C3 et C7. Le code lit les deux signaux de refus (transaction refusée, `overdue`).
- **R3. Tranché le 2026-12-07** : on teste d'abord, puis passage en Live. Deux modes en même temps (test pour le site de test, Live pour dicta.ch) : la doc de Payrexx règle le mode sur le prestataire du compte entier, et ne dit rien d'une seconde instance (lu le 25.11 et le 07.12). À demander à l'appel (question 3). Sans seconde instance, le site de test passe en mode simulé (E4) après l'ouverture.
- **R4. Les reçus.** Payrexx envoie une confirmation à chaque prélèvement. Elle porte-t-elle ce qu'une quittance doit porter (tes coordonnées, mention TVA) ? Vérifiable au test C6. Sinon, Dicta envoie son propre reçu (travail en plus).
- **R5. Doc de Payrexx marquée « expérimentale »** pour les abonnements. Non vérifié : la forme exacte des webhooks de renouvellement, la résiliation (immédiate ou en fin de période), l'intervalle d'un jour. Le code se cale sur ce que la doc dit ; l'essai A1 à C10 le confirme ou le corrige. Prévoir 1 à 3 heures de correction après le premier essai réel.
- **R6. Les abonnements de test restés chez Payrexx** au passage en Live : la doc ne dit pas ce qu'ils deviennent. `resilier-essais` les résilie avant le passage, et le préfixe empêche qu'un webhook de test touche la production.
- **R7. Conditions générales.** Payrexx exige des règles de résiliation visibles et un lien vers les conditions d'abonnement sur le site (doc lue le 2026-11-25). Les pages juridiques sont publiées depuis le 07.12 ; leur texte sur la résiliation par carte est à relire avant l'ouverture.

# Appel au commercial de Payrexx : questions

Préparé le 23.11.2026 (tâche Origin 568). Les réponses se notent sous chaque question.

Le 25.11.2026, Claude a lu la documentation publique de Payrexx : docs.payrexx.com (marchand et développeur), developers.payrexx.com (référence de l'API, version 1.19), les conditions générales (payrexx.com/en/legal/terms-and-conditions), la page des prix et la bibliothèque `payrexx/payrexx-php` (v2.0.18). La ligne « Doc » sous chaque question dit ce que ces pages tranchent. Repère en tête de question :

- [doc] : la doc tranche, il suffit de le faire confirmer en une phrase.
- [partiel] : la doc répond en partie, la question reste à poser.
- [appel] : la doc est muette.

Les pages d'abonnement de l'API portent la mention « Experimental documentation state » : en production chez Payrexx, documentation peut-être fausse. Tout ce qui touche à l'API se vérifie donc au mode test.

## Ce que la doc ajoute à l'appel

- Les formules se paient à l'année, pour 1, 2 ou 3 ans, reconduites pour la même durée. Résiliation écrite 30 jours avant l'échéance. Droit de révocation de 14 jours après la signature.
- Remise de 30 % pour les entreprises créées il y a moins de 5 ans (page des prix). Selon les conditions générales, une remise vaut pour la première période du contrat. Voir question 31.
- Compte de versement : compte bancaire professionnel, au nom exact du titulaire, IBAN ordinaire. Refusés : QR-IBAN, IBAN personnalisés Yapeal, comptes suisses Revolut et Wise. Voir question 32.
- Conditions d'acceptation affichées dans les conditions générales : le titulaire du compte doit être inscrit comme propriétaire du domaine d'où part le paiement ; le site doit montrer les conditions générales avec les règles de résiliation, un lien visible vers les conditions d'abonnement, le nom, l'adresse, le téléphone, le courriel, les prix et les taxes. Cela touche la tâche 463 (conditions générales de Dicta) et l'enregistrement du nom de domaine.
- L'API d'abonnement compte cinq appels : créer, modifier (montant, devise, libellé, taux de TVA), lire un abonnement, lister, résilier. La résiliation existe dans la bibliothèque PHP (`$payrexx->cancel($subscription)`) et manque dans la référence de l'API. Aucun appel pour suspendre un abonnement, fixer sa date de début ou lui appliquer une remise.
- Deux pages de Payrexx se contredisent sur les relances : sept tentatives sur sept nuits selon la doc marchand, passage en « failed » au deuxième échec selon la doc des webhooks. Voir question 12.
- En mode test, un paiement TWINT est toujours « Confirmed » : un échec de prélèvement TWINT ne se simule pas.
- Le compte d'essai de 30 jours suffit pour tester, mais le mode test demande un compte déjà vérifié (KYC). La vérification se fait donc avant l'essai.

## Me présenter en 30 secondes

- XtraDev, raison individuelle, non assujettie à la TVA.
- Dicta : application web par abonnement pour les artisans, qui transforme une dictée en offre.
- Prix : CHF 44.90 par mois, ou à l'année (CHF 449 la première année, CHF 493.90 ensuite). Premier mois gratuit, sans moyen de paiement.
- Objectif : 50 à 100 abonnés fin 2027.
- Besoin : des abonnements gérés par Payrexx, payés par carte et par TWINT, branchés par l'API en PHP. Mon application écoute les webhooks et ouvre ou ferme l'accès.

## Les quatre questions qui décident

1. [partiel] Je démarre en raison individuelle et je créerai peut-être une Sàrl. Le compte et les abonnements actifs sont-ils repris par la société, ou faut-il ouvrir un nouveau compte et faire revalider chaque abonné ?
   - Doc : une raison individuelle peut ouvrir un compte (choix « Individual » à la vérification, registre du commerce facultatif). Les conditions générales (art. 12.2) interdisent de céder le contrat ou l'exploitation du compte sans accord écrit préalable de Payrexx ; si Payrexx accepte, le repreneur reprend tous les droits et obligations. Un changement de contrôle ou de nature de l'activité s'annonce par écrit sous 3 jours. Le sort des abonnements actifs et des moyens de paiement enregistrés n'est écrit nulle part. À demander : Payrexx accepte-t-il la cession à une Sàrl, et les abonnements suivent-ils sans action des abonnés ?
   - Réponse :
2. [doc] La formule Standard existe-t-elle au mois, ou seulement avec un engagement d'un an ?
   - Doc : non. « Payrexx plans are billed annually. Monthly billing and installment payments are not available. » Durées de 1, 2 ou 3 ans, reconduites pour la même durée. Passer à une formule supérieure est possible à tout moment (le montant payé est déduit) ; redescendre seulement à l'échéance.
   - Réponse :
3. [partiel] Mon site de test et mon site de production peuvent-ils tourner en même temps ? Faut-il une seconde instance, et à quel prix ?
   - Doc : le mode test est un réglage « Live / Test » du prestataire de paiement (Payrexx Pay), valable pour tout le compte. Une instance ne peut donc pas encaisser en réel et en test en même temps avec Payrexx Pay. On peut créer plusieurs clés d'API et rattacher chaque webhook à une clé, ce qui sépare les deux sites côté notifications. Rien sur une seconde instance ni sur son prix.
   - Réponse :
4. [partiel] TWINT fonctionne-t-il pour un abonnement mensuel reconduit automatiquement ? Le client doit-il valider chaque prélèvement dans son application ?
   - Doc : oui pour la reconduction. Dans Payrexx Pay, TWINT gère les paiements récurrents (abonnements) et la tokenisation ; TWINT branché comme prestataire externe ne les gère pas. Limites : CHF 0.50 à CHF 20 000 par paiement. Rien sur une validation du client à chaque prélèvement : à faire confirmer.
   - Réponse :

## Formule et contrat

5. [partiel] L'API est-elle bien absente de la formule Free ? Standard suffit-il pour créer des abonnements par l'API ?
   - Doc : la page « Plan and Billing » dit que les modules de boutique et les intégrations par l'API sont exclus de Free. La page des prix affiche « API access and gateway » dans la carte Free, sans que le texte extrait dise si la ligne est cochée ou barrée. Standard inclut « Own integrations ». À faire confirmer en une phrase.
   - Réponse :
6. [partiel] Quel préavis pour résilier ? Que deviennent les abonnements de mes clients si je résilie ?
   - Doc : résiliation écrite 30 jours avant l'échéance de la formule, sinon reconduction pour la même durée. À la fin du contrat, le marchand termine les transactions en cours et cesse d'en accepter de nouvelles (art. 7.3). Une réserve retenue reste bloquée jusqu'à son terme. Le sort des abonnements de mes clients n'est pas écrit.
   - Réponse :
7. [doc] À partir de quel volume les taux se négocient-ils ?
   - Doc : conditions individuelles à partir de EUR 100 000 de volume par mois. Dicta à 100 abonnés fait environ CHF 4 500 par mois : hors de portée. Restent la formule Premium et la remise de 30 % des jeunes entreprises (question 31).
   - Réponse :

## Compte et vérification

8. [partiel] Combien de temps dure la vérification du compte ? Un logiciel par abonnement est-il classé à risque ?
   - Doc : les demandes reçues un jour ouvrable avant 16 h sont traitées le jour même ; les questions arrivent par courriel. Le logiciel par abonnement ne figure pas dans les modèles refusés (seuls les logiciels contrefaits y sont). La classe de risque n'est pas publique ; elle fixe le délai de versement et l'éventuelle réserve (question 26).
   - Réponse :
9. [partiel] TWINT est-il disponible en mode test, y compris pour un abonnement ?
   - Doc : oui pour TWINT en mode test, toujours au statut « Confirmed ». Un échec TWINT ne se simule donc pas. Cartes de test : 4242 4242 4242 4242 (acceptée), 4000 0000 0000 0002 (refusée). Les courriels de test partent seulement vers les utilisateurs du compte ou les adresses inscrites sous Settings > Notifications > Test Transactions. Rien d'écrit sur un abonnement TWINT en mode test. À demander aussi : comment simuler l'échec d'un prélèvement mensuel sur une carte acceptée au départ ?
   - Réponse :

## Abonnements gérés par Payrexx

10. [doc] Un abonnement à l'année est-il possible ? Puis-je changer son montant au renouvellement (CHF 449, puis CHF 493.90) ?
    - Doc : oui. Intervalles quotidien, hebdomadaire, mensuel ou annuel (`P1Y`). L'appel de modification change le montant « qui sera payé au prochain intervalle » : après le premier prélèvement de CHF 449, l'application passe le montant à 49390 centimes.
    - Réponse :
11. [doc] Un changement de montant par l'API prend-il effet tout de suite ou au prochain intervalle ?
    - Doc : au prochain intervalle (`PUT /Subscription/{id}/`, champ `amount`). Documentation marquée expérimentale : à vérifier au mode test.
    - Réponse :
12. [partiel] Mon serveur reçoit-il un webhook au premier échec de prélèvement (« overdue »), puis à l'échec définitif (« failed ») ?
    - Doc : un webhook part à chaque changement de statut d'un abonnement, et le webhook d'abonnement porte les statuts `active`, `overdue`, `failed`, `cancelled` et `in_notice`. Les deux webhooks attendus existent donc. Contradiction sur les relances : sept tentatives, une par nuit pendant 7 jours, selon la doc marchand ; « failed » au deuxième échec selon la doc des webhooks. À trancher pendant l'appel : combien de tentatives, et un webhook part-il à chaque tentative ?
    - Réponse :
13. [partiel] Quels courriels partent à mon client ? En français, à mes couleurs ? Puis-je les désactiver et envoyer les miens ?
    - Doc : trois courriels d'abonnement vers le client : confirmation de paiement à chaque prélèvement, « Failed Charge » quand un prélèvement échoue, « Subscription Cancelled by Administrator ». Rien avant un renouvellement ni à l'expiration. Chaque courriel se coupe pour le client, case par case (Settings > Notifications). Le français fait partie des 13 langues. Logo, couleur d'en-tête et pied de page propres se règlent. La doc ne décrit aucun réglage du texte de ces courriels.
    - Réponse :
14. [partiel] Mon client reçoit-il un reçu ou une facture à chaque prélèvement ?
    - Doc : il reçoit une confirmation de paiement à chaque prélèvement (produit, prix, date, moyen de paiement). Rien n'en fait une facture numérotée avec mes coordonnées. À demander : ce courriel suffit-il comme quittance, ou l'application doit-elle produire sa facture ?
    - Réponse :
15. [appel] Comment offrir un mois à un abonné (parrainage) : pause, report de la date, montant à zéro ?
    - Doc : aucun appel pour suspendre un abonnement ou déplacer sa date. Reste le montant à zéro pour un intervalle, non documenté ; TWINT refuse tout paiement sous CHF 0.50.
    - Réponse :
16. [partiel] Comment appliquer une remise durable de 50 % à un abonné ?
    - Doc : les codes de remise de Payrexx servent dans les outils Pages et Terminal, et l'API d'abonnement n'a aucun paramètre de remise. La voie documentée est de changer le montant par l'API (2245 centimes au lieu de 4490). C'est déjà la solution de repli prévue en bas de page.
    - Réponse :
17. [partiel] L'espace où mon client change sa carte et résilie est-il en français et à mes couleurs ?
    - Doc : à son premier abonnement, le client reçoit un compte où il voit ses paiements, coupe la reconduction (« Stop Renewal », l'abonnement court jusqu'au bout de la période) et change de moyen de paiement. Le français est disponible. Les profils « Look & Feel » (logo, couleurs, police) s'appliquent aux pages de paiement et au Gateway ; la doc ne dit pas s'ils s'appliquent à cet espace client.
    - Réponse :
18. [doc] Un client peut-il payer son abonnement à l'année par QR-facture à travers Payrexx ?
    - Doc : en paiement unique seulement. « Purchase on Invoice » (QR-facture) et « Bill » ne gèrent pas les paiements récurrents. Chaque année, une QR-facture unique reste possible : envoyée par Payrexx, rappels automatiques, frais de 0,50 à 0,60 % selon la formule, réservée aux clients d'une banque suisse, sans remboursement possible par Payrexx. L'application devrait alors gérer elle-même l'échéance annuelle.
    - Réponse :
19. [appel] Votre documentation demande de vous contacter quand on gère les abonnements depuis sa propre application. Qu'attendez-vous de moi ?
    - Doc : la mention figure en tête des pages d'abonnement de l'API, sans autre précision.
    - Réponse :

## Litiges et remboursements

20. [doc] Les CHF 35 sont-ils dus à l'ouverture de chaque litige ? Sont-ils rendus si je gagne ?
    - Doc : oui et oui. CHF 35 par litige, prélevés à l'ouverture avec le montant contesté, rendus avec lui si la banque tranche pour le marchand. Payrexx se réserve de facturer en plus ses frais d'analyse ou de médiation (art. 9.7).
    - Réponse :
21. [partiel] Pendant un litige, tous mes versements sont-ils suspendus, ou seulement le montant contesté ? Combien de temps ?
    - Doc : tous les versements du compte sont suspendus (« We temporarily pause payouts in your account ») jusqu'à la clôture du litige. La banque décide 60 à 75 jours après le dépôt des preuves. Un seul litige peut donc bloquer tous les versements deux à trois mois. À demander : les versements reprennent-ils une fois les preuves déposées ?
    - Réponse :
22. [partiel] Quel est le délai réel pour déposer mes preuves ?
    - Doc : le délai est donné dans le courriel d'ouverture. Les conditions générales demandent les informations sous 3 jours ouvrables, sauf autre délai indiqué. La banque lit les preuves une seule fois : en anglais si possible, en PDF ou DOCX, images en TIFF.
    - Réponse :
23. [appel] Les litiges TWINT suivent-ils les mêmes règles et les mêmes frais ?
    - Doc : les pages sur les litiges parlent des cartes de crédit. Rien sur TWINT.
    - Réponse :
24. [doc] Quand je rembourse un client, vos frais de transaction me sont-ils rendus ?
    - Doc : non. Les frais du paiement d'origine sont perdus, le remboursement ne coûte rien d'autre. Il faut un solde suffisant sur le compte Payrexx (sinon un virement de CHF 200 au moins). Un remboursement TWINT partiel s'arrondit aux 5 centimes.
    - Réponse :
25. [appel] Combien de litiges voyez-vous chez vos clients qui vendent un logiciel par abonnement ?
    - Doc : rien. Pour le motif « Subscription canceled », Payrexx conseille des règles de résiliation visibles, une case de consentement à la commande, un rappel avant l'échéance et un bouton de résiliation dans l'application.
    - Réponse :

## Versements et comptabilité

26. [doc] Quel délai et quel rythme de versement pour un nouveau compte ? Une réserve est-elle retenue ?
    - Doc : pour un nouveau compte, versement chaque lundi (la page des réglages de versement dit « quotidien par défaut », autre contradiction à lever), avec un délai de 8 jours sur chaque transaction ; après 3 mois, on peut demander 3 jours et des versements quotidiens. La banque ajoute jusqu'à 3 jours. CHF 0.30 par versement. Une réserve glissante (un pourcentage de chaque transaction, bloqué 180 jours) peut s'appliquer à une jeune entreprise ; son taux dépend du risque. À demander : une réserve est-elle prévue pour mon compte, et à quel taux ?
    - Réponse :
27. [partiel] Vos frais sont-ils soumis à la TVA ? Quel relevé fournissez-vous pour ma comptabilité ?
    - Doc : les frais s'entendent hors taxes applicables (art. 9.4). Le taux de TVA appliqué par Payrexx n'est pas écrit. Relevés : rapport de chaque versement en PDF, XLSX et CSV, envoyé par courriel ; relevé annuel en PDF le 1er février (volume, frais, remboursements) ; exports de transactions.
    - Réponse :
28. [doc] Quel libellé apparaît sur le relevé bancaire de mon client ? Puis-je le choisir ?
    - Doc : oui pour la carte. Le « Statement Descriptor » se règle dans Payrexx Pay : 5 à 18 caractères, majuscules, chiffres, espaces et `- / . , # _ :`. Rien sur ce que voit un client TWINT.
    - Réponse :

## Fiabilité et support

29. [appel] Les retards de versement de juillet 2026 et la panne partielle de l'API du 2 juin 2026 : quelle cause, quels correctifs ?
    - Doc : rien.
    - Réponse :
30. [partiel] Quel engagement de disponibilité ? Quel support en français, par téléphone ?
    - Doc : aucun engagement. Les conditions générales disent que Payrexx « ne peut garantir » une disponibilité continue et peut couper le service pour maintenance, plutôt la nuit. Support par ticket 24 h sur 24, 5 jours sur 7 ; téléphone du lundi au vendredi, 9 h à 12 h et 14 h à 17 h, affiché dans la carte Premium. La langue du support n'est pas écrite. À demander : le téléphone est-il ouvert aux clients Standard ?
    - Réponse :

## Questions nées de la lecture de la doc

31. XtraDev a-t-elle droit à la remise de 30 % des jeunes entreprises, en raison individuelle ? Sur la seule première année, ou à chaque reconduction ?
    - Réponse :
32. Le compte de versement doit être un compte professionnel : un compte à mon nom, sans raison sociale, suffit-il pour une raison individuelle ?
    - Réponse :
33. La résiliation par l'API existe dans votre bibliothèque PHP et manque dans votre référence. Prend-elle effet tout de suite (« cancelled ») ? Comment mon application résilie-t-elle à la fin de la période payée, comme le fait le client avec « Stop Renewal » ?
    - Réponse :
34. Le nom de domaine de Dicta doit-il être enregistré au nom du titulaire du compte Payrexx dès l'ouverture, et de nouveau au nom de la Sàrl si je change de forme juridique ?
    - Réponse :

35. Mon client passe en cours de mois d'une formule à une autre plus chère (Solo à CHF 44 vers Équipe à CHF 88). Puis-je créer le nouvel abonnement avec un premier prélèvement réduit du reste de l'ancien (prorata), puis le montant plein ? Sinon, quelle façon de faire recommandez-vous ?

36. En mode test, une vraie carte est-elle refusée, ou acceptée sans débit ? (essai B6 d'`ESSAI.md`)

37. Puis-je avoir une seconde instance, en mode test, pour mon site de test, pendant que la première est en Live ?

## Après l'appel : ce que les réponses décident

- Question 1, « repris par la société » : je démarre en raison individuelle sans risque.
- Question 1, « nouveau compte » : soit la Sàrl est créée avant le premier abonné payant, soit chaque abonné revalide son paiement une fois, pendant un délai de grâce de 30 jours géré par l'application.
- Question 4, « validation à chaque prélèvement » : TWINT sert au paiement à l'année, la carte au paiement au mois.
- Question 2, « engagement d'un an » : CHF 228 engagés, accepté.
- Questions 15 et 16 sans solution : l'application gère elle-même le mois offert et la remise, en changeant le montant par l'API.

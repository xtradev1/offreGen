# Parcours d'achat : du compte gratuit à l'abonnement (SPEC)

Chantier ouvert le 2026-12-06. Tâche Origin 673 (projet 44). Branche `parcours-achat`.
Maquette validée : `MAQUETTE.html` de ce dossier (cadre « Version retenue », huit moments) et son moteur
`MAQUETTE-app/achat.js`, qui porte le balisage et les styles (`achat.css`) de chaque écran neuf.

## Problème (constaté dans le code, tête de `chantier-voix-offre`, 9b75b2c)

- La page `/formules` n'a aucun bouton d'achat : « Choisir Solo » est écrit dans `config/textes-onboarding.json` et
  n'est pas rendu (`templates/formules.html.twig`). Un compte gratuit au bout de ses 5 offres ne peut que demander un appel.
- Aucun état d'abonnement en base : un compte est gratuit (`artisan.offres_max`, plafond total) ou sans plafond.
- Aucun quota mensuel : Solo promet 20 offres par mois, un compte sans plafond dicte sans limite.
- Après les 5 offres, plus aucun courriel (`BienvenueGratuite` en envoie deux : création, première offre).
- Le paiement en ligne (Payrexx, Origin 469) n'existe pas ; le compte de Xavier est en cours d'ouverture.

## Utilisateurs

- L'artisan d'un compte gratuit (`CompteGratuit::est`), sur son téléphone d'abord.
- Xavier, rôle administrateur de l'équipe, dans l'administration.

## Ce que Xavier a tranché (5 et 6 décembre 2026, textes collés depuis les maquettes et messages)

Version 2 retenue, avec ses réponses levier par levier. « j'aimerais que le tunnel de vente il soit fonctionnel de
bout en bout. Et quand on arrive à la partie paiement, tant que PayRex n'est pas en place, tu mets juste une QR
facture avec mon IBAN […] le système de paiement est en cours de développement […] arrive très prochainement. »
« une fois que tu as tout push sur le test, tu me dis et je ferai le parcours. »

## Périmètre

### A. L'abonnement (socle)

1. Une table `abonnement` : compte, formule (`solo`), rythme (`mois` ou `an`), montant en centimes, numéro de
   facture, référence de paiement, date de la demande, début et fin de la période, échéance de paiement, statut
   (`attente`, `paye`, `annule`), date du paiement, qui l'a marqué. Migration additive.
2. Un compte est **abonné** s'il a un abonnement dont la période couvre aujourd'hui et qui est `paye`, ou `attente`
   avec l'échéance de paiement non dépassée. L'échéance est la demande plus 5 jours (10 jusqu'au retour de Xavier du 2026-12-06).
3. Dès la demande, l'artisan peut dicter. Passé l'échéance sans paiement marqué, la dictée se referme (même refus
   qu'au plafond gratuit, autre phrase) ; ses offres restent corrigeables et envoyables, comme aujourd'hui.
4. La période va de date à date : un mois (même règle de fin de mois que `MoisGratuit`), ou un an.
   Elle ne se renouvelle pas seule : à son terme, le compte retrouve l'état « offres gratuites faites » et le
   parcours d'achat. Payrexx portera le renouvellement.
5. Quota : 20 dictées reçues par mois d'abonnement, comptées de date à date depuis le début de la période (même
   compte que le plafond gratuit, `DepotEnregistrements::recus`, borné par une date). Au quota, la dictée est refusée
   avec la date à laquelle le compteur repart.
6. Un seul abonnement ouvert par compte : une seconde demande pendant qu'un abonnement court ramène à sa facture.
7. La date du premier paiement d'un compte se lit dans cette table (garantie de 30 jours, plus tard prix de lancement).
   Aucun remboursement automatique.

### B. Le paiement provisoire : la QR-facture

1. Le créancier vient du `.env` : `VENTE_IBAN`, `VENTE_CREANCIER`, `VENTE_RUE`, `VENTE_NPA`, `VENTE_LOCALITE`.
   Aucun IBAN ni adresse dans le dépôt ; les tests prennent un IBAN d'exemple.
   Sans `VENTE_IBAN`, aucun bouton « S'abonner » ne crée d'abonnement : la fenêtre d'abonnement dit que le paiement
   arrive très prochainement et propose « Réserver un appel » (`/demander-un-appel`). La production reste ainsi
   fermée tant que Xavier n'a pas rempli ces réglages.
2. La section de paiement réutilise `QrFacture::reference` et `QrFacture::section` (créancier : XtraDev ; débiteur :
   l'entreprise du compte, omise si son adresse ne passe pas la norme). Aucun second moteur de QR.
3. Numéro de facture : `DICTA-AAAA-NNNN`, suite continue.
4. La facture existe en deux formes : dans l'écran (montant, échéance, code QR, compte, référence, à recopier ou à
   scanner) et en PDF A4 (en-tête XtraDev, une ligne « Dicta Solo, du … au … », total, mention « TVA : non
   assujettie », section de paiement), par le moteur de PDF existant (`DocumentPdf`).
5. Deux courriels partent à la demande : la facture à l'artisan (PDF joint, `Courriel::envoyerAvecPiece`), et un avis
   à Xavier (même destinataire que le formulaire de contact du site).
6. L'artisan peut annuler tant que la facture n'est pas payée : statut `annule`, la dictée se referme.

### C. Le parcours dans l'application (compte gratuit)

Balisage et styles : ceux de la maquette (`achat.js`, version `retm`).

1. **Ruban** : « Plus que N offres gratuites » avec une jauge de cinq points ; « Dernière offre gratuite » à 1 ;
   « Vos 5 offres gratuites sont faites » à 0 ; couleur d'alerte à 2 et moins ; bouton « S'abonner ».
2. **Carte en haut de « Mes offres »**, dès la première offre, tant que le compte n'est pas abonné : « CHF 4’310
   chiffrés en 2 offres », « 6 minutes de dictée. », bouton « Continuer avec Solo · dès CHF 39 par mois ».
   Montants : totaux des offres du compte tels que la liste les montre ; minutes : somme de
   `enregistrement.duree_ms`, arrondie à la minute, 1 au moins.
3. **Fenêtre après l'offre**, à la première ouverture de la 3e et de la 4e offre : « Offre prête en N minutes »,
   « Il vous reste N offres gratuites. », « S'abonner · dès CHF 39 par mois », « Continuer ». Une seule fois par offre
   (même mécanisme que `fin_gratuite_vue_le`).
4. **Fenêtre de la dernière offre gratuite** (existante) : bouton principal « S'abonner à Solo », puis
   « 30 jours satisfait ou remboursé. », « Voir les formules », et « Plus tard » en lien.
5. **Micro au cadenas** dans la barre du bas quand la dictée est fermée (offres gratuites faites, facture en retard,
   abonnement terminé), avec la bulle « S'abonner pour dicter » ; il ouvre la fenêtre d'abonnement.
6. **Fenêtre d'abonnement** (s'ouvre en feuille, tient aussi en page) : Solo, deux cartes « Au mois » (présélectionnée)
   et « À l'année », bouton « S'abonner · CHF 44 » ou « S'abonner · CHF 468 », la phrase du paiement, la garantie,
   le lien « Équipe ou sur mesure » vers `/formules`.
7. **Page des formules** : bascule « Au mois » / « À l'année », bouton « Choisir Solo » sous le prix (ouvre la fenêtre
   d'abonnement), garantie sous les cartes. Équipe et Sur mesure gardent « Réserver un appel ».
8. **Écran de la facture** après « S'abonner », et rubrique « Abonnement » dans les réglages.
9. **Abonné** : plus de ruban ni de carte ; le micro dicte. L'écran de la facture (« Votre abonnement est ouvert »)
   tient lieu de confirmation : la phrase de la maquette en haut de la liste n'est pas reprise.

### D. Les rappels (compte gratuit non abonné)

1. Quatre courriels, signés comme `BienvenueGratuite` : à la 4e offre ; à la 5e ; 2 jours après la 5e ; 7 jours après.
   Textes en fin de document. Chaque envoi est noté par compte : jamais deux fois le même.
2. Ils s'arrêtent dès qu'un abonnement existe (`attente` ou `paye`) ou que l'artisan les coupe.
3. Un quatrième interrupteur dans Réglages, Courriels : « Rappels de fin d'offres gratuites ». Le pied existant
   (« Pour ne plus recevoir ce courriel : Réglages, puis Courriels. ») sert de lien de sortie.
4. Envoi par une commande planifiée toutes les 10 minutes, comme `bin/rappeler-demos` ; sa ligne s'ajoute aux deux
   scripts de déploiement.
5. Un compte sans mot de passe créé (`acces_en_attente`) ne reçoit pas ces rappels.

### E. L'administration

1. Filtre « Offres gratuites faites » dans Clients : comptes gratuits au plafond, non abonnés, le plus récent
   d'abord ; par compte le métier, « 5 offres sur 5, la dernière le … », « Il y a N jours · CHF … chiffrés », le
   téléphone de l'entreprise s'il est saisi (lien `tel:`, visible du seul administrateur), sinon le courriel ;
   « Fiche » ; « Vu », qui retire le compte du filtre.
2. Un courriel à Xavier le jour de la 5e offre d'un compte gratuit, sans le téléphone.
3. Filtre « Paiements à vérifier » : abonnements en `attente`. Sur la fiche du compte, un bloc « Abonnement » :
   formule, période, facture, statut, et pour l'administrateur seul « Marquer payé » et « Annuler ».
   « Marquer payé » envoie à l'artisan le courriel « Paiement reçu, merci ».
4. Rien n'est écrit à l'artisan sur un appel (règle de Xavier du 2026-12-05).

## Hors périmètre

- Payrexx, la carte, TWINT, le renouvellement automatique (Origin 469).
- La formule Équipe à plusieurs utilisateurs : un compte client n'a qu'une personne. Équipe reste sur appel.
- La suppression d'un compte gratuit après 6 mois sans connexion et son courriel (validés par Xavier le 2026-12-06) :
  lot à part, après la recette de ce parcours.
- Le remboursement sous garantie, le changement de formule, la résiliation en cours de période : par courriel à Xavier.
- La mesure du tunnel (Origin 464). Les pages juridiques (autre chantier).
- La production : rien n'y part sans l'accord de Xavier, et sans `VENTE_IBAN` le parcours y reste fermé.

## Critères de succès

1. Sur le site de test, un compte gratuit va de sa 3e offre à l'écran de la facture sans quitter l'application, et
   dicte une 6e offre aussitôt après « S'abonner ».
2. La facture en PDF porte l'IBAN du `.env`, le bon montant, une référence, et son code QR est accepté par le
   validateur de la bibliothèque (`sprain/swiss-qr-bill`).
3. Dans l'administration, l'abonnement paraît sous « Paiements à vérifier » ; « Marquer payé » le passe à `paye`.
4. Les quatre rappels partent chacun une fois, s'arrêtent à l'abonnement et quand l'interrupteur est coupé.
5. Un compte A n'atteint ni la facture ni l'abonnement d'un compte B (un cas par route dans `IsolationRoutesTest`).
6. Suite complète et analyse statique vertes.

## Contraintes

- `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md`. SQL dans `src/Donnees/` seulement, portée par compte.
- Droits refusés par défaut : chaque route neuve déclare son droit ; CSRF sur chaque écriture.
- Textes des écrans de l'artisan dans `config/textes-onboarding.json` quand l'écran y prend déjà les siens.
- Tailles de toucher : 64 px l'action principale, 56 px les autres boutons, 48 px toute autre cible.
- Filet d'une carte : bordure entière ou aucune. Aucun tiret long. Typographie française.
- Un changement de logique vient avec un test qui échoue avant et passe après.
- Ce qui ne doit pas bouger : les comptes sans plafond, les démos, le mois gratuit, l'équipe.

## Risques

- Activation avant paiement : un artisan peut dicter 5 jours sans payer. Accepté, borné par l'échéance et l'avis à Xavier.
- Rapprochement à la main : Xavier lit son compte postal et marque « payé ».
- Un abonnement au mois se reprend à la main chaque mois tant que Payrexx n'est pas là.
- Le nom du titulaire du compte (`VENTE_CREANCIER`) doit être celui que la banque attend : à confirmer par Xavier.
- Conditions générales non publiées : vendre en production les attend.

## Textes (relus par `relecteur-xtradev`, verdict « Prêt »)

Typographie : espace insécable devant `: ; ! ?` et dans les guillemets.

### Déjà relus les 5 et 6 décembre

| Où | Texte |
|---|---|
| Ruban | Plus que {n} offres gratuites · Dernière offre gratuite · Vos 5 offres gratuites sont faites · bouton : S'abonner |
| Carte | {CHF} chiffrés en {n} offres (au singulier : en 1 offre) · {m} minutes de dictée. · Continuer avec Solo · dès CHF 39 par mois |
| Fenêtre après l'offre | Offre prête en {m} minutes · Il vous reste {n} offres gratuites. · S'abonner · dès CHF 39 par mois · Continuer |
| Dernière offre gratuite | S'abonner à Solo · 30 jours satisfait ou remboursé. · Voir les formules · Plus tard |
| Micro fermé | S'abonner pour dicter |
| Fenêtre d'abonnement | Dicta Solo · 20 offres par mois, 1 utilisateur. · Au mois : CHF 44 par mois, au lieu de CHF 55, sans engagement · À l'année : CHF 39 par mois, CHF 468 facturés annuellement · 30 jours satisfait ou remboursé. Au mois, sans engagement. · Équipe ou sur mesure |
| Formules | Au mois / À l'année · CHF 468 facturés annuellement. · 30 jours satisfait ou remboursé après votre premier abonnement. |
| Abonné | Vous êtes abonné à Dicta Solo. 20 offres par mois. |

Courriels de rappel (bouton entre crochets) :

1. À la 4e offre. Objet : « Il vous reste 1 offre gratuite ». Texte : « Vous avez dicté 4 offres. La cinquième est
   encore gratuite. Ensuite, la dictée passe par un abonnement : Solo, CHF 44 par mois, sans engagement. » [Voir les formules]
2. À la 5e offre. Objet : « Vos 5 offres gratuites sont faites ». Texte : « Elles restent dans votre compte : vous
   pouvez les corriger et les envoyer. Pour dicter la suivante, choisissez votre formule. Solo coûte CHF 44 par mois,
   sans engagement. » [S'abonner à Solo]
3. Deux jours après. Objet : « {CHF} chiffrés en {m} minutes ». Texte : « C'est ce que vos 5 offres gratuites ont
   donné. Pour dicter la suivante : Solo, CHF 44 par mois, sans engagement. Si Dicta ne vous convient pas dans les
   30 jours, je vous rembourse. » [S'abonner à Solo]
4. Sept jours après. Objet : « Et votre prochaine offre ? ». Texte : « Vos 5 offres sont toujours dans votre compte.
   C'est mon dernier message à ce sujet. Pour dicter la suivante : Solo, CHF 44 par mois, sans engagement, satisfait
   ou remboursé 30 jours. » [S'abonner à Solo]

Les boutons des rappels mènent à la fenêtre d'abonnement, après la connexion si besoin.

### Lot du 6 décembre : QR-facture

Montants et dates suivent la formule : `{montant}` vaut CHF 44 au mois et CHF 468 à l'année ; `{echeance}` est la
demande plus 5 jours ; `{fin}` la fin de la période. Dates en clair (« 16 décembre »).

| Où | Texte |
|---|---|
| Fenêtre d'abonnement, bouton | S'abonner · CHF 44 (au mois) · S'abonner · CHF 468 (à l'année) |
| Fenêtre d'abonnement, sous le bouton | Vous recevez une QR-facture, à payer dans les 5 jours. Le paiement par carte et par TWINT arrive très prochainement. |
| Fenêtre d'abonnement sans `VENTE_IBAN` (non relu, à relire avant la production) | Le paiement en ligne arrive très prochainement. Pour vous abonner dès aujourd'hui, réservez un appel. · bouton : Réserver un appel |
| Écran de la facture, titre | Votre abonnement est ouvert |
| Sous le titre | Vous pouvez dicter dès maintenant : 20 offres par mois. |
| Au-dessus de la QR-facture | Votre QR-facture, à payer d'ici le {echeance} |
| Sous la QR-facture | Le paiement par carte et par TWINT arrive très prochainement. En attendant, réglez cette facture depuis votre banque en ligne. |
| Bouton | Télécharger la facture (PDF) |
| Ligne | La facture est aussi partie à votre adresse, {courriel}. |
| Bouton principal | Dicter une offre |
| Lien | Annuler cet abonnement |
| Confirmation de l'annulation | Annuler votre abonnement ? · La facture est annulée et la dictée se referme. Vos offres restent dans votre compte. · boutons : Annuler l'abonnement / Le garder |
| Courriel de la facture | Objet : Votre facture Dicta Solo · Titre : Votre abonnement Dicta Solo est ouvert. · Texte : Vous pouvez dicter dès maintenant : 20 offres par mois. La QR-facture de {montant} est jointe, à payer d'ici le {echeance}. · au premier abonnement du compte seulement : Si Dicta ne vous convient pas dans les 30 jours, je vous rembourse. · bouton : Ouvrir Dicta |
| Ruban, facture en retard | Paiement en attente · dictée fermée · bouton : Voir la facture |
| Refus de la dictée, facture en retard | Le paiement de votre facture du {demande} n'est pas encore arrivé. La dictée reprend dès sa réception. |
| Refus de la dictée au quota, abonnement au mois | Vous avez dicté vos 20 offres de ce mois. Votre abonnement se termine le {fin}. |
| Refus de la dictée au quota, abonnement à l'année | Vous avez dicté vos 20 offres de ce mois. Le compteur repart le {date}. |
| Ruban, abonnement terminé | Abonnement terminé le {fin} · bouton : Reprendre un abonnement |
| Courriel « payé » | Objet : Paiement reçu, merci · Texte : Votre paiement de {montant} est arrivé. Votre abonnement Dicta Solo court jusqu'au {fin}. |
| Réglages, rubrique | Abonnement |
| État | Dicta Solo, au mois, jusqu'au {fin} (à l'année : Dicta Solo, à l'année, jusqu'au {fin}) |
| Compteur | {n} offres dictées sur 20 jusqu'au {date} |
| Paiement | Facture du {demande} : payée · Facture du {demande} : à payer d'ici le {echeance} |
| Sans abonnement | Vous avez utilisé vos 5 offres gratuites. · bouton : S'abonner |
| Remboursement | Pour demander un remboursement, écrivez-moi : {adresse}. |

Les textes de l'administration (filtres, « Marquer payé », avis à Xavier) sont internes : libres, courts, en français.

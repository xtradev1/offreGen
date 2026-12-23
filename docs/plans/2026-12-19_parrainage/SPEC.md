# SPEC : le code de parrainage

Version du 2026-12-21, après le gate d'intention (D-0526 à D-0529) et le gate visuel (D-0536 à D-0539). Existant lu dans `origin/main` (f3aa82f). Décisions sources : D-0506 et D-0526 à D-0529 (parrainage), D-0505, D-0518 et D-0525 (statut de commercial), D-0294 (prime du commercial), D-0338 et D-0340 (codes de promotion), D-0295 et D-0308 (prix), D-0431 (garantie de 30 jours).

Ce chantier code le parrainage (sections 3 à 5). Le statut de commercial (section 6) se code dans le chat « feuille-commercial » (D-0539) : la section 6 lui sert de passage de relais. Ce qui reste à confirmer est en section 11.

## 1. Problème

- Un client content n'a aucun moyen d'amener un confrère et n'y gagne rien. Rien n'est codé : `git grep -i -E "parrain|filleul"` sur `src`, `templates` et `migrations` de f3aa82f ne rend aucune ligne.
- Dicta connaît trois origines d'un compte : le commercial qui l'a amené (`artisan.apporte_par`), l'affiche à code QR, le code de promotion. Le confrère qui recommande manque.
- Un client qui recommande beaucoup reste invisible : aucun écran ne compte ses recommandations (D-0505).
- Un client devenu commercial continue de payer. `Equipe::inviter` donne déjà le rôle de commercial à un compte existant, et laisse son abonnement se prélever. Le « compte offert » de D-0505 manque.

## 2. Utilisateurs

| Qui | Ce qu'il fait | Ses droits |
|---|---|---|
| Le filleul | saisit le code d'un confrère ou d'un commercial au moment de s'abonner | un compte qui n'a jamais payé d'abonnement |
| Le parrain | donne son code ou son lien, suit ses filleuls | tout titulaire d'un compte, abonné ou gratuit ; il voit le nom de l'entreprise de ses filleuls et l'état de son avantage, rien d'autre |
| L'administrateur (Xavier) | cherche les parrains, reçoit les alertes, arrête un code, pose le statut de commercial | seul à voir les montants et à toucher à ces réglages |
| Le commercial | son code note qu'il a amené le compte | sa prime (D-0294) ; son client a l'avantage du filleul (D-0528) |
| Le modérateur | rien de neuf | toujours sans l'argent |

## 3. Règles du parrainage

Chaque règle porte sa source : une décision du registre, ou « proposition » quand elle vient de Claude et que Xavier ne l'a pas relevée.

| N° | Règle | Source |
|---|---|---|
| P1 | Chaque compte a un code, créé avec le compte, comptes existants compris. Six caractères, sans lettres qui se confondent (O et 0, I et 1), faciles à dire au téléphone. Un lien porte le même code. | séance du 18.12 ; D-0525 (« accessible à tous ») ; D-0223 |
| P2 | Le filleul est un compte qui n'a jamais payé d'abonnement. Un seul parrain par compte, pour toujours. Son propre code est refusé, comme un code inconnu : « Code non valable. » (D-0537) | proposition : sans cette règle, deux abonnés échangent leurs codes et Dicta perd 39 francs sans gagner un client |
| P3 | Le filleul saisit le code dans la fenêtre d'abonnement. Le champ qui existe déjà devient toujours visible, libellé « Code de parrainage ou de réduction ». Un seul code par abonnement : parrainage ou promotion, le client voit le prix avant de payer. Un code arrivé par un lien est retenu sur le compte et déjà rempli au moment de s'abonner. | D-0536 ; l'abonnement ne porte qu'une réduction à la fois dans le code actuel |
| P4 | Avantage du filleul au mois : son premier prélèvement à moitié prix. À l'année : un mois offert, déduit de la première année. | D-0506 ; D-0527 |
| P5 | Avantage du parrain : acquis quand le filleul a vraiment payé, c'est-à-dire son deuxième mois. Filleul à l'année : acquis 30 jours après son paiement. Un filleul remboursé ou parti avant ne donne rien. | D-0526, D-0538 |
| P6 | Parrain au mois : un mois à moitié prix par filleul, posé sur son prochain prélèvement au prix normal. Un seul avantage par prélèvement : les suivants attendent leur tour. Parrain à l'année : un mois offert par filleul, déduit du prochain prélèvement annuel, jusqu'à la moitié de ce prélèvement (six mois) ; le reste passe à l'année suivante. | D-0506 ; D-0527, D-0538 ; proposition pour la file et le plafond |
| P7 | Chacun reçoit l'avantage de son propre abonnement, au prix qu'il paie le jour du prélèvement. | proposition |
| P8 | Un parrain sans abonnement garde ses mois acquis : ils se posent quand il s'abonne. | proposition |
| P9 | Un mois acquis reste acquis tant que le compte existe. XtraDev peut arrêter le parrainage pour les nouveaux filleuls (conditions générales). | proposition, fiche « Textes juridiques au minimum » |
| P10 | Une seule origine par compte, la première posée : un parrain ou un commercial. | proposition |
| P11 | Le code d'un commercial note qu'il a amené le compte, pour sa prime. Le commercial ne reçoit aucun mois à moitié prix. Celui qui saisit ce code a l'avantage du filleul. Un compte créé par le commercial dans la console reçoit le même avantage au moment de s'abonner. | D-0528, qui remplace D-0304 sur ce point ; D-0538 |
| P12 | Le parrain voit, pour chaque filleul : le nom de l'entreprise et un état (« en attente », « acquis », « sans suite »). Le filleul lit, sous le champ : « X verra que vous avez utilisé son code. » | proposition |
| P13 | Codes faux en série : frein par compte et par adresse IP. L'administrateur peut arrêter le code d'un compte. | proposition ; `symfony/rate-limiter` est déjà dans la pile (`CODING_RULES.md`) |
| P14 | Parrain et filleul qui paient avec le même moyen (même marque, mêmes quatre derniers chiffres) : marque « à regarder » dans le suivi, sans refus. | proposition : Dicta ne garde que la marque et quatre chiffres, trop peu pour refuser sans se tromper |

Courriels : le filleul reçoit sa facture avec le prix normal et la réduction (la facture d'abonnement sait déjà le faire pour un code de promotion). Le parrain reçoit un courriel le jour où son mois est acquis : c'est le moment où le parrainage se voit.

## 4. Tableau chiffré

Montants calculés avec `CodePromo::reduit` et `Abonnement::FORMULES` de f3aa82f (sorties dans `ETAT.md`, Preuves). Arrondi à 5 centimes en faveur du client (D-0338). Francs, taxes comprises.

### 4.1 Ce que vaut un parrainage, par abonnement

| Abonnement | Prix normal | Prix avec l'avantage | Avantage |
|---|---|---|---|
| Solo au mois, lancement | 39.00 | 19.50 | 19.50 (la moitié du mois) |
| Solo à l'année, lancement | 420.00 | 385.00 | 35.00 (un mois) |
| Équipe au mois, lancement | 79.00 | 39.50 | 39.50 |
| Équipe à l'année, lancement | 852.00 | 781.00 | 71.00 |
| Solo au mois, plein tarif | 49.00 | 24.50 | 24.50 |
| Solo à l'année, plein tarif | 528.00 | 484.00 | 44.00 |
| Équipe au mois, plein tarif | 99.00 | 49.50 | 49.50 |
| Équipe à l'année, plein tarif | 1068.00 | 979.00 | 89.00 |

Les prix pleins à l'année viennent de D-0308 : le code ne les porte pas encore.

### 4.2 Chaque cas

Solo au mois au prix de lancement, sauf mention. « Dicta renonce à » : la somme des avantages, prime comprise au cas 15.

| N° | Cas | Le filleul paie | Le parrain paie | Dicta renonce à |
|---|---|---|---|---|
| 1 | Cas simple : parrain et filleul en Solo au mois | 19.50, puis 39.00 | 19.50 au prélèvement qui suit le deuxième paiement du filleul, puis 39.00 | 39.00 |
| 2 | Le filleul arrête avant son deuxième paiement | 19.50 | 39.00, aucun avantage | 19.50 |
| 3 | Le filleul fait valoir la garantie de 30 jours | 0.00 (19.50 remboursés) | 39.00, aucun avantage | 0.00 |
| 4 | Filleul en Solo à l'année | 385.00 la première année, puis 420.00 | 19.50, 30 jours après le paiement du filleul | 54.50 |
| 5 | Parrain en Solo à l'année | 19.50, puis 39.00 | 385.00 à son prochain prélèvement annuel | 54.50 |
| 6 | Filleul en Équipe, parrain en Solo | 39.50, puis 79.00 | 19.50 | 59.00 |
| 7 | Filleul en Solo, parrain en Équipe | 19.50, puis 39.00 | 39.50 | 59.00 |
| 8 | Trois filleuls confirmés le même mois | 19.50 chacun | 19.50 trois mois de suite | 117.00 |
| 9 | Douze filleuls en un an | 19.50 chacun | 234.00 sur l'année au lieu de 468.00 | 468.00 |
| 10 | Parrain en Solo à l'année avec 14 filleuls | 19.50 chacun | 210.00 au prochain prélèvement annuel (six mois offerts, la moitié de 420.00) ; 8 mois reportés aux années suivantes | 763.00 |
| 11 | Parrain sans abonnement | 19.50, puis 39.00 | 19.50 pour son premier mois, le jour où il s'abonne | 39.00 |
| 12 | Parrain qui est lui-même filleul, avec un mois acquis | selon son cas | premier mois 19.50 (filleul), deuxième mois 19.50 (parrain), puis 39.00 | selon les cas |
| 13 | Parrain avec un code de promotion en cours (20 % pendant 3 mois) | selon son cas | 31.20 trois fois, puis 19.50, puis 39.00 | 19.50 pour ce parrainage |
| 14 | Filleul qui a aussi un code de promotion | un seul code : celui qu'il saisit | selon le code saisi | un seul avantage |
| 15 | Code d'un commercial | 19.50, puis 39.00 | sans objet : le commercial reçoit sa prime de 50.00 après le deuxième paiement (D-0294) | 69.50 |
| 16 | Prélèvement du parrain refusé | sans effet | le mois acquis reste posé sur cette échéance, consommé au paiement | inchangé |
| 17 | Après le lancement, Solo à 49.00 | 24.50, puis 49.00 | 24.50 | 49.00 |

### 4.3 Se parrainer soi-même

A est le tricheur, B son second compte en Solo au mois. Avec la règle P5, B paie 58.50 avant que A reçoive quoi que ce soit.

| Cas | B paie | A économise | Bilan du tricheur |
|---|---|---|---|
| A en Solo au mois | 58.50 | 19.50 | -39.00 |
| A en Équipe au mois, plein tarif | 58.50 | 49.50 | -9.00 |
| A en Solo à l'année | 58.50 | 35.00 | -23.50 |
| A en Équipe à l'année, lancement | 58.50 | 71.00 | +12.50 |
| A en Équipe à l'année, plein tarif | 58.50 | 89.00 | +30.50 |
| B fait valoir la garantie | 0.00 | 0.00 | 0.00 |
| Un commercial et son faux client | 58.50 | prime de 50.00 | -8.50 |

Le mois entier à l'année (D-0527) ouvre une brèche pour un parrain en Équipe à l'année : chaque faux filleul lui rapporte 12.50, puis 30.50 au plein tarif. Le plafond de P6 la borne à six mois par an : 75.00 de gain au prix de lancement, contre six faux comptes et 351.00 avancés. Xavier l'accepte (D-0538) ; la marque « à regarder » (P14) la montre. Une lecture reste à confirmer (section 11).

### 4.4 Ce que coûte un filleul à Dicta

- Un filleul Solo au mois qui reste, amené par un client : 39.00 francs, une fois. C'est un mois d'abonnement.
- Écart avec la prime seule d'un commercial (50.00, D-0294) : 11.00 francs de moins, soit 22 % de moins.
- Le même filleul amené par le code d'un commercial : 69.50, soit 19.50 de plus qu'avant D-0528 (39 % de plus).
- Un côté à l'année : 54.50.
- Un filleul qui part après un mois coûte 19.50. Un filleul remboursé coûte 0.00.
- Frais de Payrexx non comptés : Claude ne les connaît pas.

## 5. Suivi des parrains (D-0505, D-0529)

- Une recommandation comptée est un filleul confirmé : il a payé son deuxième mois, ou passé 30 jours à l'année.
- Liste « Parrains » dans l'administration, pour l'administrateur seul. Par parrain : son code, ses filleuls inscrits, confirmés, sans suite, ses mois à venir et déjà pris, le total en francs que Dicta lui a laissé, la marque « à regarder » (P14). Triée par filleuls confirmés.
- Recherche : un filtre par paliers (« Tous », « 5 et plus », « 10 et plus »), validé sur la maquette (D-0536). Aucune alerte à 5.
- Alertes : une ligne dans le récapitulatif du matin (`RecapitulatifAdmin`, D-0084) quand un parrain atteint 10, 25, 50, puis 100 filleuls confirmés (D-0539). Une seule fois par palier. Texte proposé : « X a 10 filleuls payants. »
- Dicta n'écrit rien au client à ces paliers. Xavier lui propose lui-même le statut de commercial, s'il le souhaite : cinq ou six filleuls ne suffisent pas (D-0529), cinq clients apportés sont un minimum requis (D-0525).
- Depuis la ligne d'un parrain : arrêter son code, ouvrir sa fiche.

## 6. Statut de commercial (D-0505, D-0518, D-0525)

Les décisions D-0518 et D-0525 viennent du chat « feuille-commercial ». Cette section les applique ; elle n'ajoute que ce qui touche au parrainage.

Ce qui existe : `Equipe::inviter`, avec l'adresse d'un compte existant, lui donne le rôle de commercial sans changer son mot de passe, relance ses sessions (`version_session`) et l'écrit au journal. L'abonnement continue.

| N° | Règle | Source |
|---|---|---|
| C1 | Commercial est un statut posé sur un compte normal. Il ouvre certaines fonctions, dont la console. Xavier le donne, jamais Dicta : cinq clients apportés sont un minimum requis, pas un droit. | D-0518, D-0525 |
| C2 | Un compte peut s'ouvrir directement avec ce statut. | D-0518 |
| C3 | Un client payant qui devient commercial n'est pas remboursé. Son compte est offert tant qu'il a le statut. Lecture de Claude : son renouvellement s'arrête, la période payée court jusqu'à son terme. | D-0525 ; lecture à confirmer |
| C4 | Statut retiré : la personne garde son compte, retrouve 5 offres comme un compte gratuit, et paie comme un client standard si elle s'abonne. Les comptes qu'elle suivait passent à Xavier (comportement actuel). | D-0518, D-0525 |
| C5 | Ses filleuls d'avant restent des filleuls. Ils restent hors de « Mes clients » : un filleul a donné un code à un confrère, sa fiche lui reste fermée. Dans la console, le commercial voit seulement les comptes qu'il amène à partir du statut. | proposition, isolation des données |
| C6 | À partir du statut, son code suit la règle du commercial (P11) : avantage pour le filleul, prime pour lui. Ses mois déjà acquis attendent le jour où il paiera de nouveau. | D-0528 |
| C7 | Pistes de Xavier, à trancher : compte offert tant que la personne a apporté 5 clients sur les 12 derniers mois ; 100 offres par mois à partir de 10. Dicta l'aide avec une liste : depuis quand, comptes amenés sur 12 mois. | D-0525 |

Mécanique proposée : le compte offert passe par le statut (les offres données à un membre de l'équipe, qui existent), sans prélèvement à 0.00. Le lot devient plus petit que dans la première version de cette SPEC.

Sécurité : depuis D-0504, un commercial entre dans la console avec son seul mot de passe. Un client promu y entre avec le mot de passe qu'il avait choisi comme client. Le risque est celui que D-0504 a déjà accepté pour tout commercial ; la portée reste la sienne (les comptes qu'il amène). La revue de sécurité du lot vérifie trois choses : un commercial promu ne lit aucun de ses filleuls, le retrait du statut coupe la console à la requête suivante, et seul l'administrateur pose ou retire le statut.

Un chantier, un chat : ce lot se code dans le chat « feuille-commercial » (D-0539). Les règles C5 et C6 touchent au parrainage : ce chantier les lui transmet.

## 7. Les quatre piliers (D-0107)

| Pilier | Réponse |
|---|---|
| Temps | Aucun gain de temps pour l'artisan. Le parrainage sert la vente. |
| Rentabilité | Pour l'artisan : 19.50 francs par confrère amené. Pour Dicta : un client acquis pour 39.00 francs, payés seulement s'il reste. |
| Simplicité | Une phrase pour le client : « Donnez votre code à un confrère : son premier mois est à moitié prix, et le vôtre aussi dès qu'il continue. » Les cas de l'année et de la file d'attente restent dans le calcul. |
| Confiance | Tout se calcule dans Dicta, en Suisse, sans prestataire nouveau. Chaque ligne du tableau 4.2 a son test à l'horloge. |

## 8. Périmètre

Lot 1, le parrainage :
- un code et un lien par compte, dans une rubrique « Parrainage » des réglages (D-0536) ;
- le champ du code toujours visible dans la fenêtre d'abonnement, avec le prix montré avant le paiement ;
- les règles P1 à P14 et les montants du tableau 4.1 ;
- la facture du mois réduit et le courriel du mois acquis ;
- la liste « Parrains », son filtre, les alertes à 10, 25, 50 et 100 ;
- l'arrêt d'un code par l'administrateur ;
- le code d'un commercial et le compte créé par un commercial : apport noté, avantage du filleul (P11) ;
- la clause des conditions générales, par le circuit des pages juridiques (nouvelle version et diff).

Le statut de commercial (règles C1 à C7) sort de ce chantier : chat « feuille-commercial » (D-0539).

## 9. Hors périmètre

- Le calcul et le versement des primes des commerciaux : ils restent manuels, à la fin du mois (D-0302).
- La prime de celui qui forme un commercial (D-0510, Origin 769) : elle se branchera sur la même notion d'origine.
- Les avantages et périodes offertes de la fiche d'un compte (D-0220 à D-0222).
- Les abonnements payés par QR-facture : le parrainage vaut pour les abonnements prélevés par Payrexx.
- Le code d'une personne invitée dans une Équipe : seul le titulaire a un code.
- Paliers de récompense, classements, cadeaux, parrainage à plusieurs niveaux, boutons de partage vers les réseaux sociaux.
- Une date de fin pour les mois acquis.

## 10. Critères de succès

- Chaque ligne des tableaux 4.1, 4.2 et 4.3 a un test à l'horloge, au centime.
- Sur le site de test (instance Payrexx de test, D-0451), par l'interface : un filleul s'abonne avec un code et paie 19.50 ; son deuxième prélèvement passe à 39.00 ; le prélèvement suivant du parrain passe à 19.50 ; les deux factures montrent la réduction.
- Un code inconnu et le propre code du compte sont refusés par « Code non valable. »
- Le code d'un commercial donne 19.50 au filleul et aucun mois au commercial ; le compte porte ce commercial comme origine.
- Le parrain atteint, route par route, le nom et l'état de ses filleuls, et rien d'autre.
- Dix codes faux de suite ferment la saisie pour un temps.
- Le filtre « au moins 5 filleuls » rend les bons parrains ; le dixième filleul confirmé écrit une ligne dans le récapitulatif, une seule fois.
- PHPStan et la suite PHPUnit verts, sortie collée dans `ETAT.md`.

## 11. Réponses de Xavier et restes à confirmer

Tranché les 19 et 21.12 :

| Point | Réponse | Décision |
|---|---|---|
| Moment de l'avantage du parrain | le deuxième mois payé du filleul | D-0526, D-0538 |
| L'année | un mois offert, pour le filleul et pour le parrain | D-0527, D-0538 |
| Le code d'un commercial, le compte créé par un commercial | avantage du filleul, prime pour le commercial | D-0528, D-0538 |
| Suivi | recherche par paliers, alertes à 10, 25, 50 et 100 | D-0529, D-0539 |
| Écrans | champ toujours visible, rubrique « Parrainage », textes, facture, liste « Parrains » | D-0536 |
| Messages du champ | « Code non valable. » | D-0537 |
| Statut de commercial | chat « feuille-commercial » | D-0539 |

Restes, posés dans `MAQUETTE-parrainage.html`. Aucun ne bloque le plan :

1. **La phrase d'explication (Q9).** Xavier a demandé de l'améliorer (D-0537). Proposition : « Vous payez chacun un mois à moitié prix : votre filleul le premier, vous le prochain, dès son deuxième mois. Réservé aux nouveaux abonnés. » Pour un parrain à l'année : « Votre filleul paie un mois à moitié prix. Vous recevez un mois offert sur votre prochaine année, dès son deuxième mois. Réservé aux nouveaux abonnés. »
2. **Le courriel du mois acquis (Q6).** Resté sans réponse le 21.12.
3. **L'année (R6).** Xavier : « ils doivent payer l'abonnement à l'année et patienter le délai des 30 jours ». Lu comme la règle P5 : un abonnement à l'année compte 30 jours après son paiement. Autre lecture : le mois entier d'un parrain à l'année vaut seulement pour un filleul à l'année. Sans réponse, le plan suit la première.

## 12. Contraintes

- `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md` : migrations additives, accès aux données par `src/Donnees/`, droits refusés par défaut, isolation testée route par route.
- Existant à réutiliser : le champ « Code » de la fenêtre d'abonnement et `CodePromo::reduit` ; la réduction portée par l'abonnement (`prix_normal_centimes`, `reduit_restant`), une seule à la fois ; `Abonnement::parMois` ; `DepotPayrexx::finDeLaGarantie` ; `FactureAbonnement` ; `RecapitulatifAdmin` ; `JournalAdmin` ; `Equipe::inviter` ; le frein de `symfony/rate-limiter`.
- Le parrain s'écrit ailleurs que dans `artisan.apporte_par` : cette colonne compte les comptes d'un commercial pour sa commission, et un parrain promu toucherait une prime sur ses anciens filleuls.
- L'origine d'un compte se lit en un seul endroit du code (commercial, parrain, affiche), pour que la prime du formateur (D-0510) s'y branche.
- Surfaces sensibles touchées : argent, droits par route, isolation, envoi de courriels. Revue lourde en phase 7, skill `owasp-security`.
- Argent : essais sur l'instance Payrexx de test seulement (D-0451). Rien en production sans l'accord de Xavier.
- Écrans : skill `design-dicta`, puis `maquette` (phase 3). Quatre écrans : la saisie du code, « Mon code », la facture et le courriel, la liste « Parrains ». Maquette validée le 21.12 (D-0536), sauf le courriel et la phrase d'explication.
- Textes juridiques au minimum : une clause courte, « XtraDev peut » modifier ou arrêter le parrainage, sans durée promise.

## 13. Risques

- **Le moteur de prélèvement n'a jamais tourné seul en production** (fiche « Paiement Payrexx », vérifiée le 18.12 : premier prélèvement automatique en Live attendu mi-janvier 2027). Le parrainage ajoute du calcul sur ce moteur. Recommandation : mettre le lot 1 en production après le premier renouvellement réel observé.
- **Avantage différé.** Le parrain attend un à deux mois. Le courriel du mois acquis et l'état « en attente » dans « Mon code » portent la promesse d'ici là.
- **Code publié.** Un code posté dans un groupe donne la moitié prix à tous les nouveaux abonnés et une file de mois à son auteur. Coût borné : 39.00 par client qui reste. L'arrêt du code (P13) est le frein.
- **Brèche du parrain en Équipe à l'année** (tableau 4.3) : 75.00 par an au plus au prix de lancement.
- **Une seule réduction par abonnement.** Le passage de Solo à Équipe (D-0357) occupe la même place que la réduction d'un code. Le cas d'un filleul qui monte en Équipe pendant son premier mois se règle au plan, avec son test.
- **Site de test.** Avec des périodes d'un jour (`PAYREXX_INTERVALLE_TEST`), la garantie de 30 jours vaut zéro sur le test : la règle du filleul à l'année se prouve à l'horloge, dans les tests seulement.
- **Listes de l'administration.** Plusieurs requêtes écartent les comptes qui ont un rôle (`role IS NULL`). Un client promu sort donc des listes de clients. À vérifier écran par écran dans le lot 2.
- **Protection des données.** Le parrain apprend qu'une entreprise est cliente de Dicta et qu'elle a continué. La phrase de P12 informe le filleul ; la page de protection des données est à relire avec la règle du minimum.
- **Comptabilité.** Un mois à moitié prix est un rabais sur facture. À montrer à la fiduciaire au rendez-vous prévu (Origin 569).

## 14. Écarts constatés à la revue du 21.12

Les règles ci-dessus restent telles que Xavier les a validées. La revue (`REVUE.md`) a montré six endroits où le code les précise ou s'en écarte ; ils sont écrits ici pour que la SPEC et le code ne se contredisent pas en silence.

| Règle | Ce que le code fait | Statut |
|---|---|---|
| P1 « créé avec le compte » | Le code se crée à la première lecture (rubrique « Parrainage », ou fenêtre d'abonnement du client d'un commercial). Un code ne peut être tapé qu'après avoir été montré. | décidé au plan, sans effet pour l'utilisateur |
| P5 « son deuxième mois » | Un paiement du filleul venu au moins 27 jours après son premier paiement, ni remboursé ni en cours de remboursement. Le paiement d'un passage à Équipe quelques jours après le premier ne compte pas. Un filleul remboursé après sa confirmation la perd tant que le mois n'est pas pris. | précision de la revue |
| P6 parrain à l'année | Les mois acquis au fil de l'année se cumulent sur le prochain prélèvement annuel, six au plus ; la rubrique n'en annonce pas davantage. | conforme depuis la revue |
| Cas 16 (prélèvement du parrain refusé) | Par un nouvel essai automatique, le mois reste sur l'échéance et part au paiement. Par « Payer », le parrain paie le prix normal ce jour-là et son mois passe au prélèvement suivant. Total identique. | à trancher par Xavier |
| Section 5, colonne « sans suite » | La liste « Parrains » n'a pas cette colonne, comme la maquette validée. | la maquette fait foi |
| P11 « note qu'il a amené le compte » | Le code d'un commercial s'écrit dans `parrainage` (nature « commercial »), pas dans `artisan.apporte_par`. La commission se code dans le chat « feuille-commercial » (D-0539), qui doit lire les deux. | à transmettre |


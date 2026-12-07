# Parcours d'achat : revue

Trois relectures indépendantes le 2026-12-06, en lecture seule, sur `9b75b2c..c574dd3` (lots 0 à 6) : sécurité,
correction, régression et conformité. Le diff touche des surfaces sensibles du profil (droits par route, isolation,
envoi de courriels). Corrections : commits `abd8c6b`, `781ef6a`, `c3b61a2` (agent), puis `a0f18d0` (session
principale). Détail des corrections : `RAPPORT-corrections-revue.md`.

## Trouvailles et verdicts

| # | Gravité | Trouvaille | Verdict |
|---|---|---|---|
| 1 | Bloquant | S'abonner, dicter 20 offres, annuler, se réabonner : 20 offres neuves et 10 jours de plus, sans fin (trouvé par deux lentilles). | Corrigé : la dictée avant paiement ne s'accorde qu'une fois par compte. Retouché ensuite : annuler sans avoir rien dicté ne la retire pas. |
| 2 | Bloquant en production | Sans `VENTE_IBAN`, les rappels partaient quand même et promettaient un abonnement que la fenêtre ne propose pas. | Corrigé : aucun rappel envoyé ni noté tant que la vente est fermée. |
| 3 | Important | Aucune limite sur les demandes d'abonnement ni sur le PDF. | Corrigé : 3 demandes par 24 h (comptées en base), 30 PDF par heure (comptés en session : une reconnexion remet ce compteur à zéro, accepté). |
| 4 | Important | Le préchargement des pages par le service worker notait la fenêtre « Offre prête » comme vue ; même défaut, plus ancien, pour la fenêtre de la dernière offre gratuite. | Corrigé : un préchargement ne note rien et ne rend pas la fenêtre. Non vérifié avec le vrai service worker sur un téléphone. |
| 5 | Important | `outils/deployer-production.sh` avait perdu son droit d'exécution. | Corrigé. |
| 6 | Important | Un compte gratuit sans mot de passe qui a une facture faisait échouer le nettoyage de nuit (clé étrangère). | Corrigé : ce compte est laissé de côté, sa facture se garde. |
| 7 | Important | Le droit de dicter était recalculé 9 fois par page (environ 50 requêtes au lieu d'une dizaine, compté à la lecture). | Corrigé : une fois par requête. Non mesuré. |
| 8 | Important | Prix recopiés à trois endroits. | Corrigé pour les gabarits et le contrôleur ; restent en dur dans `config/textes-onboarding.json` (« dès CHF 39 », « vos 20 offres de ce mois »), à reprendre. |
| 9 | Important | « jusqu'au 6 décembre » sans l'année pour un abonnement à l'année. | Corrigé : l'année paraît quand elle diffère de l'année en cours. |
| 10 | Mineur | Refus du quota du dernier mois d'un abonnement à l'année, compteur annoncé pour le jour de la fin. | Corrigé. |
| 11 | Mineur | Interblocage possible de deux demandes pour le premier numéro d'une année (raisonné, non reproduit). | Corrigé : réessai aussi sur l'erreur 1213. |
| 12 | Mineur | « vos 1 offres gratuites ». | Corrigé. |
| 13 | Mineur | L'avis à Xavier ne partait pas quand le plafond est atteint par la relance d'un échec. | Corrigé. |
| 14 | Mineur | Montant « chiffrés » différent entre l'administration et la carte. | Corrigé : même calcul. |
| 15 | Mineur | Comptes existants : la fenêtre « Offre prête » sur une ancienne offre. | Corrigé : offre de moins de 24 h seulement. |
| 16 | Mineur | Une vieille dictée en échec relancée pendant l'abonnement ne compte dans aucun mois. | Laissé : borné par les échecs passés du compte. |
| 17 | Mineur | Deux envois en parallèle dépassent le plafond ou le quota d'une dictée. | Laissé : défaut antérieur au chantier, même cause que pour le plafond gratuit. |
| 18 | Mineur | `BilanGratuit` recopie la boucle de `AccueilControleur::totauxEtARelire`. | Laissé : `BienvenueGratuite::total` fait déjà de même ; une classe de `src/Compte` ne dépend pas d'un contrôleur. |

## Trouvé sain

Droits et CSRF de chaque route neuve, isolation entre comptes (404 pour la facture ou l'abonnement d'un autre), filtres
et téléphone réservés à l'administrateur, SQL dans `src/Donnees/` avec paramètres liés, montant fixé par le serveur,
aucun IBAN réel dans le dépôt, points d'entrée de la dictée tous contrôlés, migrations additives, textes relus repris
mot pour mot, comptes hors parcours inchangés (démo, mois gratuit, sans plafond, équipe), fins de mois et fuseau.

## Non vérifié par la revue

Aucun relecteur n'a lancé de test ni de navigateur. Le contenu du code QR avec un nom d'entreprise piégé est laissé à
`sprain/swiss-qr-bill`. L'ordinal « cinquième » dépend de la version d'ICU de l'hébergement.

# Revue du paiement par Payrexx (phase 7, 2026-12-08)

Deux relectures indépendantes (Opus), sur le diff non commité de `payrexx-essai` : justesse fonctionnelle, sécurité. Chaque point a été relu dans le code avant d'être corrigé. Suite après corrections : 2379 tests verts, phpstan propre.

## Corrigés

| # | Lentille | Gravité | Défaut | Correction |
|---|---|---|---|---|
| S1 | sécurité | bloquant | Une rafale de requêtes non signées remplissait le journal (5 Mo) ; ensuite tout webhook signé recevait 503 : plus aucun premier paiement ne s'ouvrait. Chaque requête non signée verrouillait aussi une ligne en base (alerte). | Non signé : ligne courte (type tronqué à 60), plafond à part de 1 Mo, ni base ni alerte. Signé : un journal plein ou illisible est noté et alerté, le paiement est traité quand même. |
| S2 | sécurité | bloquant | Toute transaction `confirmed` portant une référence devinable ouvrait l'abonnement, quel que soit le montant. | Montant égal à celui de l'abonnement, devise CHF, page de paiement égale au premier paiement ; sinon `montant_faux` et alerte « montant ». Montant absent : refusé. |
| J1 | justesse | bloquant | Un refus arrivé après un paiement réussi (seconde carte, renvoi tardif) bloquait un Solo pour un mois. | Un refus reçu avant le jour de l'échéance est noté sans effet. |
| J2 | justesse | bloquant | Échéance passée sans renouvellement : la fenêtre du quota était finie, le compteur ne comptait plus rien. | Au-delà de la fin, les offres comptent depuis le jour de l'échéance. |
| S3, J3 | les deux | important | La clé anti-rejeu d'un statut d'abonnement ne changeait pas d'un mois à l'autre : un second « overdue » était jeté. | Un statut d'abonnement compte une fois par jour ; une transaction sans identifiant, par son corps. |
| S4 | sécurité | important | L'événement était noté avant d'être appliqué : un échec, puis le renvoi de Payrexx classé « rejoue ». | Noter, appliquer et noter le résultat dans une seule transaction. |
| S5 | sécurité | important | Le mode simulé s'ouvrait avec `APP_ENV` absent (vaut production ailleurs). | Seulement en `dev` ou `test` (`environnement()`). |
| J4 | justesse | important | Une page de paiement quittée sans retour rechargeait toutes les pages toutes les 5 s, sans fin. | La tentative expire après 30 minutes ; le rechargement vit sur « Mes offres » seulement. |
| J5 | justesse | important | Le filet ignorait un abonnement arrêté chez Payrexx (webhook perdu) et alertait chaque heure. | Les statuts `in_notice`, `cancelled`, `failed` sont notés ; l'abonnement finit à sa date. |
| S6 | sécurité | mineur | Un lien « abandon » venu d'ailleurs annulait la tentative en cours. | Jeton propre à la tentative dans les adresses de retour, comparé à la session. |
| S7 | sécurité | mineur | Redirection vers un lien de l'API contrôlé par `https://` seulement ; retour bâti sur l'en-tête `Host`. | Seulement `https://*.payrexx.com` ; retour par `PAYREXX_RETOUR_URL`, sinon `APP_URL`. |
| S8 | sécurité | mineur | Le corps des webhooks (coordonnées du payeur) gardé sans purge. | Le corps seulement en mode test ; en Live, le résumé. |

## Laissés, avec la raison

- CSP `form-action https://*.payrexx.com` couvre toute instance Payrexx : il faudrait déjà une injection de formulaire dans la page ; `public/.htaccess` ne peut pas lire l'instance. À resserrer si la CSP devient dynamique.
- « Sur mesure » limité à 3 demandes par session : contournable en se reconnectant ; le coût est un courriel à Xavier. À compter par compte si l'abus se voit.
- Le filet ne tourne qu'à l'ouverture de « Mes offres » (pas de tâche planifiée, choix du PLAN) : un compte qui ne revient pas n'alerte pas. Une tâche planifiée est possible plus tard.
- Non vérifiés, à l'essai : la forme réelle des webhooks (montant, `paymentRequestId`, identifiant d'abonnement), le calendrier de Payrexx en fin de mois (période du 31 janvier), et « Annuler » dans l'administration, qui ne résilie pas chez Payrexx.

# Cadre : le code de parrainage

Préparé le 2026-12-19 par le chat « Prochaines étapes pour Dicta ». Aucune phase jouée, aucun code touché.

## Demande de Xavier (19.12)

« Je veux bien un chantier pour le code de parrainage, parce que lui, je ne l'ai pas encore lancé. »

Sur la forme (D-0506) : « Comment on fait pour inciter que ce soit intéressant pour les deux. Je pense qu'effectivement, un parrainage moitié prix, chacun peut être une idée. Il faut juste regarder. […] L'idée du parrainage, c'est vraiment d'avoir un système où, voilà, si tu as un code de parrainage, tu le mets, et puis tu as ton prochain mois qui est […] en moitié prix, et ensuite celui du gars qui avait le parrainage, il est moitié prix. […] si une personne veut faire le point, ben, c'est évité parce que acheter un abonnement tout seul ou payer 2 fois un abonnement moitié prix, ça fait le même prix. » Lecture de Claude : « faire le point » est une erreur de dictée pour « tricher » (se parrainer soi-même).

Sur le commercial (D-0505) : « compte de commercial, c'est gratuit, comme il est aujourd'hui. […] C'est moi qui fais un compte et je donne au commercial ce qu'il a besoin. Ce sera la même chose qu'un plan solo. Puis si vraiment c'est un bon commercial, je peux augmenter. Et l'idée, c'est quoi ? C'est d'avoir un petit suivi dès qu'il y a une personne qui a été plus que 5 recommandations. Et bien potentiellement, on peut, si elle a envie, lui proposer un compte commercial où elle continue à faire cela. Ce qu'il faut regarder quand même, c'est comment on gère ces fonctions. Parce que dans mon idée, j'aurais aimé que les gens payent et que j'ai une fonction où je peux dire, voilà, lui c'est un commercial actif et le compte lui est offert. Et il a du coup accès au back-end. Sinon, c'est pas le cas. »

## Ce qui est décidé, ce qui reste ouvert

Décidé :
- la direction : moitié prix sur le prochain mois du filleul et sur le prochain mois du parrain (D-0506) ;
- chaque compte a son code (séance du 18.12, 02:49:49 : « chaque compte a un code de partenaire », 02:51:59 : « tous les comptes auront un code d'affiliation ») ;
- le compte du commercial reste gratuit et créé par Xavier (D-0505) ;
- un client qui dépasse 5 recommandations est signalé à Xavier (D-0505).

Ouvert, à étudier ici : le réglage « commercial actif » (le client paie, le réglage lui offre son compte et lui ouvre la console).

Écarté : les 50 francs déduits de l'abonnement du parrain (idée de la séance du 18.12, 02:47:11), remplacés par la moitié prix.

## Décisions antérieures à relire

| Décision | Contenu | Effet ici |
|---|---|---|
| D-0227 (10.12) | Parrainage : idée d'un mois à moitié prix pour le parrain et pour le filleul, après Payrexx | Confirmée par D-0506 |
| D-0304 (11.12) | Pas de mois offert ni de réduction pour le client par le code du commercial | Le code du commercial et le code de parrainage sont deux choses ; dire ce qui se passe quand un compte a les deux |
| D-0294, D-0302, D-0303 | Prime du commercial : 50 ou 100, le double à l'année, versée après le deuxième mois payé | Même garde possible pour l'avantage du parrain |
| D-0223, D-0318, D-0338, D-0340 | Codes de promotion : pourcentage sur les premiers prélèvements, arrondi à 5 centimes en faveur du client | Moteur à réutiliser |
| D-0295, D-0308 | Prix : Solo 39 (lancement) puis 49 ; Équipe 79 puis 99 ; année au prix mensuel x 12 | Base du calcul |
| Origin 555 (23.11) | Compte personnel du commercial payant, remise 50 % dès 5 artisans, offert dès 10 | Remplacé par D-0505 (lecture de Claude, à confirmer par Xavier) |
| Origin 470 | Parrainage, un mois offert au parrain et au filleul | Remplacé par ce chantier |

## Ce qui existe dans `main` (f3aa82f, lu le 19.12)

- `src/Compte/CodePromo.php` : un code donne une réduction en pour-cent sur les premiers prélèvements au mois, ou sur la première année ; il vise les nouveaux abonnés, les abonnés en cours, ou tous ; une seule fois par compte ; `reduit()` arrondit à 5 centimes en faveur du client. `DepotCodesPromo`, `CodesPromoControleur` (administration).
- Dicta prélève elle-même par Payrexx (`src/Paiement/PrelevementPayrexx.php`, `bin/prelever`) : le montant de chaque prélèvement se décide dans Dicta, donc une moitié prix sur un mois donné est faisable sans rien demander à Payrexx. `Prorata`, `FactureAbonnement`, `CourrielsAbonnement`.
- Rôles de l'équipe : `src/Compte/Role.php` (administrateur, modérateur, commercial). Le commercial ne voit que les comptes qu'il a créés. Le second facteur est retiré pour lui (D-0504, chantier `2026-12-19_defauts-seance`).
- Origines déjà suivies pour un compte : le commercial qui l'a créé, l'affiche à code QR (`src/Affiche/`, origine de l'essai), le code de promotion.

## Questions de conception, avec la proposition de Claude

1. **« Prochain mois » du filleul.** Proposition : le code se saisit au moment de s'abonner, et le premier prélèvement est à moitié prix.
2. **Quand le parrain touche son avantage.** Proposition : quand le filleul a payé son deuxième mois, comme la prime du commercial (D-0294). Un filleul remboursé sous la garantie de 30 jours ne donne rien.
3. **Abonnés à l'année.** Un « mois à moitié prix » vaut un vingt-quatrième de l'année. Proposition : la moitié d'un mois déduite du prochain prélèvement annuel.
4. **Plusieurs filleuls.** Proposition : un mois à moitié prix par filleul, posés sur les mois suivants, l'un après l'autre, sans descendre sous la moitié prix. À chiffrer : un parrain de 12 filleuls paie la moitié pendant un an.
5. **Cumul** avec le prix de lancement et avec un code de promotion. Proposition : la moitié se prend sur le prix que le compte paie ce mois-là ; un seul avantage par prélèvement.
6. **Parrain non abonné** (compte gratuit). Proposition : son code marche, son avantage attend son premier abonnement.
7. **Solo et Équipe.** Proposition : chacun a la moitié de sa propre formule.
8. **Triche.** Le calcul de Xavier règle l'auto-parrainage simple. Restent : comptes créés puis résiliés après le deuxième mois, même moyen de paiement des deux côtés. Proposition : refuser un filleul qui paie avec le moyen de paiement du parrain, et montrer les cas douteux dans le suivi.
9. **Compte créé par un commercial** qui saisit aussi un code de parrainage. Proposition : une seule origine par compte, la première posée ; la prime du commercial et l'avantage du parrain ne s'additionnent pas.
10. **Suivi à 5 recommandations.** Proposition : une ligne dans le récapitulatif de l'administration et une liste « Parrains » avec le nombre de filleuls payants.
11. **« Commercial actif ».** Aujourd'hui le commercial est un compte d'équipe créé par Xavier, distinct d'un compte client. Le souhait de Xavier fait d'un compte client payant un compte qui ouvre aussi la console. Cela touche les rôles, la portée des données et la sécurité (console sans second facteur). Proposition : le traiter en second lot, après le parrainage simple, avec sa propre revue de sécurité.
12. **Une seule notion d'origine.** Le parrain, le commercial créateur, l'affiche, le code de promotion et bientôt « qui a formé ce commercial » (prime du formateur, tâche Origin 769) répondent tous à la question « qui a amené qui ». Proposition : la modéliser une fois ici, pour que la prime du formateur s'y branche sans refaire.

## Écrans à maquetter

- La saisie du code par le filleul, au moment de s'abonner.
- « Mon code » chez le parrain (Réglages, Abonnement) : le code, un lien à partager, ses filleuls et les mois à moitié prix à venir.
- La facture et le courriel du mois à moitié prix.
- Le suivi dans l'administration.

## Points sensibles

- Argent : chaque cas de prélèvement se teste avec l'horloge (`bin/prelever`), sur l'instance Payrexx de test (D-0451). Jamais d'essai sur l'instance de production sans l'accord de Xavier.
- Sécurité : codes devinables, essais en rafale, frein. Skill `owasp-security`.
- Textes juridiques : ce que les conditions doivent dire d'un avantage (fiche mémoire « Textes juridiques au minimum »).
- Coûts : écrire ce que coûte un filleul à Dicta, en francs par mois (fiche « Coûts en centimes »).

## Règles du projet à lire avant de commencer

- Code : copie de travail dans WSL, branche neuve partie de `origin/main`. Fiches mémoire « Cadrage offreGen », « Une branche par travail », « Production et test », « Paiement Payrexx », « Parcours d'achat ».
- Écrans : skill `design-dicta`, puis `maquette`.
- Registre : `~/.claude/decisions/offregen.md`, décisions D-0505, D-0506, D-0509.

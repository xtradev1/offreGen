---
chantier: Relance des offres
slug: 2026-11-28_relance-offres
phase: 5
statut: en_cours
gate_attendu: visuel
profil: .claude/atoz-profile.md
---

## Prochaine action

Recette de Xavier sur le site de test (lots 0 à 7, puis les onglets en une seule page du 1er décembre). Recevoir ses retours, les porter, redemander avant de redéployer. Restent hors de ce déploiement : l'écran « Nouveau » et la page publique (lot 8, à l'arrêt jusqu'à la validation de l'onboarding), la revue lourde (lot 9). Le courriel groupé part dès ce lundi soir (premier passage du cron après le déploiement, comptes 16 et 44), puis le mercredi 2 décembre à 7 h, vers la redirection du test.

## En attente de toi

- Rejouer sur le test le retour du 1er décembre : onglets collés en haut de toute offre, bascule « Offre | Suivi » sans rechargement, « Modifier » et « Facturer » dans l'aperçu après l'envoi.
- « Copier » dans la feuille de partage de l'iPhone compte comme un envoi : le navigateur ne dit pas quel choix a été fait dans la feuille. « Pas envoyée » dans le message, ou « Je ne l'ai pas envoyée » dans « Suivi », le retire. Dire si une question « Envoyée à votre client ? » après chaque partage vaut le toucher de plus.
- Tester en live sur https://easy-offres.xtradev.ch (compte et offres inventés, voir « Preuves ») : envoyer une offre puis « Pas envoyée », relancer par message et par appel, accepter, toucher une ligne d'une offre acceptée, facturer une offre en attente, « Mes chiffres ».
- Mes choix par défaut, à corriger si besoin : ma lecture de X3 (« Classer sans réponse », « Réactualiser l'offre » datée du jour puis « À renvoyer ») ; lundi et mercredi fixes, sans choix des jours par l'artisan ; le courriel nomme toutes les offres rouges du moment, et chaque offre classée une seule fois ; « Mes chiffres » depuis le 1er janvier.
- Une conséquence de W5 et W6 à trancher : facturer accepte l'offre et la verrouille, acomptes compris. Pour corriger une offre après un acompte, l'artisan la remet en attente ; elle redevient alors une offre à relancer.
- Me dire quand l'onboarding est validé : la page publique et l'écran « Nouveau » reprennent à ce moment-là.
- Recette sur le test des blocs de « Mes offres » et des boutons du panneau « Suivi » (`df041df`), dont « Renvoyer l'offre » sur un vrai iPhone.
- Dire si une tâche Origin se crée pour ce chantier (projet 44).

## Suivi Origin

Projet 44 (offreGen). Aucune tâche : question posée à Xavier le 2026-11-28, reposée le 30.11.

## Journal

Append-only. Une ligne datée par événement. On ajoute, on ne réécrit pas.

- 2026-11-28 : chantier ouvert à la demande de Xavier : « fais une maquette et un plan pour ajouter un système de relance des offres, l'idée c'est la suivante : une offre non relancée est un potentiel contrat perdu » (dernier mot lu « prévu » dans son message, compris « perdu » : à lui confirmer), « trouve aussi des stats », « l'idée c'est de montrer aux gens tout ce qu'ils peuvent gagner, et de les aider dans la création de l'offre et dans le suivi ».
- 2026-11-28 : copie propre `~/offreGen-relances`, détachée sur `72c58ca` (tête de `origin/chantier-voix-offre`). Dossier non commité.
- 2026-11-28 : phase 0 sautée, le profil existe (`.claude/atoz-profile.md`, daté du 07.11 : ses commandes « à créer » sont périmées, la suite et PHPStan existent ; à remettre à jour hors de ce chantier).
- 2026-11-28 : phase 1 (SPEC) repoussée après la maquette. Raison : Xavier a demandé la maquette et le plan d'un coup, et les choix d'intention (canal, délais, courriel) se tranchent mieux sur des écrans. La maquette porte ces choix (R3, R4, R7, R8).
- 2026-11-28 : phase 2 (décomposition) sautée : un seul chantier, six lots.
- 2026-11-28 : recherche des chiffres : 16 recherches, 17 pages lues par `web-fetch`. Résultat : `RECHERCHE-chiffres.md`. Aucun chiffre suisse, aucune mesure de l'effet d'une relance.
- 2026-11-28 : maquette v1 écrite, kit injecté, contrôle `check.js` vert (bureau 1440, téléphone 390), parcours cliqué de la démo joué (neuf étapes), captures regardées en clair et en sombre.
- 2026-11-28 : plan provisoire écrit (`PLAN.md`), 30 heures estimées.
- 2026-11-28 : relecture du ton par `relecteur-xtradev` (courriel du matin, messages de relance, libellés, calculette). Verdict « À retoucher », neuf corrections appliquées : calque « je reviens vers vous », message de fin de validité, état « Relancée le 20.11, sans réponse », deuxième relance comptée depuis la première (la maquette réglait 14 jours et en appliquait 7), pluriels, toasts, pied du courriel et place de la case, libellé de la calculette. Laissé au choix de Xavier : « Dans 3 jours » ou « Reporter de 3 jours » ; le motif « Sans nouvelles » rangé sous « Refusée », ou un état « Abandonnée » ; « CHF 1 850 signés. » ou « Offre acceptée : CHF 1 850. » ; « Acceptées, sur les réponses reçues ». Second tour le même jour : verdict « À retoucher », six corrections appliquées (« De la dictée à l'envoi », Dicta ne connaît pas la date de la visite ; espaces insécables du script ; une seule formule « Prochain rappel dans » ; toast de l'envoi). Laissé au choix de Xavier : masquer « dont 0 après une relance ». Troisième tour non lancé : les textes changeront avec ses réponses.
- 2026-11-29 : réponses de Xavier à la maquette v1, collées telles quelles :
  - R1 : Valider · sur quel écran
  - R2 : A, en tête de « Mes offres »
  - R3 : A, message prêt confié au partage du téléphone, ou appel
  - R4 : A, 7 jours après l'envoi, puis 7 jours après la première relance
  - R5 : Valider
  - R6 : A, quatre motifs facultatifs
  - R7 : C, un courriel les matins où une offre attend, un par jour au plus
  - R8 : A, 2 jours
  - R9 : A, l'écran et la statistique d'ensemble · ou se trouve cet écran statistiques?
  - R10 : Chercher plus loin avant de trancher · et j'aimerais ensuite une page de présentation
  - R11 : A, coder maintenant et déployer sur le test · avant de coder il faut repasser une couche ux/ui pour vraiment proposer une interface simple et efficace qui n'embete pas, j'ai trouvé le premier jet bon mais il me manque tous le parcours utilisateur et un démo testable pour vraiment voir les frein. Et l'intégration avec la modification d'une offre etc. l'interface doit et super simple et clair et la je pense qu'on a 1 clic qui fais 2 choses différentes.
- 2026-11-29 : deux mots en marge reposés à Xavier, pas appliqués : « sur quel écran » (R1) devient la question V10 ; « ou se trouve cet écran statistiques? » (R9) reçoit sa réponse et le choix V6.
- 2026-11-29 : recherche étendue (R10) : 10 recherches, 6 pages lues par `web-fetch`. Un apport : Proposify, 1 280 657 propositions, rappels automatiques « 10% more likely to close ». Aucun chiffre suisse (baromètre renovero lu : rien sur les offres), « 24 % et 17 % sans relance (CAPEB) » introuvable à la source. Ajout daté dans `RECHERCHE-chiffres.md`.
- 2026-11-29 : relecture de la v1 geste par geste : six endroits où un toucher faisait deux choses ou deux boutons la même. Listés dans la v2 (section « Un clic »). Lequel Xavier a vu : question V8.
- 2026-11-29 : maquette v2 (`MAQUETTE-relances-v2.html`) : parcours complet jouable sur les écrans réels (liste, offre et sa barre, PDF et « Envoyer »), horloge, journal « un toucher, un effet », partage et appel du téléphone simulés, prix modifiable, dictée résumée. Écrans figés de la page produits en rejouant les touchers de la démo. Contrôle `check.js` vert, huit scénarios cliqués par Playwright, captures regardées.
- 2026-11-29 : la démo a montré un frein avant Xavier : en avançant de 35 jours sans rien toucher, une offre « Prête depuis 39 jours » restait en tête et déclenchait le courriel chaque matin. Borne ajoutée : une offre prête et jamais envoyée quitte « À faire » après 14 jours (proposée en V7).
- 2026-11-29 : phase 3 rejouée (deuxième tour de maquette) à la demande de Xavier ; le gate visuel reste ouvert. La page de présentation attend V11 et V12.
- 2026-11-29 : relecture du ton de la v2 par `relecteur-xtradev`, trois tours (le maximum), verdict « À retoucher » à chacun, « Prêt » non obtenu. Tour 1 : six corrections de libellés appliquées (« Remettre en attente » pour un seul geste, « Acceptées » au lieu de « Signé », « Part acceptée », ordre des mots du premier message). Tour 2 : deux défauts de logique, corrigés et prouvés par clics (rappel annoncé à 7 jours quand la fin de validité tombe avant : « Prochain rappel dans 5 jours » ; offre classée puis remise en attente). Tour 3 : quatre cas limites de la fin de validité, corrigés (date « Plus valable depuis le », report plafonné au dernier jour, offre refusée rouverte après l'échéance, « demain »), non rejugés. Constat : chaque tour trouve un cas limite de plus dans la règle des états ; elle s'écrira en tests, jour par jour, dans le lot 1.
- 2026-11-29 : laissés au choix de Xavier par le relecteur : « Pas eu au téléphone » ou « Personne n'a décroché » ; « Sans réponse, rappel dans 7 jours. » ou « Rappel dans 7 jours si le client ne répond pas. » ; un seul ordre entre « Sans réponse, classée » et « Classée sans réponse » ; un seul séparateur dans « Refusée · trop cher » ; « Bonjour, » ou « Bonjour Madame Rochat, » ; le compteur « ce mois » face à « Depuis le 1er novembre » dans « Mes chiffres ».
- 2026-11-30 : retour de Xavier sur la maquette v2, dicté, collé tel quel (deux blocs) :
  - « Il faut quelque chose de simple. Là où on va travailler, c'est déjà de côte à côte, je veux que tu aies l'ancien système d'offres et le nouveau. Parce que concrètement, il faut que quand on clique, on puisse voir les offres. Mais il faut aussi qu'on ait peut-être, moi je mettrais presque un autre bouton ou du moins un switch quelque part quelque chose qui montre que c'est propre, parce que là actuellement je vois mes offres, je dis ah ouais j'ai 8450, je clique, le client a répondu oui, refusé, blabla, on peut mettre les différents éléments, il a accepté, ok. Mais on c'est pas très clair. Si maintenant je veux voir l'offre, ouais ok je vois en fait, tu l'as mis en fait en dessous, ok. Donc, dans une même interface. Ouais il faut que tu me fasses alors l'interface vraiment de manière propre. Et que tu affiches les choses de manière super clean. Quitte à ce que ce soit un panneau tout en haut avec l'historique qui est cliquable. C'est-à-dire, en dessus du client, on a la donnée, ou en bas, enfin, je sais pas, il faut propose-moi d'autres approches. Là, je suis pas convaincu du passage, parce que là, quand on clique, moi, il faut que je puisse aller à mon offre, comme d'hab. Elle se met à la limite en rouge, ça je veux bien, donc des offres qui ont été envoyées, une offre qui a été acceptée. Il faut un filtre. Pour faire ça propre. Et l'aperçu, ça peut être sympa, mais il faut le faire bien aussi. Un aperçu vraiment visible. Qui doit être accessible d'autre part. Je me demande si comment on fait là avec 4 points pour éviter de mettre tous les trucs dans plus. Est-ce que le plus c'est la meilleure approche ou pas? Je sais pas. Je suis pas convaincu. Pour la partie accepter, refuser, je trouve que c'est assez bien. Il faut faire ça un peu plus design, un peu plus UX, UI. Un peu plus propre. Enfin vraiment avec ce que j'utilise moi. Et pas forcément besoin de mettre dans une case. Pour que vraiment, bah voilà, le client, on arrive dessus. Ouais, que à la limite, ça remplace Je sais pas, il faut vraiment que ce soit simple. Que au bout de 7 jours, qu'on a un endroit où on peut cliquer facilement offre accepter, boum, puis c'est accepté. Ou alors, non, elle n'a pas été acceptée. Enfin, il faut, fais vraiment, mets-toi en mode UI, UX, propre, et essaye de comprendre comment on fait pour faire le truc le plus intéressant d'un point de vue expérience utilisateur et simplicité. On est vraiment sur un outil qui doit être simple à utiliser. On parle, dans l'idée, ça doit pouvoir être utilisable par un artisan qui n'a aucune notion d'informatique. »
  - « J'aime bien la relance par message ou par appel. Et l'affichage du résultat. Il faut juste voir à quel point tu arrives à faire ça propre et que ce soit suivi. C'est-à-dire que la personne, elle clique, elle appelle, ok, tac, elle annule son appel, elle clique, offre accepté, offre refusé, décision plus tard, pas au téléphone. Paf. Ça peut vraiment être bien. C'est bien le fait de l'avoir modifié, de pouvoir cliquer renvoyer, puis renvoyer, ça repasse. Maintenant, il faut juste un point pour dire qu'en fait, on l'a pas envoyé, parce que je sais pas exactement à quel point, tant que je fais pas de mail moi-même, je peux pas savoir si j'ai envoyé ou si j'ai pas envoyé. Donc ça, il faut faire propre. Et il faut toujours pouvoir renvoyer une offre à tout moment. Simplement. Donc ça, c'est important que ça reste comme ça. Parce que, voilà, on peut avoir tout à coup le client qui a perdu l'offre, on renvoie et puis c'est fini. Les chiffres, je trouve ça bien. Qu'on ait un peu une idée. J'aimerais juste savoir comment on fait pour que ce soit accessible facilement. Est-ce que dans le plus ça va? Parce que l'idée c'est vraiment de faire une offre et puis on peut aller un peu plus loin ou pas. Enfin, c'est vraiment à voir. Mon problème dans la V1 c'est que je veux vraiment que les informations soient accessibles, mais pas trop nombreuses. Je veux que quand je clique sur une offre, je sais que je suis sur une offre. Maintenant, je veux bien rajouter quelques éléments à l'offre en disant, voilà, maintenant on peut dire si on a validé l'offre ou pas validé l'offre, pour créer la facture, enfin à la limite la verrouiller ou quelque chose comme ça. Ça, j'ai pas de souci. Mais il faut vraiment être dans le bon truc. Pour la V11, ce qui est important pour moi, c'est bien de prendre des pourcentages, c'est top. Mais il faut que ces pourcentages ensuite puissent être utilisés dans tout ce qui est onboarding et dans la publicité. pour puis là tu peux aussi me rajouter un petit point où vraiment on est là, ok, je gagne des sous. Puis on a ces éléments là. Qui se mettent en avant. »
- 2026-11-30 : lu dans ce retour. Validé de vive voix : la relance par message ou par appel et son résultat (V4), la modification et « Renvoyer » (V5), les chiffres. À refaire : l'écran de l'offre (« quand je clique sur une offre, je sais que je suis sur une offre »), d'autres approches demandées dont un interrupteur et un panneau en tête ; la liste avec un filtre et du rouge ; « Acceptée » et « Refusée » hors d'une case. À ajouter : retirer un envoi noté à tort, renvoyer à tout moment, verrouiller une offre validée, le gain mis en avant, les pourcentages pour l'accueil de la fonction et la publicité. Question de Xavier reposée avec un avis, pas tranchée à sa place : « est-ce que le plus c'est la meilleure approche ? » (W3).
- 2026-11-30 : cause du reproche trouvée dans le code : la v2 dessinait l'offre en deux cartes et une liste de prix, loin de `templates/offre.html.twig` (cartes client et objet, lignes avec quantité, unité, prix, total, corbeille, total dans le bouton). La v3 reprend les écrans réels, lus dans les gabarits et sur deux captures du 23.11 (`2026-11-23_sans-rechargement/COMPARATIF-sans-rechargement-img/`).
- 2026-11-30 : maquette v3 (`MAQUETTE-relances-v3.html`) : deux téléphones jouables côte à côte sur une même horloge (« Aujourd'hui », « Avec le suivi »), trois approches de l'écran de l'offre au choix dans la démo (A pastille et bandeau du bas, B interrupteur « Offre | Suivi », C panneau en tête), filtre à quatre cases, offres à faire en rouge, aperçu des chiffres en tête de liste, « Pas envoyée », « Renvoyer l'offre », offre acceptée verrouillée, accueil de la fonction et trois visuels de publicité. Troisième tour de la phase 3 ; le gate visuel reste ouvert.
- 2026-11-30 : mesure prise dans la démo (téléphone de 740 pixels) : hauteur de lignes visible à l'ouverture d'une offre. Aujourd'hui 236. A : 216, et 122 quand la question est posée. B : 175, et 158 à 7 jours. C : 176, et 0 quand le panneau s'ouvre. Recommandation A, avec son prix écrit dans la maquette.
- 2026-11-30 : correction d'un chiffre par rapport à la v2 : pour l'accueil et la publicité, 41 % (adultes laissés sans nouvelles par un artisan, 2 000 adultes, base publiée) à la place de 38 % (même sondage, base non publiée). Le 16 % américain (une quarantaine de réponses) reste pour l'oral et la page de présentation, avec sa base. Proposé en W7.
- 2026-11-30 : V8 (le toucher à deux effets de la v1) fermée sans réponse : Xavier n'en a pas reparlé après la v2. V1, V2, V6 reposées en W2, W1, W3 ; V3 reposée en W6 ; V11 suivie en W7.
- 2026-11-30 : relecture du ton de la v3 par `relecteur-xtradev`, deux tours. Tour 1 : « À retoucher », quinze points. Quatorze appliqués : « des adultes britanniques » pour le 41 % ; « rappels automatiques au client, en vente entre entreprises » pour le + 10 % ; « Dicta vous signale le matin les offres à relancer » ; le signe « + » retiré devant le montant accepté après une relance (il affirmait une cause) ; messages après l'envoi alignés sur « Relance notée. » (« Envoi noté. », « Renvoi noté. », « Renvoi noté, l'offre reste acceptée. ») ; case de filtre « En attente » à la place de « Envoyées » (une offre acceptée a aussi été envoyée) ; libellé de « Part acceptée » ; quatre phrases de la page. Le quinzième (trace du 41 %) était déjà dans `RECHERCHE-chiffres.md`, que l'agent ne pouvait pas lire sous WSL. Tour 2 : « Prêt ». Sa dernière suggestion appliquée ensuite, non rejugée : « vous signale chacune 7 jours après l'envoi » dans le troisième visuel.
- 2026-11-30 : laissés au choix de Xavier par le relecteur : garder le + 10 % en publicité (il mesure des rappels automatiques au client, en vente entre entreprises, là où Dicta prépare une relance que l'artisan envoie à un particulier) ; le 41 % devant un artisan, que certains liront comme un reproche ; la pastille « Classée », peu parlante seule (« Sans suite » partout, ou « Refusées ou classées » dans les chiffres) ; les visuels sans adresse ni suite (selon V12) ; « Combien ? » suivi de « Combien valent » ; deux formats de montant (centimes dans les cartes, arrondi dans les totaux) ; « Royaume-Uni » en petit sous une phrase qui dit déjà « britanniques ». Restent aussi ceux de la v2 non tranchés : « Pas eu au téléphone » ou « Personne n'a décroché », « Bonjour, » ou le nom du client.
- 2026-11-30 : réponses de Xavier à la maquette v3, collées telles quelles :
  - W2 : A, en rouge et en tête de liste · le courriel est dans le mail, pas besoin qu'il s'affiche comme un pop up pas 'dinfos a double, il voit tout seul en rouge les offres a relancer. en revanche plusieur couleur jaune pour à envoyer peut etre en desus de a relancer
  - W1 : B, l'interrupteur « Offre | Suivi » · c'est beaucoup plus clair le suivi ne marche pas sur l'offre chaque zone est bien défini et ça reste simple c'est ça qu'il faut.
  - W4 : Valider
  - W9 : A, par le PDF, comme aujourd'hui
  - W5 : A, verrouillée, « Remettre en attente » pour la corriger · avec un petit message si la personne veut changer une offre pour la guider si besoin
  - W6 : A, facturer note l'offre acceptée · petite message pour informer et valider, par exemple l'offre n'est pas encore accepté cliquer pour accepter puis facturé un truc du style
  - W3 : A, l'aperçu en tête de « Mes offres » et une entrée dans « Plus »
  - W8 : A, « Acceptées après une relance »
  - W7 : A, 41 % et + 10 % partout, 16 % seulement avec sa base
  - V7 : B, classée 14 jours après la fin de la validité · et doit demander une relance comme ça elle disparait pas tout seul et un petit recapitulatif pour que les gens savent que c'est partie
  - V9 : Du lundi au vendredi · pas plus de 2 mails iol fautz essayer de regrouper sinon les gens lise plus
  - V10 :  · c'est bon
  - V12 : A, une page publique du site de Dicta
- 2026-11-30 : gate visuel franchi sur ces réponses. Xavier a choisi B contre mon avis (A) : « chaque zone est bien définie ». Quatre de ses commentaires ajoutent du neuf qu'il n'a pas vu à l'écran ; je les ai lus ainsi, et je les lui montre dans une maquette de reprise (v4, questions X1 à X4) :
  - « jaune pour à envoyer peut-être en dessus de à relancer » : les offres à envoyer et à renvoyer en jaune, au-dessus des rouges. Le jaune marque déjà « à relire » dans l'application (`.status.a-verifier`) : même famille, l'offre n'est pas encore partie.
  - « pas besoin qu'il s'affiche comme un pop up » : la démo dessinait le courriel du matin dans le téléphone ; il sort de l'application, il n'existe que dans la boîte de courriel.
  - W5 et W6 : deux fenêtres courtes. Toucher un prix d'une offre acceptée explique le verrou et propose « Remettre en attente et modifier ». « Facturer » sur une offre en attente dit qu'elle n'est pas encore acceptée et propose « Accepter et facturer ». Son commentaire de W6 décrit l'option B (demander d'abord) plus que l'option A qu'il a cochée : je suis le commentaire.
  - V7 : à la fin de la validité, l'offre demande un dernier rappel et reste rouge ; elle se classe seule 14 jours après la fin ; le courriel suivant dit lesquelles ont été classées.
  - V9 : « pas plus de 2 mails », lu « deux courriels par semaine au plus ». Cela remplace R7 (un par jour au plus). Proposé : le lundi et le jeudi à 7 h, quand une offre attend. Autre lecture possible (deux par jour, deux par offre) : reposée en X4.
- 2026-11-30 : maquette de reprise v4 (`MAQUETTE-relances-v4.html`), quatrième tour de la phase 3, sans gate propre : elle montre ce qui est retenu (approche B seule, réponses affichées comme réglées) et pose quatre confirmations (X1 à X4) sous leurs écrans. Démo rebasée sur le lundi 30.11 pour montrer le courriel du lundi et du jeudi. Le courriel est dessiné hors du téléphone.
- 2026-11-30 : la démo jouée jour par jour sur 30 jours a montré ce que la règle de V7 coûte : une offre sans réponse sollicite quatre fois avant de se classer, et quatre des six offres d'exemple restent rouges tant que personne ne répond. Écrit dans la maquette (X3) et dans les risques de la SPEC.
- 2026-11-30 : phase 1 jouée après la maquette, comme annoncé le 28.11 : `SPEC.md` écrit d'après les réponses R, V et W. Le brainstorming question par question est remplacé par les trois tours de maquette. Gate intention ouvert.
- 2026-11-30 : phase 4 : `PLAN.md` réécrit (contrat technique vérifié dans le code, signatures, trois décisions fragiles, dix lots, 46 heures). L'ancien plan est dans `_archives/`. Constaté en traçant le flux : la fin de validité du PDF se compte depuis la date de l'offre (`OffreControleur::vueDocument`), pas depuis l'envoi comme dans les démos ; « suivi » désigne déjà le suivi d'un commercial dans le code, le chantier s'appelle `SuiviOffre` ; `Flash` porte déjà un message avec action (« Annuler »).
- 2026-11-30 : page de présentation (V12, A) : brouillon `MAQUETTE-page-suivi.html`, bâti sur `public/css/site.css`, avec quatre captures tirées de la démo v4, la calculette (dernière case : l'estimation de l'artisan), les trois chiffres avec leur source, « Ce que Dicta ne fait pas ». Deux questions (P1, P2). Rien ne part en ligne avant la mise en service du suivi.
- 2026-11-30 : relecture du ton par `relecteur-xtradev`, trois tours, sur la page publique et les textes nouveaux de l'application. Tour 1 : « À retoucher » pour les deux. Page : treize points, tous appliqués (réserve écrite sous le + 10 % : « Ces rappels partent seuls chez le client. Dicta prépare la relance, vous l'envoyez. » ; « je n'ai trouvé aucune enquête suisse » ; base du 16 % réécrite ; titre de la calculette ; le numéro du client « s'il figure dans sa fiche » ; « Dicta » au féminin partout, comme le pied de page en service). Textes : « rappel » se lit en Suisse romande comme le courrier envoyé au client, remplacé par « Dicta vous la rappelle » ; le classement tombait 15 jours après la fin de validité dans la démo, ramené à 14 ; montants du courriel sans centimes. Tour 2 : « À retoucher » : la page promettait « pas plus de quatre fois » alors que le courriel et le report dépassent ce compte, réécrit ; calculette aux petites valeurs ; état « Dicta vous la rappelle le ». Tour 3 : « Prêt » pour les deux.
- 2026-11-30 : laissés au choix de Xavier par le relecteur : le bouton « Accepter et facturer » (ses mots à lui, gardés) ou « Noter comme acceptée et facturer » (c'est le client qui accepte) ; « par an » sur les deux fins de phrase de la calculette ; une demi-phrase qui relie les enquêtes (le silence des artisans) au sujet de la page (le silence du client) ; un contact direct dans le pied de page ; la parenthèse de l'objet du courriel, qui ne dit pas ce qu'elle additionne. Restent ceux de la v3 et de la v2 (journal plus haut).
- 2026-11-30 : délégation de ce tour : trois tours de `relecteur-xtradev` (Opus), environ 3 $. Aucun autre agent.
- 2026-11-30 : retour dicté de Xavier après la v4 et la page publique, collé tel quel (deux blocs) :
  - « En fait, pour ce qui est du mail, ce qui est important, c'est pas forcément de mettre une limite ou un truc qui est très complexe, c'est plutôt Imaginons que j'ai un artisan qui a 1 relance par jour. En fait, il reçoit un mail chaque jour pour une relance je ne sais pas si c'est pertinent. Est-ce que ce ne serait pas plus intéressant de dire il y a une relance entre 7 à 10 jours, c'est-à-dire que sur l'application, ça va lui mettre attention, il y a une relance à 7 jours, mais pour les mails, ça prend, ça envoie un mail le lundi et peut-être le mercredi, puisqu'on ne bosse pas le week-end, et le lundi, il reçoit les mails qu'il peut relancer qui ont 7 ou plus, enfin, de 7 à 10 jours, et le mercredi, il a ceux qui sont de 7 à 10 jours, enfin dans ces eaux-là. Et comme ça, il reçoit 2 mails, ah voilà les relances de la semaine, voilà, qui pourra bien sûr désactiver s'il veut, mais ça c'est son choix. Mais comme ça, on a quelque chose où il n'y a pas chaque jour un mail. Il peut dire, voilà, lundi et mercredi, je fais mes éléments, quoi. Et dans l'idée, on pourrait imaginer qu'il puisse lui-même choisir les jours où il a ses relevés hebdomadaires. Selon moi, la fin de validité... c'est quand le PDF a été créé. Et puis s'il veut régénérer la date, il peut régénérer la date. »
  - « Il faut aussi que tu enlèves les phrases du style « sont déjà saisies » sont un exemple, remplacez-les, blablabla. Faites le compte avec vos chiffres, c'est déjà hyper clair. Il n'y a pas besoin de mettre plus. Et le texte, il est super. Les textes, il faut vraiment faire simple, pas dire trop de choses, ça suffit. Je suis pas hyper fan de la manière dont sont affichés ce que Dicta fait pour vous dans cette version-là. Ça fait des images, ça fait un peu des trucs, je suis pas ouais, il faut pas le présenter comme des screenshots, il faut vraiment montrer le produit, quoi. Et comme j'ai dit sur les enquêtes, il faut utiliser des chiffres un peu différents. Mais je propose que tu ailles regarder avant de modifier. Il faut que cet élément-là, donc tu vas pas travailler plus pour l'instant, tu vas t'arrêter là. Il faut qu'ensuite, une fois que j'ai validé l'onboarding, tu récupères les données de l'onboarding et que cette page, ce soit une suite pour présenter le suivi des offres. Ça n'a pas besoin d'être une vente, enfin l'idée c'est de revendre par là Dicta, mais c'est une page d'explication des suivis d'offres. Un peu une page d'un mini petit produit. »
- 2026-11-30 : lu dans ce retour. X4 répondu : deux courriels par semaine à jours fixes, le lundi et le mercredi, que l'artisan peut couper ; l'application met l'offre en rouge dès le septième jour, sans attendre le courriel. Fin de validité : celle du PDF (décision fragile 1 du plan, confirmée). Page publique : arrêt demandé. À sa reprise : retirer la phrase « Ceux déjà saisis sont un exemple : remplacez-les par les vôtres. » (ajoutée sur l'avis du relecteur, Xavier la refuse) ; textes courts ; « Ce que Dicta fait pour vous » montre le produit, pas trois captures d'écran ; chiffres d'enquête à reprendre de l'onboarding ; la page devient la suite de l'onboarding, une page d'explication d'un petit produit, pas une page de vente.
- 2026-11-30 : trois points de ce retour reposés à Xavier, pas tranchés à sa place : « on pourrait imaginer qu'il puisse lui-même choisir les jours » (idée ou demande pour cette version) ; « régénérer la date » (aucun bouton n'existe, la date du PDF suit la dernière modification de l'offre) ; « de 7 à 10 jours » (du mercredi au lundi il y a cinq jours : une offre rouge le jeudi n'est dite par courriel que le lundi, à 11 jours).
- 2026-11-30 : contradiction notée, pas tranchée : W7 du matin (« 41 % et + 10 % partout ») et « il faut utiliser des chiffres un peu différents » de l'après-midi, dit « comme j'ai dit sur les enquêtes » dans une autre conversation dont cette session n'a aucune trace. L'écran « Nouveau » du lot 8 porte ces deux chiffres : il attend l'onboarding, comme la page.
- 2026-11-30 : Xavier sur le chapô de la calculette de la page, collé tel quel : « Moi, je veux juste qu'on garde, faites le compte avec vos chiffres. Si c'est le correcteur qui t'a rajouté ça, il faut repimper le correcteur pour qu'il arrête de dire des trucs inutiles. Il faut qu'il soit moins verbeux. L'idée, c'est qu'on va droit au but, on travaille tranquille, on donne les infos. Le déjà saisis sont un exemple. Remplacez-les par les vôtres. La dernière case est votre estimation, aucune requête. Toute cette merde là que tu continues, oust. C'est trop. Il fait juste, faites le compte avec vos chiffres. Combien de travail vos relances peuvent-elles ramener? Faites le compte avec votre chiffre. Ils savent que c'est du coup un exemple. »
- 2026-11-30 : appliqué. Chapô de la calculette : « Faites le compte avec vos chiffres. », rien d'autre (page rebâtie, contrôle vert). La réserve « aucune enquête ne mesure ce qu'une relance fait signer » a disparu de la page avec le reste : dit une fois à Xavier. Agent `relecteur-xtradev` (`~/.claude/agents/`) : règle « Ne rallonge jamais » ajoutée avec ses mots, rapport resserré (dix points au plus, trois lignes par point, tours suivants sans rappel). Copie d'avant dans le scratchpad de la session.
- 2026-11-30 : réponses de Xavier à la maquette v4, collées telles quelles :
  - X1 : A, jaune pour « À envoyer » et « À renvoyer », au-dessus des rouges
  - X2 : Valider · possible que je modifie encore un peu les textes
  - X3 :  · ça joue pas concrètement l'artisan va mettre un délai pour se protéger, il peut ensuite sans autre la classé l'idée c'est qu'il relance 1x, 2x puis c'est bon et ensuite l'offre se range d'elle meme mais a tout moment il peut la réactualiser.
  et il faut que ces infos aille dans le mail bihebdomadaire
  - X4 :  · je pensais lundi mercredi mais on pourrait mettre aux choix de l'artisan
- 2026-11-30 : lu dans X3. Ma lecture de V7 (un rappel avant la fin de validité, un dernier après) est refusée. Retenu : deux rappels et pas plus, 7 jours après l'envoi puis 7 jours après la première relance ; la validité est un délai que l'artisan pose pour se protéger, aucun rappel n'en dépend ; l'offre se range seule (classement 14 jours après la fin de validité, son choix V7 B, que X3 ne retire pas) ; l'artisan peut la classer lui-même ; il peut la réactualiser à tout moment ; le courriel du lundi et du mercredi nomme les offres rangées. Deux mots lus par moi, à lui faire confirmer : « sans autre la classer » devient un lien « Classer sans réponse » ; « réactualiser » (et « régénérer la date » de l'après-midi) devient « Réactualiser l'offre », qui la remet à la date du jour et la passe « À renvoyer ».
- 2026-11-30 : la démo v4 n'est pas rebâtie : ses sections X3 (quatre rappels) et X4 (jeudi) sont périmées, le reste tient. La règle se prouvera par les tests jour par jour du lot 2. La page publique dit encore « plus de quatre fois » : à reprendre avec elle.
- 2026-11-30, soir : Xavier, collé tel quel : « Ce que je propose, tu me pushes tout, enfin tu fais le code, tu commits et tu pushes, et tu mets direct tout en test. On va vraiment avancer, et comme ça je peux tester en live, et ensuite on avance là-dessus. Avec les mails du coup redirigés automatiquement sur mon adresse, et comme ça je vois tout. »
- 2026-11-30, soir : lu comme le franchissement du gate intention, et comme l'accord pour commiter, pousser sur `chantier-voix-offre` et déployer sur le test ce déploiement-ci. Les points restés ouverts prennent mes avis par défaut (« En attente de toi »).
- 2026-11-30, soir : lots 0 à 7 codés dans `~/offreGen-relances`, base de test du chantier `offregen_relances_test`, base de recette locale `offregen_relances_vue` (à supprimer à la clôture).
- 2026-11-30, soir : trois écarts au plan, choisis en codant. (1) Le verrou de l'offre acceptée est posé sur les routes (`SuiviOffreControleur::verrouiller`) et non dans chaque écriture de `DepotOffres` : toute route `/offres/{id}/…` hors d'une liste permise refuse d'écrire (409) et montre la fenêtre du verrou ; une route ajoutée plus tard est verrouillée d'office, ce que la décision fragile 3 du plan craignait. (2) « Facturer » d'une offre pas encore acceptée passe par une route à part, `/offres/{id}/facturer/accepter` : le formulaire de facture reste où il était, seize tests existants auraient sinon changé. (3) `rouverte_le` sert à « Remettre en attente » ; « Réactualiser » change la date de l'offre, donc du PDF.
- 2026-11-30, soir : tests existants retouchés, deux comportements voulus : « Facturer » d'une offre envoyée mène à la fenêtre d'acceptation (`EnvoyerFacturerTest`) ; une offre facturée est verrouillée, les tests des rabais la remettent en attente avant de la modifier (`RabaisEcranTest`). Le test d'isolation couvre les routes nouvelles et la table `offre_evenement`.

- 2026-12-01 : retour de Xavier sur le test, dicté, collé tel quel : « Comment on peut définir que ça a été envoyé? Parce que là, si je la copie, plusieurs soucis que je suis en train de tester. Déjà, c'est pas assez visible. Je trouve. Là, je génère l'offre. À quel moment c'est envoyé? Parce que là, quand je fais copier, il considère que ça a été envoyé. Donc, en fait, c'est une fois qu'elle a été téléchargée ou comme ça. Mon petit point, c'est Donc, on sait quand est-ce qu'elle a été envoyée. Mais du coup, ça signifie que maintenant, si je veux reprendre mon offre, je peux que la facturer Je dois aller dans le suivi et là, je dois faire renvoyer l'offre. Mais comment je fais pour revoir mon offre? Parce que là, j'ai direct facturé, mais c'est pas ce que je veux. Je vois juste le suivi. Je peux relancer, accepter, refuser, renvoyer l'offre. Mais si je veux la récupérer juste pour moi, c'est en allant sur renvoyer l'offre. Il faudrait un bouton peut-être, renvoyer l'offre, ça permet directement d'aller dans le bouton renvoyer. Tac, ça rouvre ça. Mais un bouton qui permet d'enregistrer l'offre ou je sais pas quoi. Un truc un peu plus clair. Et je me pose la question, s'il n'y aurait pas plus-value de mettre envoyer-le, enregistrer, machin, offre suivi en haut, tout en haut, en dessus du texte pour qu'on soit vraiment en haut. Et puis qu'elle reste affichée comme des boutons ou quand je scrolle en bas, ça reste affiché. Deuxièmement, il faut que ce soit en asynchrone. Ce que je veux dire par là, c'est que quand je suis sur suivi, il n'y a pas de rechargement. Ça doit vraiment être switch. »
- 2026-12-01 : avant ce message, Xavier ne voyait pas l'onglet « Suivi » : il était sur son propre compte du test, dont aucune offre n'avait été notée envoyée ; l'onglet n'existait qu'après l'envoi.
- 2026-12-01 : défaut trouvé, de ma faute : « Facturer » de l'aperçu menait à `/facturer` sans la fenêtre « pas encore acceptée » (je ne l'avais branchée que sur l'offre et le suivi). C'est le « j'ai direct facturé » de Xavier.
- 2026-12-01 : trois choix posés à Xavier, ses réponses : onglets seuls collés en haut, Envoyer et Facturer restent en bas (« Onglets seuls ») ; onglet « Suivi » toujours affiché (« Toujours ») ; redéploiement sans redemander « ce tour-ci ».
- 2026-12-01 : fait : onglets « Offre | Suivi » en tête de toute offre, collés en haut ; une seule page à deux panneaux, bascule sans requête, adresse et retour du navigateur suivis ; gestes du panneau « Suivi » et leurs « Annuler » en morceaux ; `/offres/N/suivi` et `/offres/N` sont le même écran pour `fluide.js` et `Morceaux::ecran` ; « Facturer » de l'aperçu par la fenêtre « pas encore acceptée » ; « Modifier » dans la barre de l'aperçu après l'envoi ; « Voir l'offre » dans le panneau. `offre_suivi.html.twig` supprimé, remplacé par `suivi/_panneau.html.twig`.
- 2026-12-01 : écart : un bouton principal « Générer et envoyer » dans le panneau d'une offre pas encore envoyée doublait celui du bas, vu sur la capture ; retiré, le texte renvoie au bouton du bas.
- 2026-12-01 : rebase sur `8dff411` (onboarding, lot 15, d'une autre session, déjà en service sur le test) : un conflit dans `offre.html.twig`, résolu en gardant les deux ; la carte « Votre entreprise » va dans le panneau « Offre ».
- 2026-12-01, après-midi : demande de Xavier, collée telle quelle : « Reprends le système d'offres, la partie relance. Car aujourd'hui, il y a tout qui est dans à envoyer J'aimerais quand même prioriser les nouvelles offres. Par exemple, si je crée une nouvelle offre, même si j'ai d'autres éléments à envoyer, il faut qu'elle apparaisse tout en haut. Les offres prêtes. Comme ça, ça évite d'avoir un chenille, j'en sais rien, à mettre les 2 ou 3 dernières offres qui ont été effectuées tout en haut. Comme ça, la personne, elle retrouve rapidement. Puis à envoyer ou à rappeler, c'est un peu écrit autrement. Si tu pouvais me faire une maquette pour me représenter quelques éléments comme ça pour vraiment qu'on travaille sur quelque chose de propre, ce serait vraiment super. Et voilà, ça c'est bien. »
- 2026-12-01, après-midi : suite, collée telle quelle : « De plus, il faut que tu me changes un petit élément dans le suivi, le bouton suivi. Il faut que quand je clique sur voir l'offre, ça m'affiche le PDF. Et j'aimerais que les boutons soient de même taille. Relancer, accepter, refuser, voir l'offre, envoyer l'offre, ça donne des boutons de même taille. Parce que là, ça fait un peu bizarre avec les boutons qui ne sont pas de la même taille. Remettre en attente. »
- 2026-12-01, après-midi : constaté sur le test (compte n° 44, lecture seule) : l'offre la plus récente (n° 8, « Prête », créée le 30.11) arrive 5e, sous deux jaunes et deux rouges. Cause : `AccueilControleur::enTete` range jaune, rouge, puis le reste ; une offre neuve n'a pas de couleur pendant deux jours. Panneau « Suivi » : cinq formats de bouton mesurés (358 × 56, 175 × 56, 156 × 48, 194 × 48, 358 × 48). L'aperçu PDF porte déjà « Renvoyer » : si « Voir l'offre » ouvre le PDF, les deux boutons du panneau mènent au même écran.
- 2026-12-01, après-midi : maquette `MAQUETTE-liste-et-suivi.html` (cinquième tour de la phase 3 sur ces deux écrans) : trois ordres de la liste (A par blocs, B par date, C les trois dernières), dictée simulée, mots des blocs, deux dispositions des boutons, trois sorties pour « Voir l'offre » et « Renvoyer l'offre ». Questions L1 à L3, S1 à S3. Contrôle `check.js` vert (1440 et 390), clair et sombre regardés, aucune erreur JavaScript. Rien de codé.
- 2026-12-01, après-midi : incident sans dommage : les images de la maquette, écrites par Python sur un chemin `\\wsl.localhost` mal transmis par le Bash de Windows, sont parties dans `C:\wsl.localhost\...`. Copiées au bon endroit par WSL (`cmp` identique), ma copie retirée. Le dossier `C:\wsl.localhost` garde des images d'une autre session (`offreGen-juridique`, pages juridiques, 20.11) : non touchées, signalées à Xavier.
- 2026-12-01, après-midi : réponses de Xavier à `MAQUETTE-liste-et-suivi.html`, collées telles quelles :
  - L1 : A, par blocs : Nouvelles, À envoyer, À relancer, Les autres
  - L2 : A, dictée aujourd'hui ou hier, pas encore envoyée, trois au plus
  - L3 : a, le geste : « À envoyer », « À relancer », pastille « Depuis N jours »
  - S1 : A, une colonne, tous pleine largeur · j'aimerais que tout soit des bouton aussi sans réponse et réactualiser l'offre, oublie réactualiser l'offre car cela doit ce faire quand il y'a un changement dans l'offre et la il suffit de changer.
  - S2 : B, Voir l'offre ouvre le PDF, Renvoyer ouvre directement le partage
  - S3 : B, ils deviennent des boutons de même taille
- 2026-12-01, après-midi : codé dans `~/offreGen-relances`. Liste : blocs Nouvelles (3 au plus, aujourd'hui ou hier, pas envoyée), À envoyer (jaune et lignes à relire), À relancer (rouge), Les autres ; pastille « Depuis N jours » ou « Modifiée » dans un bloc, état d'avant quand la liste est triée par client ou montant (titres cachés, `data-a-plat`, tri toujours dans le navigateur). Panneau « Suivi » : tous les gestes en boutons de 56 px pleine largeur ; « Voir l'offre » ouvre le PDF (`/apercu?depuis=suivi`, flèche « Suivi ») ; « Renvoyer l'offre » confie le PDF au partage du téléphone puis note le renvoi, sans recharger ; « Réactualiser l'offre » retiré (route, contrôleur, dépôt), modifier l'offre la redate. Message « Renvoi noté » distinct de « Envoi noté », et « Renvoi noté, l'offre reste acceptée. » pour une offre acceptée.
- 2026-12-01, après-midi : lus par moi dans les réponses, à confirmer : S3 B s'applique aussi à « Je ne l'ai pas envoyée » ; une quatrième nouvelle « Prête » va dans « Les autres », une quatrième « à relire » dans « À envoyer » ; une offre à relire de plus de deux jours va dans « À envoyer ». Sans nom, adresse ou TVA de l'entreprise, « Renvoyer l'offre » ouvre le PDF (R25) au lieu du partage. Archiver une offre redemande la liste au serveur (compte de chaque bloc juste), au lieu de la seule carte retirée.
- 2026-12-01, après-midi : base de recette locale `offregen_relances_vue` : mot de passe du compte inventé posé (`~/.offregen-relances-vue-compte`), nom, NPA, localité et TVA inventés ajoutés (sans eux, le renvoi direct est bloqué). Une commande de lecture du `.env` local a affiché les clés d'API de transcription dans la session (masque incomplet) : rien n'est sorti ailleurs, dit à Xavier.
- 2026-12-01, après-midi : non fait : la colonne des offres de l'écran d'une offre sur PC reste par date, sans blocs (hors de la demande, à proposer).
- 2026-12-01, après-midi : Xavier, collé tel quel : « Oui, pousse et déploie sur le test ». `df041df` poussé sur `chantier-voix-offre` (la branche était à `e97ebfc`, sans autre commit), déployé depuis `~/offreGen-deploiement-relances` : « SONDE VERTE », `/sante` rend `df041df`. Lecture seule sur le test (compte n° 44) : Nouvelles (Bureau), À envoyer (Chambre « Modifiée », Séjour « Depuis 5 jours »), À relancer (Salle de bain « Depuis 13 jours », Façade « Depuis 10 jours »), Les autres ; boutons du suivi tous à 358 × 56 ; aucune erreur JavaScript.
- 2026-12-01, après-midi : Xavier, collé tel quel : « Oui, aligne aussi la colonne des offres sur PC ». Fait : la colonne à côté d'une offre (PC, 1280 px et plus) suit les mêmes blocs, titres sans ligne d'explication (colonne étroite) ; sous chaque offre, le client puis l'état du bloc (« Depuis 10 jours », « Modifiée », « Prête »), précédé du point jaune ou rouge de l'onglet « Suivi ». Test écrit avant (échouait), suite complète verte (1807 tests), PHPStan vert. Recette locale par Playwright à 1280 px clair et 1440 px sombre : ordre des blocs, recherche « fa » qui cache les blocs vides et recompte, aucune erreur JavaScript, aucune page plus large que l'écran. Commit local, déploiement à redemander.
- 2026-12-01, soir : Xavier, collé tel quel : « Oui, pousse et déploie sur le test ». `638f6f8` poussé sur `chantier-voix-offre` (origin était à `df041df`, sans rebase) et déployé : sonde verte, `/sante` rend `638f6f8`, base et migrations ok. Contrôle en lecture seule sur le test (compte n° 44, 1280 px) : Nouvelles (1), À envoyer (2), À relancer (2), Les autres (3), états « Modifiée », « Depuis 5 jours », « Depuis 13 jours » comme prévu, aucune erreur JavaScript, pas de débordement.

## Décisions

Ce qui a été tranché sans demander, et pourquoi.

| Date | Décision | Raison |
|---|---|---|
| 2026-11-28 | Première version sans courriel de Dicta vers le client final | L'application n'envoie aucun courriel au client de l'artisan aujourd'hui ; le droit de relancer par courriel est ouvert (Origin 463). Proposé à Xavier en R3, il peut choisir autrement |
| 2026-11-28 | La maquette montre l'état d'une offre sur une ligne à part, sous le client | « Sans réponse depuis 9 jours » ne tient pas à droite du titre sur 360 px (titre coupé sur trois lignes à la première capture) |
| 2026-11-28 | Aucun chiffre d'étude dans la calculette | Aucune étude ne chiffre ce qu'une relance fait signer ; la dernière case est une hypothèse que l'artisan remplit |
| 2026-11-28 | Chiffres « 80 % / 5 relances » et « 78 % premier qui répond » classés « à ne pas citer » | Sources lues : sondage de 1942 sur moins de 40 personnes, pages de vendeurs |
| 2026-11-28 | Cartes de la maquette sans filet sur un seul côté | Règle du projet (mémoire « Filet d'une carte ») |
| 2026-11-29 | Plus aucun bouton dans une carte de la liste ; une section « À faire aujourd'hui » remplace le bloc et les puces | Demande de Xavier : un toucher, une chose ; le numéro de téléphone de la v1 ouvrait la feuille de relance |
| 2026-11-29 | « Appeler » compose le numéro et rien d'autre ; le résultat se demande au retour | La v1 notait la relance au toucher, sans savoir si le client avait décroché |
| 2026-11-29 | La réponse du client se note à un seul endroit, la carte de l'offre | La v1 la proposait aussi dans la feuille de relance |
| 2026-11-29 | Chaque envoi remet l'offre en attente et relance le délai ; « Renvoyer » passe devant « Relancer » | Intégration avec la modification d'une offre, demandée par Xavier ; le bandeau « Modifiée depuis l'envoi » existe déjà dans l'application |
| 2026-11-29 | Offre échue classée seule « Sans réponse » ; offre prête jamais envoyée hors de « À faire » après 14 jours | « Une interface qui n'embête pas » ; constat de la démo jouée sur 35 jours. Proposé en V7, Xavier tranche |
| 2026-11-29 | Page de présentation non écrite dans ce tour | Destinataire inconnu (site public, rendez-vous, bloc de l'accueil) et chiffres non arrêtés : questions V11 et V12 |
| 2026-11-30 | La v3 reprend les écrans réels (gabarits et captures), montants au format de l'application (`CHF 8’450.00`) | Reproche de Xavier : « avec ce que j'utilise moi », « je sais que je suis sur une offre » |
| 2026-11-30 | Aucun ajout au-dessus des lignes dans l'approche recommandée ; le suivi passe par la pastille d'état et le bandeau du bas | Les lignes ont été remontées à la demande de Xavier le 26.11 (constat 3 de l'analyse des parcours) |
| 2026-11-30 | Le filtre remplace la rangée des tris, qui passent derrière « Trier » | Deux rangées de puces sur 360 px ; proposé en W2, Xavier tranche |
| 2026-11-30 | « Pas envoyée » permis tant qu'aucune relance ni réponse n'est notée depuis l'envoi ; l'offre retrouve son état d'avant | Un partage réussi ne prouve pas l'envoi (Xavier : « je peux pas savoir si j'ai envoyé ») ; au-delà, retirer l'envoi rendrait l'historique faux |
| 2026-11-30 | Une offre acceptée que l'on renvoie reste acceptée | « Le client a perdu l'offre, on renvoie et c'est fini » : un renvoi de complaisance ne doit pas rouvrir le suivi |
| 2026-11-30 | Pas d'onglet « Chiffres » dans la démo ; aperçu en tête de « Mes offres » et entrée dans « Plus » | Avis donné à Xavier, l'autre voie est montrée ; proposé en W3 |
| 2026-11-30 | Mot du gain : « Acceptées après une relance » | Dicta ne sait pas si l'offre aurait été acceptée sans la relance ; « Gagné grâce aux relances » proposé en W8 |
| 2026-11-30 | « À renvoyer » en jaune comme « À envoyer » | Dans les deux cas l'offre à jour n'est pas chez le client ; le rouge reste réservé à la relance. Proposé en X1 |
| 2026-11-30 | « Facturer » sur une offre en attente pose d'abord une question | Xavier a coché A (facturer note l'offre acceptée) et décrit dans son commentaire un message « pour informer et valider » : le commentaire l'emporte. Proposé en X2 |
| 2026-11-30 | Après la fin de validité, un dernier rappel, puis le classement à 14 jours ; le récapitulatif vit dans le courriel | « elle doit demander une relance, comme ça elle ne disparaît pas toute seule » ; « pas d'infos à double » exclut une alerte dans l'application. Proposé en X3. Refusé par Xavier en X3 : deux rappels, aucun lié à la validité |
| 2026-11-30 | Courriel le lundi et le jeudi à 7 h | « pas plus de 2 mails, il faut essayer de regrouper » : des jours fixes regroupent mieux qu'un envoi au fil de l'eau. Proposé en X4. Remplacé l'après-midi par Xavier : le lundi et le mercredi |
| 2026-11-30 | Aucun réglage des délais ni du texte des messages dans cette version | Xavier demande un outil simple et n'a demandé aucun réglage ; le plan provisoire en prévoyait quatre. Écrit au hors périmètre de la SPEC, à confirmer au gate |
| 2026-11-30 | « À faire » réunit aussi les offres à relire | Le filtre remplace le tri « À relire d'abord » : sans cela une offre à relire n'apparaîtrait plus nulle part en tête |
| 2026-11-30 | Fin de validité comptée comme sur le PDF | Le client lit cette date ; un suivi qui en compterait une autre enverrait un message faux. Confirmé par Xavier l'après-midi : « c'est quand le PDF a été créé » |
| 2026-11-30 | « Classer sans réponse » à la main et « Réactualiser l'offre » (date du jour, puis « À renvoyer ») | Lecture de « il peut ensuite sans autre la classer » et de « à tout moment il peut la réactualiser » (X3), et de « régénérer la date ». À confirmer par Xavier |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `MAQUETTE-relances.html` | 3 | v1, contrôlée, en attente des réponses |
| `RECHERCHE-chiffres.md` | 1 | fait, recherche non exhaustive |
| `PLAN.md` | 4 | réécrit le 30.11 : contrat technique, dix lots, 46 heures |
| `_archives/PLAN-2026-11-28-provisoire.md` | 4 | l'ancien plan et ses deux sections de corrections |
| `SPEC.md` | 1 | écrit le 30.11, en attente de l'accord de Xavier |
| `MAQUETTE-relances-v2.html` | 3 | v2, remplacée par la v3 le 30.11 |
| `MAQUETTE-relances-v3.html` | 3 | v3, répondue par Xavier le 30.11 |
| `MAQUETTE-relances-v4.html` | 3 | v4, répondue le 30.11 ; référence visuelle du code, sauf ses sections X3 et X4, périmées (deux rappels, lundi et mercredi) |
| `MAQUETTE-page-suivi.html`, `MAQUETTE-page-suivi-img/` | 3 | brouillon de la page publique, refusé en l'état par Xavier le 30.11 ; à refaire après la validation de l'onboarding |
| `sources-maquette/` | 3 | sources des maquettes v3 et v4 et de la page (`batir_v4.sh` rebâtit la v4, `poser_page.py` pose la page), parcours et mesures |

## Preuves

### Phase 3 (maquette)

```
$ python scripts/inject_kit.py MAQUETTE-relances.html ; node scripts/check.js MAQUETTE-relances.html captures
bureau : largeur 1440/1440, images 0, cassées 0, kit oui
telephone : largeur 390/390, images 0, cassées 0, kit oui
OK.
```

« images 0 » : les seuls `<img>` sont les logos, marqués `data-no-zoom`. Premier passage en échec (« la page défile de côté », 601/390) : la grille avant / après laissait le téléphone s'élargir ; corrigé par `min-width: 0`, relancé.

```
$ node deborde.js MAQUETTE-relances.html captures parcours   (script du scratchpad, Chromium 1243)
largeur [390,[]]
1 depart   : À FAIRE AUJOURD'HUI 3 offres à relancer CHF 15 950 › 1 offre prête, pas envoyée CHF 3 900 › En attente : CHF 28 550 Mes chiffres
2 filtre   : 3 cartes
4 relancee : À FAIRE AUJOURD'HUI 2 offres à relancer CHF 7 500 › [...] | Relance notée. Prochain rappel dans 7 jours.
5 acceptee : Acceptée | CHF 5 200 signés.
6 refusee  : Refusée · trop cher
7 envoyee  : RIEN À RELANCER AUJOURD'HUI En attente : CHF 24 950 Mes chiffres
8 bilan    : Signé ce mois CHF 7 050 2 offres acceptées, dont 2 après une relance (CHF 7 050) En attente de réponse CHF 24 950 3 offres [...] Refusées 1 CHF 2 300 Offres acceptées, sur celles qui ont eu une réponse 2 sur 3
9 calc     : CHF 15 360 par an ; 9b (5 sur dix sans réponse) : CHF 19 200 par an
erreurs JS : aucune
```

```
$ grep -cP sur les trois formes du tiret long (cadratin, demi-cadratin, entité HTML), MAQUETTE-relances.html, grep de WSL
0
```

Non vérifié : la maquette sur un vrai téléphone ; Safari.

### Phase 3, deuxième tour (maquette v2, 2026-11-29)

```
$ python assembler_v2.py ; python scripts/inject_kit.py MAQUETTE-relances-v2.html ; node scripts/check.js MAQUETTE-relances-v2.html cap2
bureau : largeur 1440/1440, images 0, cassées 0, kit oui
telephone : largeur 390/390, images 0, cassées 0, kit oui
OK.
```

```
$ node parcours_v2.js MAQUETTE-relances-v2.html cap2   (script du scratchpad, Chromium 1243, clics réels)
0 depart : À FAIRE AUJOURD'HUI 4 · CHF 19 850 | compteur : 6 offres ce mois · CHF 28 550 en attente
A message : 4 touchers | Relance notée. Prochain rappel dans 7 jours.
A liste   : Relancée le 28.11 | À FAIRE AUJOURD'HUI 3 · CHF 11 400
A annuler : Sans réponse depuis 9 jours (inchangé attendu) | « Annuler » du téléphone | rien n'est noté
B appel   : 5 touchers | Appel noté. Dernier rappel 5 jours avant la fin de validité.
C accepte : 2 touchers | Acceptée le 28.11 Changer | Offre acceptée : CHF 12 600. Annuler
C annule  : Le client a répondu ? Acceptée Refusée
D modifie : Modifiée depuis l'envoi du 25.11 Renvoyer | bandeaux : 1
D renvoi  : 3 touchers | Offre renvoyée. Sans réponse, rappel dans 7 jours. | barre : Facturer Renvoyer Retour aux offres
E dictee  : 5 touchers | Offre envoyée. Sans réponse, rappel dans 7 jours.
F +7 j    : Samedi 5 décembre 2026 | à faire 4 | notif 1
F +14 j   : Samedi 12 décembre 2026 | à faire 3 | Valable encore 1 jour / Prête, pas envoyée | notif 1
F +21 j   : Samedi 19 décembre 2026 | à faire 2 | Dernier jour de validité | notif 1
F +28 j   : Samedi 26 décembre 2026 | à faire 0 | quatre offres « Sans réponse, classée » | notif 0
F +35 j   : Samedi 2 janvier 2027 | à faire 0 | notif 0
G refuse  : Refusée le 28.11 · trop cher Changer ; après prix modifié et renvoi : Envoyée aujourd'hui
H facture : Acceptée le 28.11 Changer
H chiffres: Signé CHF 10 300, 2 offres acceptées, dont 1 après une relance (CHF 1 850) ; En attente CHF 20 100, 3 offres
H par Plus: Mes chiffres
mobile    : largeur 390 / 390
erreurs JS : aucune
```

Premier passage du scénario F, avant la borne de 14 jours : « Prête depuis 39 jours, pas envoyée », à faire 1, notif 1 au 2 janvier ; et la date affichait « 2 janvier 2026 » (année écrite en dur, corrigée).

Non vérifié : un vrai téléphone, Safari, le lecteur d'écran ; le retour réel dans l'application après un appel (la démo le simule).

```
$ node cas_limites_v2.js MAQUETTE-relances-v2.html   (après le tour 2 du relecteur)
1 jour    : Mardi 15 décembre 2026 | Sans réponse depuis 20 jours Relancer
1 toast   : Relance notée. Prochain rappel dans 5 jours.
2 classee : Classée sans réponse le 03.12 Remettre en attente
2 rouverte: Validité dépassée le 02.12 | bandeaux : 0
2 lendemain: Validité dépassée le 02.12 | carte : Le client a répondu ? Acceptée Refusée
erreurs JS : aucune
```

### Phase 3, troisième tour (maquette v3, 2026-11-30)

```
$ python assembler_v3.py ; python scripts/inject_kit.py MAQUETTE-relances-v3.html ; node scripts/check.js MAQUETTE-relances-v3.html cap3
bureau : largeur 1440/1440, images 0, cassées 0, kit oui
telephone : largeur 390/390, images 0, cassées 0, kit oui
OK.
```

```
$ node parcours_v3.js MAQUETTE-relances-v3.html cap3   (clics réels, Chromium 1243 ; « avant » et « gauche » : le téléphone « Aujourd'hui »)
0 avant   : Prête / Prête / Prête / Prête / Prête / Prête
0 apres   : À relancer / À relancer / À envoyer / À relancer / Envoyée / Acceptée | rouges 4
0 apercu  : Depuis le 1er novembre Mes chiffres › Acceptées CHF 1’850 En attente de réponse CHF 28’550 CHF 1’850 acceptés après une relance
0 filtre  : afaire 4 cartes | À relancer / À relancer / À envoyer / À relancer
0 filtre  : envoyees 4 cartes | À relancer / À relancer / Envoyée / À relancer
0 filtre  : acceptees 1 cartes | Acceptée
0 filtre  : toutes 6 cartes | À relancer / À relancer / À envoyer / À relancer / Envoyée / Acceptée
A offre   : Sans réponse depuis 9 jours Enregistrée le 17.11.2026 Suivi › | bandeau : Où en est cette offre ? Acceptée Refusée Relancer
A message : 4 touchers | Relance notée. Prochain rappel dans 7 jours.
A liste   : Relancée
B appel   : 5 touchers | Appel noté. Dernier rappel 5 jours avant la fin de validité.
C accepte : 2 touchers | Offre acceptée : CHF 8’450.00. Annuler | Acceptée le 28.11 Enregistrée le 17.11.2026 Suivi › | bandeaux 0
C verrou  : Offre acceptée, verrouillée. Pour la corriger : « Suivi », puis « Remettre en attente ». | Ligne grisé : true
C2 calme  : 3 touchers | Offre acceptée : CHF 12’600.00. Annuler
C2 annule : Envoyée le 25.11 Enregistrée le 24.11.2026 Suivi ›
D modifie : Modifiée depuis l'envoi du 25.11 Renvoyer | bandeaux : 1
D renvoi  : 3 touchers | Renvoi noté. Rappel dans 7 jours si le client ne répond pas. Pas envoyée
D liste   : Envoyée
E envoi   : 4 touchers | Envoi noté. Rappel dans 7 jours si le client ne répond pas. Pas envoyée
E retire  : Envoi retiré. L'offre est de nouveau prête, pas envoyée.
E offre   : Prête depuis 4 jours, pas envoyée Enregistrée le 24.11.2026 | bouton : Générer l'offre CHF 3’900.00
E suivi   : 3 touchers | Envoi retiré. L'offre est de nouveau prête, pas envoyée. | Prête depuis 4 jours, pas envoyée Enregistrée le 24.11.2026
E relancee: lien « pas envoyée » présent : 0 (0 attendu : une relance est notée)
F renvoi  : 5 touchers | Renvoi noté, l'offre reste acceptée.
F liste   : Acceptée
F2 refus  : Refusée le 28.11, trop cher Enregistrée le 01.11.2026 Suivi › | bandeaux 0
F2 renvoi : Envoyée
G +7 j   : Samedi 5 décembre 2026 | rouges 4 | À relancer / À relancer / À envoyer / À relancer / Classée / Acceptée | courriel 1 | gauche : Prête
G +14 j   : Samedi 12 décembre 2026 | rouges 3 | À relancer / À relancer / À relancer / Prête / Classée / Acceptée | courriel 1 | gauche : Prête
G +21 j   : Samedi 19 décembre 2026 | rouges 2 | À relancer / À relancer / Classée / Prête / Classée / Acceptée | courriel 1 | gauche : Prête
G +28 j   : Samedi 26 décembre 2026 | rouges 0 | Classée / Classée / Prête / Classée / Classée / Acceptée | courriel 0 | gauche : Prête
G +35 j   : Samedi 2 janvier 2027 | rouges 0 | Classée / Classée / Prête / Classée / Classée / Acceptée | courriel 0 | gauche : Prête
H facture : Acceptée le 28.11 Enregistrée le 17.11.2026 Suivi ›
H chiffres: Acceptées après une relance CHF 1’850 1 offre restée sans réponse, relancée, puis acceptée Acceptées CHF 10’300 2 offres En attente de réponse CHF 20’100 3 offres Prêtes, pas envoyées CHF 3’900 1 offre Refusées ou sans réponse CHF 0 0 offre Part acceptée 2 sur 2 parmi les offres acceptées, refusées ou classées
H par Plus: Mes chiffres
I B offre : point rouge 1 | bandeaux 0
I B       : 3 touchers | Offre acceptée : CHF 8’450.00. Annuler
I C due   : panneau ouvert 1
I C       : 2 touchers | Offre acceptée : CHF 8’450.00. Annuler
I C calme : panneau ouvert 0
I C calme : 3 touchers
J gauche  : Envoyée le 19.11.2026 Enregistrée le 17.11.2026 | suivi 0 | bandeaux 0 | bouton : Facturer CHF 8’450.00
mobile    : largeur 390 / 390
erreurs JS : aucune
```

```
$ node mesure_v3.js ; node mesure_liste.js   (téléphone de la démo, 740 pixels de haut)
aujourd'hui, offre à relancer : première ligne à 344 px, lignes visibles sur 236 px
aujourd'hui, offre calme      : première ligne à 344 px, lignes visibles sur 236 px
A, offre à relancer : première ligne à 364 px, lignes visibles sur 122 px
A, offre calme      : première ligne à 364 px, lignes visibles sur 216 px
B, offre à relancer : première ligne à 422 px, lignes visibles sur 158 px
B, offre calme      : première ligne à 405 px, lignes visibles sur 175 px
C, offre à relancer : première ligne à 713 px, lignes visibles sur 0 px
C, offre calme      : première ligne à 404 px, lignes visibles sur 176 px
liste, aujourd'hui : première carte à 278 px
liste, avec le suivi : première carte à 397 px
```

Captures regardées : la démo à deux téléphones en clair et en sombre, les deux paires avant / après, les trois approches au calme et à 7 jours, « Pas envoyée », « Mes chiffres », l'accueil, les trois visuels, la page à 390 px.

Non vérifié : un vrai téléphone, Safari, le lecteur d'écran ; le retour réel dans l'application après un appel ou un partage (la démo les simule) ; la page du sondage HomeServe, lue par un sous-agent et pas par Claude.

### Phase 3, quatrième tour (maquette v4 et page publique, 2026-11-30)

```
$ sh sources-maquette/batir_v4.sh   (monter, retoucher, assembler, injecter le kit, check.js sur les deux pages)
MAQUETTE-relances-v4.html
bureau : largeur 1440/1440, images 0, cassées 0, kit oui
telephone : largeur 390/390, images 0, cassées 0, kit oui
OK.
MAQUETTE-page-suivi.html
bureau : largeur 1440/1440, images 4, cassées 0, kit oui
telephone : largeur 390/390, images 4, cassées 0, kit oui
OK.
```

Premier passage de la v4 en échec (« la page défile de côté », 431/390) : le courriel dessiné hors du téléphone dépassait ; corrigé par `box-sizing` et une largeur maximale, relancé. Second défaut trouvé par le parcours : le bouton « Ligne » grisé portait `aria-disabled`, que le test refuse de toucher ; l'attribut est retiré, le bouton ouvre la fenêtre du verrou.

```
$ node sources-maquette/parcours_v4.js MAQUETTE-relances-v4.html cap4   (clics réels, Chromium 1243 ; lignes coupées à 230 caractères)
0 gauche  : Prête / Prête / Prête / Prête / Prête / Prête
0 droite  : À envoyer / À relancer / À relancer / À relancer / Envoyée / Acceptée | jaune rouge rouge rouge - -
0 jour    : Lundi 30 novembre 2026 | courriel : De Dicta · lundi 30 novembre, 7 h 3 offres à relancer, 1 offre à envoyer (CHF 19’850) Salle de bain, rénovation · CHF 8’450 Mme Rochat · Sans réponse depuis 9 jours Cage d'escalie...
0 notif   : dans le téléphone 0 (0 attendu)
0 à faire : À envoyer / À relancer / À relancer / À relancer | jaune rouge rouge rouge
A offre   : onglet actif Offre | point rouge 1 | bandeau question 0 | état : Sans réponse depuis 9 jours Enregistrée le 19.11.2026
A message : 5 touchers | Relance notée. Dicta vous la rappelle dans 7 jours.
A liste   : À envoyer / À relancer / À relancer / Relancée / Envoyée / Acceptée
B accepte : 3 touchers | Offre acceptée : CHF 8’450.00. Annuler
B verrou  : Offre acceptée, verrouillée Mme Rochat · Salle de bain, rénovation · CHF 8’450.00 Votre client a accepté cette version : ses lignes et ses prix ne changent plus. Pour la corriger, remettez-la en attente. Une fois co...
B rouvre  : Offre remise en attente, de nouveau modifiable. | onglet Offre | état : Sans réponse depuis 9 jours Enregistrée le 19.11.2026
B ligne   : Offre acceptée, verrouillée
C facture : Cette offre n'est pas encore acceptée Mme Froidevaux · Façade nord, crépi · CHF 12’600.00 En la facturant, vous la notez comme acceptée : elle se verrouille et Dicta ne vous la rappelle plus. Accepter et facturer An...
C annule  : Envoyée le 27.11 Enregistrée le 26.11.2026
C accepte : Offre acceptée. La facture s'ouvre ici : écran existant, hors de cette démo. | Acceptée le 30.11 Enregistrée le 26.11.2026
C liste   : À envoyer / À relancer / À relancer / À relancer / Acceptée / Acceptée
D modifie : Modifiée depuis l'envoi du 27.11 Renvoyer | point jaune 1 | état : Modifiée depuis l'envoi Enregistrée le 30.11.2026
D liste   : À envoyer / À renvoyer / À relancer / À relancer / À relancer / Acceptée | jaune jaune rouge rouge rouge -
E prête   : onglets 0 (0 attendu : jamais envoyée)
E envoi   : 4 touchers | Envoi noté. Sans réponse de votre client, Dicta vous rappelle l'offre dans 7 jours. Pas envoyée
E retire  : Envoi retiré. L'offre est de nouveau prête, pas envoyée.
F Mardi 1er décembre 2026      | À envoyer / À relancer / À relancer / À relancer / Envoyée / Acceptée | jaune rouge rouge rouge - -
F Jeudi 3 décembre 2026        | À envoyer / À relancer / À relancer / À relancer / Envoyée / Acceptée | jaune rouge rouge rouge - - | COURRIEL : De Dicta · jeudi 3 décembre, 7 h 3 offres à relancer, 1 offre à envoyer (CHF 19’8...
F Vendredi 4 décembre 2026     | À envoyer / À relancer / À relancer / À relancer / À relancer / Acceptée | jaune rouge rouge rouge rouge -
F Lundi 7 décembre 2026        | À envoyer / À relancer / À relancer / À relancer / À relancer / Acceptée | jaune rouge rouge rouge rouge - | COURRIEL : De Dicta · lundi 7 décembre, 7 h 4 offres à relancer, 1 offre à envoyer (C...
F Jeudi 10 décembre 2026       | À envoyer / À relancer / À relancer / À relancer / À relancer / Acceptée | jaune rouge rouge rouge rouge - | COURRIEL : De Dicta · jeudi 10 décembre, 7 h 4 offres à relancer, 1 offre à envoyer (...
F Vendredi 11 décembre 2026    | À relancer / À relancer / À relancer / À relancer / Prête / Acceptée | rouge rouge rouge rouge - -
F Lundi 14 décembre 2026       | À relancer / À relancer / À relancer / À relancer / Prête / Acceptée | rouge rouge rouge rouge - - | COURRIEL : De Dicta · lundi 14 décembre, 7 h 4 offres à relancer (CHF 28’550) Salle de bain, ...
F Jeudi 17 décembre 2026       | À relancer / À relancer / À relancer / À relancer / Prête / Acceptée | rouge rouge rouge rouge - - | COURRIEL : De Dicta · jeudi 17 décembre, 7 h 4 offres à relancer (CHF 28’550) Salle de bain, ...
F Vendredi 18 décembre 2026    | À relancer / À relancer / À relancer / Prête / Classée / Acceptée | rouge rouge rouge - - -
F Lundi 21 décembre 2026       | À relancer / À relancer / À relancer / Prête / Classée / Acceptée | rouge rouge rouge - - - | COURRIEL : De Dicta · lundi 21 décembre, 7 h 3 offres à relancer (CHF 26’250) Salle de bain, rénovat...
F Jeudi 24 décembre 2026       | À relancer / À relancer / À relancer / Prête / Classée / Acceptée | rouge rouge rouge - - - | COURRIEL : De Dicta · jeudi 24 décembre, 7 h 3 offres à relancer (CHF 26’250) Salle de bain, rénovat...
F Lundi 28 décembre 2026       | À relancer / À relancer / À relancer / Prête / Classée / Acceptée | rouge rouge rouge - - - | COURRIEL : De Dicta · lundi 28 décembre, 7 h 3 offres à relancer (CHF 26’250) Salle de bain, rénovat...
F Mardi 29 décembre 2026       | À relancer / À relancer / Classée / Prête / Classée / Acceptée | rouge rouge - - - -
F gauche  : Prête / Prête / Prête / Prête / Prête / Prête
G suivi   : Plus valable depuis le 05.12
G message : Bonjour, mon offre du 4 novembre pour le ponçage et le vernis des volets était valable jusqu'au 4 décembre. Si le projet vous intéresse toujours, je la mets à jour volontiers. Meilleures salutations, Luc Morand
G relance : Relance notée. Sans réponse d'ici là, l'offre sera classée le 18.12. | Relancée le 06.12, sera classée le 18.12
G liste   : À envoyer / À relancer / À relancer / À relancer / Relancée / Acceptée
H classée : Classée sans réponse le 18.12 | historique : 18.12 Classée sans réponse, 14 jours après la fin de validité
H rouvre  : Offre remise en attente, de nouveau modifiable. | Plus valable depuis le 05.12 Enregistrée le 03.11.2026
mobile    : largeur 390 / 390
espaces   : 0 (0 attendu)
erreurs JS : aucune
```

```
$ node sources-maquette/vue_page.js MAQUETTE-page-suivi.html cap-page
calcul : Offres acceptées après une relance, en francs par an CHF 11’520 Environ 29 offres sans réponse par an. Si 1 sur 10 est acceptée après votre relance, cela fait environ 3 offres acceptées en plus.
calcul 20, 2 : Offres acceptées après une relance, en francs par an CHF 57’600 Environ 72 offres sans réponse par an. Si 2 sur 10 sont acceptées après votre relance, cela fait environ 14 offres acceptées en plus.
mobile : 390 | espaces : 0 | erreurs : aucune
```

Captures regardées : la démo en clair et en sombre, la liste jaune et rouge, les deux fenêtres (verrou, facturer), la fin sans réponse et son courriel, la vie d'une offre ; la page publique en tête (bureau et 390 px), ses sections « compte », « gestes », « enquêtes », « limites ».

Non vérifié : un vrai téléphone, Safari, le lecteur d'écran ; le retour réel dans l'application après un appel ou un partage ; la page publique dans le gabarit Twig du site (elle charge `public/css/site.css` par un chemin relatif, hors de l'application).

### Phase 1 (SPEC) et phase 4 (plan), 2026-11-30

Aucune commande ne prouve une SPEC. Le contrat technique du plan cite des chemins lus ce jour sur `72c58ca` :

```
$ grep -n 'offre_envoyee\|offre_facturer' config/routes.php
157: new Route('offre_envoyee', '/offres/{id}/envoyee', ['POST'], ... OffreControleur ... envoyee ..., Route::ARTISAN),
206: new Route('offre_facturer', '/offres/{id}/facturer', ['GET'], ... nouvelle ..., Route::ARTISAN),
209: new Route('offre_facturer_creer', '/offres/{id}/facturer', ['POST'], ... creer ..., Route::ARTISAN),
$ sed -n '250,251p' src/Http/Controleur/OffreControleur.php
$date = new \DateTimeImmutable($offre['modifiee_le'] ?? $offre['cree_le'], new \DateTimeZone('UTC'));
$valable = $date->setTimezone(new \DateTimeZone('Europe/Zurich'))->modify('+' . $r->validiteJours . ' days')->format('d.m.Y');
$ grep -n "Flash::dire" src/Http/Controleur/RangementControleur.php | head -1
34: Flash::dire($requete, 'annuler', ['action' => "/offres/{$offre['id']}/restaurer", 'texte' => Flash::cite($offre['titre']) . ' archivée']);
$ git fetch origin ; git log --oneline HEAD..origin/chantier-voix-offre | wc -l
0
```

Non vérifié dans le plan : le rendu du libellé du bouton d'un message avec action (`templates/base.html.twig`, ligne 36, lue par grep seulement) ; les outils de test `Jeu`, `Monde`, `Navigateur`, connus par leur nom.

### Phase 5, lots 0 à 7 (2026-11-30, soir)

- Suite complète avant tout changement : `OK (1727 tests, 14761 assertions)`. Après : `OK (1773 tests, 15315 assertions)`, PHPStan sans erreur. Tests nouveaux : `SuiviOffreTest` (18, calendrier jour par jour, minuit à Zurich), `SuiviOffreGestesTest` (12), `VerrouOffreTest` (5, les 20 routes d'écriture d'une offre refusent une offre acceptée), `ListeSuiviTest` (5), `RappelsOffresTest` (6, lundi et mercredi dès 7 h, une fois par jour).
- Tirets longs : 0 dans le code, les gabarits, les tests et ce dossier (`grep -rlP`).
- Recette locale par Playwright (base `offregen_relances_vue`, 390 px, clair et sombre) : ordre « À renvoyer, À envoyer, À relancer, … », partage simulé appelé une fois puis relance notée, fenêtre « Résultat de l'appel » ouverte après « Appeler », refus avec motif, ligne d'une offre acceptée qui ouvre le verrou, fenêtre « pas encore acceptée », « Mes chiffres ». Largeur 390 partout, aucune erreur JavaScript. Captures regardées.
- Commit `ecafa6d` poussé sur `chantier-voix-offre` après rebase sur `229f610`. Déployé par `outils/deployer-test.sh` depuis `~/offreGen-deploiement-relances` : « SONDE VERTE », `/sante` rend `ecafa6d`, migrations à jour ; cron `bin/rappeler-offres` posé (1 ligne).
- Courriels du test : `MESSAGERIE=smtp`, `COURRIELS_REDIRIGER_VERS` posé, fenêtre d'envoi réel fermée. Au premier passage du cron (lundi soir), un seul compte existant a des offres envoyées depuis plus de 7 jours (n° 16) : un courriel, redirigé.
- Compte de recette inventé sur le test : `suivi-recette@exemple.ch` (n° 44), mot de passe dans `~/.offregen-test-suivi-recette-compte` (WSL) ; huit offres, une par état ; téléphones des clients mis à 000 000 00 00. Recette en lecture seule sur le test : ordre des pastilles juste, onglet « Suivi » de l'offre 1 « À relancer », fenêtre de relance, « Mes chiffres », largeur 390, aucune erreur.
- Non vérifié : vrai iPhone (partage du message avec le PDF, retour d'un appel), Safari, lecteur d'écran.

### Retour du 2026-12-01

- Suite complète : `OK (1776 tests, 15347 assertions)` avant rebase, `OK (1802 tests, 15627 assertions)` après rebase sur `8dff411` ; PHPStan sans erreur ; tirets longs : 0 dans les fichiers touchés.
- Tests nouveaux ou changés : onglets avant l'envoi, deux panneaux dans la même page, « Je ne l'ai pas envoyée » depuis le suivi qui y reste, l'onglet « Suivi » même écran que l'offre (`MorceauxTest`), « Facturer » de l'aperçu par `/facturer/accepter`, « Modifier » après l'envoi.
- Recette locale par Playwright (base `offregen_relances_vue`, 390 px clair et sombre, 1280 px) : onglets à 0 px du haut après 639 px de défilement ; « Suivi », « Voir l'offre », retour du navigateur : 0 page chargée ; rechargement sur `/suivi` : panneau « Suivi » ouvert ; « Classer sans réponse » puis « Annuler » : état changé puis rendu, 0 page chargée ; aperçu après l'envoi : Modifier, Facturer (`/facturer/accepter`, fenêtre ouverte), Renvoyer, Retour aux offres ; aucune erreur JavaScript, aucune page plus large que l'écran. Captures regardées.
- Déployé : `9ee1b66` par `outils/deployer-test.sh` depuis `~/offreGen-deploiement-relances`, « SONDE VERTE », `/sante` rend `9ee1b66`. Lecture seule sur le test (compte n° 44) : « Suivi » de l'offre 134 ouvert sans page chargée, onglets sur l'offre 138 jamais envoyée, aperçu de la 137 avec Modifier et `/facturer/accepter`, aucune erreur.

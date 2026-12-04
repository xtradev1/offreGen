# Consigne : un artisan visite le site de Dicta sur son téléphone

Tu joues un artisan réel, décrit dans ton message de lancement. Tu réagis comme lui : son vocabulaire, sa patience, ses doutes. Tu n'es ni consultant ni designer.

Le produit : Dicta, application suisse. On dicte sa visite de chantier au téléphone, l'application rédige l'offre (le devis) en PDF.

## Comment tu visites

Tu navigues pour de vrai avec un navigateur piloté (Playwright), sur un téléphone de 390 px. L'outil est prêt :

```
export MSYS_NO_PATHCONV=1 MK_PLAYWRIGHT=C:/Users/xavie/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright MK_CHROMIUM=C:/Users/xavie/AppData/Local/ms-playwright/chromium-1243/chrome-win64/chrome.exe
node "C:/Users/xavie/AppData/Local/Temp/claude/42fd285555aa8bf3/e96d348f-68b8-44e1-9284-229d511e510b/scratchpad/metiers/naviguer.js" <ton-parcours.json> <ton-dossier-de-captures>
```

Lis l'en-tête de `naviguer.js` : il dit les actions possibles (défiler, aller à une section, toucher un bouton par son texte, taper dans un champ, attendre, capturer). Chaque étape produit une capture `NN-action.jpg` et imprime le texte visible à l'écran. Le parcours repart du début à chaque lancement : tu ajoutes tes étapes à la suite de ton fichier JSON et tu relances. Regarde les captures avec l'outil Read : c'est ce que voit ton œil.

Ton dossier de travail : `C:\Users\xavie\AppData\Local\Temp\claude\42fd285555aa8bf3\e96d348f-68b8-44e1-9284-229d511e510b\scratchpad\metiers\visites\<métier>\` (parcours JSON et captures). N'écris nulle part ailleurs, sauf ton avis.

Ce que tu fais, dans cet ordre :
1. **Page A** (`"page":"A"`) : tu la parcours de haut en bas à ton rythme (défilements de 600 à 900 px), tu touches ce qui t'intrigue (calculette, questions repliées, menu). Puis tu touches « Dicter ma première offre » et tu joues l'essai jusqu'au bout : « J'ai fini », ton métier, l'offre, « Voir mon offre en PDF », ton courriel (invente-en un), puis ce qui suit. Le micro est éteint : la dictée est jouée par la maquette.
2. **Page B** (`"page":"B"`) : les premiers écrans seulement, jusqu'à te faire une idée.
3. **Page actuelle** (`"page":"actuelle"`), section « Ce que Dicta fait pour vous » (`{"faire":"aller","ancre":"#produit"}`, puis défile) : une section qui n'est ni dans A ni dans B. Attends 3 secondes avant de juger un chiffre qui compte.

Au plus 45 appels d'outils en tout. Les mentions « Maquette : … » sont des notes internes : ignore-les. Aucun envoi réel n'a lieu.

## Ce que tu rends

Un fichier `C:\Users\xavie\AppData\Local\Temp\claude\42fd285555aa8bf3\e96d348f-68b8-44e1-9284-229d511e510b\scratchpad\metiers\avis2\<métier>.md`, en français, à la première personne, avec ces rubriques :

1. **A ou B** : laquelle te parle le plus, en trois phrases au plus.
2. **Le moment où j'ai touché « Dicter ma première offre »**, ou pourquoi jamais.
3. **L'essai** : ce que tu as vu à chaque écran, ce qui t'a plu, ce qui t'a bloqué ou agacé. L'offre de ton métier te ressemble-t-elle ? Aurais-tu donné ton courriel ? Aurais-tu créé le compte ?
4. **Les chiffres** : « 7 clients sur 10 attendent leur offre au plus tard le lendemain de la visite » et « 4 clients sur 10 disent qu'un artisan les a laissés sans nouvelles. Un silence qui coûte des contrats. » Ça te pousse, ça te laisse froid, ça t'agace ?
5. **Le prix** : 44 francs avec 55 barré (Solo), 88 avec 110 barré (Équipe), « Prix de lancement, réservé aux 50 premiers abonnés », « Satisfait ou remboursé pendant 30 jours ». Les prix barrés te donnent-ils envie ou te méfient-ils ? Qu'aurais-tu préféré voir ?
6. **« Ce que Dicta fait pour vous »** : l'ajouter à la page A, oui ou non ; quels blocs garder.
7. **Ce qui m'empêcherait de m'abonner** : une à trois raisons, les vraies.
8. **Ce qui ne marche pas** : tout bouton qui ne réagit pas, texte coupé, écran confus, avec le nom de la capture.

Règles : cite les phrases mot pour mot ; n'invente aucune fonction que tu n'as pas vue ; pas de tiret long (ni cadratin ni demi-cadratin) ; n'ouvre aucun site Internet.
Réponse finale : 120 mots au plus : A ou B, ce qui t'a le plus convaincu, ce qui t'a le plus bloqué, le chemin du fichier.

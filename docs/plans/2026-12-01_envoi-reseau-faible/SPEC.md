# Envoi des dictées sur un réseau faible

Chantier ouvert le 2026-12-01 à la demande de Xavier, après le diagnostic des envois lents.

## 1. Problème

Constaté sur la base et les journaux du test le 2026-12-01 (57 dictées chronométrées du 24.11 au 01.12) :

- 51 envois sur 57 durent moins de 0,5 s ; le travail du serveur prend 0,05 à 0,15 s.
- Trois envois durent 13 à 30 s, tous depuis le même iPhone sur un réseau mobile ou par le relais privé d'iCloud :

| Dictée | Heure (locale) | Taille | Audio | `envoi` (téléphone) | `reception` (serveur) | Écart dans l'access.log |
|---|---|---|---|---|---|---|
| 86 | 01.12 19:10 | 401 Ko | 63 s | 14,4 s | 30,2 s | 30 s (19:10:14 à 19:10:44) |
| 94 | 01.12 20:10 | 404 Ko | 64 s | 8,4 s | 14,5 s | 15 s |
| 53 | 27.11 12:00 | 476 Ko | 76 s | 7,2 s | 12,7 s | 13 s |

- La cause est le réseau : aucune autre requête de la session ne tenait le verrou, le journal de PHP-FPM ne porte aucun avertissement, l'offre était prête 6 s après l'arrivée du fichier. 13 Ko/s, c'est un réseau mobile très faible.
- Le chronomètre (sous-chantier 31) se trompe de trois façons :
  1. le téléphone date la fin de l'envoi à `xhr.upload` `load` ; Safari le déclenche quand les octets quittent sa mémoire, pas quand ils arrivent (14 s annoncées, 30 s réelles) ;
  2. sa SPEC suppose que PHP ne démarre qu'une fois le fichier arrivé ; sur le test, `reception` (depuis `REQUEST_TIME_FLOAT`) contient le transfert, puisqu'elle égale l'écart de l'access.log ;
  3. la colonne « Envoi » du rapport additionne `envoi` et `reception`, qui se chevauchent : 44,6 s affichées pour la dictée 86 au lieu de 30.
- Le débit d'envoi n'est mesuré nulle part, et l'artisan ne sait pas pourquoi il attend : l'écran montre un pourcentage qui avance ou se fige, sans un mot.
- L'iPhone enregistre à environ 51 kbit/s (401 Ko pour 63 s ; 571 Ko pour 90 s) alors que l'application demande 32 kbit/s (`public/js/app.js:1080`). Le Pixel 7 enregistre à environ 18 kbit/s.
- La dictée part en un seul fichier, à la fin. Pourtant l'enregistreur la découpe déjà en morceaux d'une seconde (`rec.start(1000)`) et les range à l'abri dans le téléphone (sous-chantier 27).

## 2. Utilisateurs

- L'artisan qui dicte avec le micro de l'application, sur un téléphone, souvent sur un chantier.
- Xavier (rôle administrateur), qui lit la page des dictées du chronomètre.

## 3. Périmètre

### A. Chronomètre juste

- A1. Le serveur sépare sa réception en deux durées : le transfert (de `REQUEST_TIME_FLOAT` au début du script, temps où PHP lit le corps) et le traitement (du début du script à la réponse). À prouver d'abord sur le test, envoi bridé par `curl --limit-rate`.
- A2. Le téléphone mesure l'attente vue par l'artisan : du début de l'envoi à l'arrivée de la réponse (`xhr` `load`), plus `xhr.upload` `load`.
- A3. Le débit d'une dictée = taille / transfert, en Ko/s, enregistré avec elle.
- A4. La page des dictées : la colonne « Envoi » montre l'attente réelle, sans double compte ; une colonne « Débit » ; les statistiques de la période donnent le débit médian et le 10e centile (les plus lents), et les dictées sous le seuil de réseau lent sont marquées.
- A5. Les dictées déjà mesurées gardent leurs chiffres ; le rapport dit lesquelles ont été mesurées à l'ancienne.

### B. « Réseau lent » pour l'artisan

- B1. Pendant l'envoi, quand la réponse n'est pas arrivée au bout de 3 s, l'écran d'envoi affiche : « Réseau lent : l'envoi peut durer un peu plus longtemps. » (mots de Xavier), puis « Votre dictée est gardée sur ce téléphone. »
- B2. Le seuil se fonde sur le temps écoulé, pas sur `navigator.connection` : Safari ne le fournit pas, et la progression de `xhr.upload` ment sur iPhone (section 1).
- B3. Le message disparaît dès que l'envoi aboutit. Un échec garde le message d'échec actuel.

### C. Envoyer pendant qu'on parle

- C1. Pendant l'enregistrement au micro, le téléphone envoie les morceaux déjà enregistrés par paquets de quelques secondes. Au moment de « Terminer », il ne reste que les dernières secondes à envoyer.
- C2. Le serveur range les paquets d'une dictée en cours, hors de `public/`, par artisan. À la fin, il assemble le fichier, le valide par son contenu (`ValidateurAudio`), applique les plafonds (démo, essai, durée) et crée l'enregistrement comme `/import` aujourd'hui. Même réponse, même suite à l'écran.
- C3. Repli sans perte : si un paquet échoue (réseau coupé, refus), le téléphone continue d'enregistrer, et à la fin il envoie le fichier entier par `/import`, comme aujourd'hui. L'abri garde toujours tout.
- C4. Un paquet renvoyé deux fois n'est rangé qu'une fois (numéro de paquet). Une dictée commencée et jamais finie est purgée après 24 h par le cron de purge existant.
- C5. Une dictée continuée « à la suite » (jusqu'à 5 parties) suit la même voie, partie par partie.
- C7. **La transcription (Whisper) ne part qu'une fois la dictée validée par l'artisan (« Terminer ») ET tous ses paquets reçus et assemblés** (Xavier, 2026-12-01 : « C'est important »). Avant cela, aucun appel à Infomaniak, aucun enregistrement créé, aucune entrée dans la file du cron. Un paquet manquant à la validation : le serveur le réclame, ou le téléphone repasse par `/import` (C3) ; jamais de transcription d'une dictée incomplète.
- C6. Pendant l'enregistrement, rien ne change à l'écran tant que tout va bien. Si les paquets prennent du retard (plus de 10 s de dictée en attente), le message de B1 apparaît.

### D. Fichier plus léger, sur tous les téléphones

Objectif (Xavier, 2026-12-01) : une dictée de 30 minutes doit partir en une à deux minutes au plus après « Terminer », même sur un réseau faible. Avec C, il faut pour cela que le réseau suive le rythme de l'enregistrement ; plus le fichier est léger, plus le réseau peut être faible.

- D1. Mesurer d'abord : enregistrement mono (`channelCount: 1`) et 24 kbit/s demandés ; débit obtenu (taille / durée) sur l'iPhone de Xavier et sur un Android.
- D2. Si Safari ne respecte pas la consigne (constaté : 32 demandés, environ 51 obtenus), encoder nous-mêmes dans le téléphone : capter le son brut et l'encoder en Opus à 16 à 24 kbit/s par un encodeur en WebAssembly. Le débit devient le même sur tous les téléphones. Nouvelle dépendance à justifier dans le roadmap.
- D3. Retenir un réglage seulement si la transcription reste aussi bonne : mêmes dictées, comparées sur le banc existant, à 16, 24 et au débit actuel.

## 4. Hors périmètre

- WebCodecs pour encoder : pas disponible partout ; D2 passe par un encodeur en WebAssembly.
- Un réseau coupé pendant longtemps : aucun réglage ne l'accélère. La dictée reste à l'abri et part au retour du réseau (existant).
- Découper l'import d'un fichier choisi dans le téléphone : il est déjà entier au départ ; l'envoi bridé y reste visible grâce à B.
- Prévenir Xavier par courriel quand le débit est faible : la page des dictées suffit pour la période de test.
- La production : ce chantier se recette sur le test.

## 5. Critères de succès

- Sur le test, un envoi bridé à 10 Ko/s par `curl --limit-rate` donne, sur la page des dictées, un transfert et un débit à 10 % près de la réalité, et aucune double durée.
- Sur l'iPhone de Xavier, en réseau faible (ou bridé par le conditionneur réseau d'iOS, réglage développeur « Network Link Conditioner », profil « Edge » ou « 3G »), une dictée d'une minute : « Réseau lent » s'affiche à 3 s, et l'attente après « Terminer » tombe sous 5 s (contre 13 à 30 s aujourd'hui).
- Une dictée de 30 minutes sur un envoi bridé à 13 Ko/s (le réseau de la dictée 86) : l'attente après « Terminer » reste sous 2 minutes, et sous 10 s si le débit de D est atteint.
- Une dictée abandonnée sans « Terminer » (paquets reçus, jamais validée) : aucune étape de transcription dans `dictee_etape`, aucun appel dans `app.log`, purgée après 24 h. Une validation avec un paquet manquant : aucune transcription tant que le paquet n'est pas arrivé. Les deux prouvés par un test.
- Couper le réseau au milieu d'une dictée, le remettre, terminer : l'offre arrive, sans perte, sans doublon.
- Les tests de l'import actuel restent verts ; l'import d'un fichier ne change pas.

## 6. Contraintes

- `CODING_RULES.md`, `docs/SECURITE.md` (l'import audio est une surface sensible : type par le contenu, taille, rangement hors de `public/`, isolation par artisan), `docs/DEPLOIEMENT.md` (migrations additives).
- À réutiliser : l'abri (`abri` dans `public/js/app.js`), `ValidateurAudio`, `StockageAudio`, les plafonds de `ImportControleur::envoyer`, `dictee_etape` et `RapportDictees`, le cron de purge, la clé de dictée (`cle`) qui évite déjà les doublons.
- Aucun changement de l'horloge : le serveur n'utilise jamais l'heure du téléphone (D6 du sous-chantier 31).
- Les mots du message B1 sont ceux de Xavier.

## 7. Risques et points à trancher

1. **Ordre et ampleur.** C est le seul remède à l'attente ; c'est aussi le plus gros morceau (un nouveau point d'envoi, une surface sensible). Proposition : A et B d'abord, livrés et déployés seuls ; C ensuite ; D en parallèle, puisqu'il ne demande qu'une mesure sur l'iPhone de Xavier.
2. **Morceaux de MediaRecorder.** Seul le premier morceau porte l'en-tête du fichier ; mis bout à bout, ils redonnent le fichier (c'est ce que fait déjà l'abri). Non prouvé pour le MP4 de Safari côté serveur : à prouver au lot 1 de C avec un vrai fichier d'iPhone, avant d'écrire le reste.
3. **Débit pendant la dictée.** Si le réseau est plus lent que l'enregistrement (moins de 6,4 Ko/s pour un iPhone à 51 kbit/s, moins de 2 Ko/s à 16 kbit/s), le retard s'accumule quand même ; C le réduit sans le supprimer. D abaisse précisément ce seuil.
3 bis. **Encodeur maison (D2).** Plus de calcul dans le téléphone pendant 30 minutes (batterie, chaleur), et l'abri doit ranger le même format. À mesurer sur l'iPhone avant de le généraliser.
4. **Le seuil de 3 s.** Les envois normaux durent 0,1 à 0,3 s, un fichier de 1,3 Mo sur un bon réseau mobile 2 s. 3 s ne devrait pas crier au loup ; à revoir après une semaine de mesures.
5. **Apache ou nginx devant PHP.** A1 suppose que le test fait lire le corps par PHP pendant le transfert (constaté) ; la production est sur le même serveur Cloud, mais à vérifier au premier déploiement.
6. **Données des testeurs.** La mesure D se fait sur une dictée d'essai de Xavier, pas sur celles des testeurs.

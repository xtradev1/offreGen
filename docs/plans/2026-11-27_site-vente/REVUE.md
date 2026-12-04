# REVUE : le site de vente branché sur l'application

Phase 7, 2026-12-03. Revue lourde : le diff touche l'envoi d'audio public, la création de compte et l'envoi de
courriels, trois surfaces sensibles du profil. Trois lentilles `route-heavy` (Opus) indépendantes, en lecture seule,
sur la copie `~/offreGen-vente-code` : sécurité (avec `owasp-security`), correction, régression. Chaque trouvaille est
vérifiée dans le code avant d'être retenue. Le verdict est de moi.

Verdicts : `retenu` (corrigé, avec son test quand un test peut le dire), `écarté` (raison technique), `hors périmètre`
(versé ici pour plus tard), `à Xavier` (décision de produit).

## Sécurité

| Trouvaille | Gravité | Verdict | Suite |
|---|---|---|---|
| Un seul essai envoyait son PDF à autant d'adresses qu'on voulait : la limite comptait l'adresse courante de l'essai, que chaque envoi réécrivait | critique | retenu | journal des envois (`essai_site_courriel`) ; 2 par essai, 3 par adresse, 6 par adresse IP, vérifiés après l'écriture ; `testUnEssaiNEnvoieSonOffreQueDeuxFois` |
| Le témoin gardait l'accès à l'offre, au PDF et au catalogue après la création du compte, pendant 30 jours | haute | retenu | `EssaisSite::visiteur` exige un compte de visiteur ; `etat` ne rend plus que « compte créé » ; tests des deux chemins de création |
| Compte ouvert au nom d'un tiers, session ouverte sans courriel confirmé ; l'adresse est prise 30 jours | haute | corrigé le 03.12, sur décision de Xavier | le compte ne se crée que par le lien du courriel, avec l'adresse qui l'a reçu ; `/essai/compte` retirée ; tests `testUnLienNeVautQuePourLAdresseQuiLARecu`, `testUnEnvoiDepasseParUneAdresseCorrigeeNePartPas`, `testLOffrePartEnPdfAvecLeLienDuCompte` |
| Limites lues avant l'écriture : une rafale dépassait les limites par adresse IP | moyenne | retenu | place réservée puis comptée (`reserver`, `oublier`, `noterMetier`, `annulerMetier`) |
| Un hachage Argon (64 Mo, 50 ms) à chaque dictée pour un mot de passe que personne n'utilise | basse | retenu | compte de visiteur sans hachage (`mot_de_passe = '*'`) ; test : la connexion échoue |
| Aperçu du PDF sans limite, deux rendus à chaque demande | moyenne | retenu | 40 aperçus par essai (`apercus`), puis 429 ; `testLApercuDuPdfEstCompte` |
| Empreinte de l'adresse IP réversible (SHA-256 sans clé) | basse | retenu | HMAC avec une clé du site (`Conteneur::cleEmpreintes`) ; test |
| IPv6 : la limite par adresse disparaît dans un préfixe /64 | à vérifier | retenu | empreinte du préfixe /64 ; `testUneAdresseIpv6ComptePourSonPrefixe` |
| Témoin sans `Secure` si la requête ne se sait pas en HTTPS derrière le proxy | à vérifier | retenu | `Secure` d'après `APP_URL`, comme le témoin de session |
| Proxy : toutes les requêtes vues sous une seule adresse | à vérifier | écarté | lu sur le test le 03.12 : 15 adresses distinctes au journal des connexions, IPv6 comprises, aucune adresse privée |
| Un audio de 2 Mo à bas débit dure jusqu'à 30 minutes ; la durée n'est pas mesurée par le serveur web | moyenne | hors périmètre | `ffprobe` ne tourne pas sous le serveur web d'Infomaniak (revue H1 du 18.11) ; le script demande 32 kbit/s ; le coût reste borné par 600 envois par jour. À mesurer : coût d'une minute de transcription |
| La limite par navigateur tombe si le témoin est effacé | moyenne | écarté | connu et écrit dans `docs/SECURITE.md` : restent les limites par adresse IP et par jour |
| L'empreinte change à minuit UTC : 9 envois à 23 h 59, 9 à 0 h 00 | basse | écarté | accepté : la limite par jour en tout tient, elle |
| 30 créneaux, 3 réservations par adresse IP : dix adresses bloquent cinq jours de démonstrations | basse | hors périmètre | première version de l'agenda ; Xavier voit chaque réservation par courriel |
| Le refus « un compte existe déjà » dit qu'une adresse a un compte | basse | écarté | même réponse que `DemoControleur` depuis le lot 13 |
| Sans messagerie réelle, le lien du mot de passe part dans la réponse | basse | écarté | voulu pour un site sans courriels, comme `DemoControleur` ; le test et la production envoient par SMTP |

Ce qui tient, d'après la lentille : isolation par la `Portee`, SQL paramétré, HTML des courriels échappé, `esc()` sur
toute donnée du serveur dans `essai.js`, CSRF sur tout POST, pas de fixation de session, lien `/d/` à usage unique.

## Correction

| Trouvaille | Gravité | Verdict | Suite |
|---|---|---|---|
| Après une dictée ratée, toucher un métier menait à l'écran d'attente, sans fin | bloquant | retenu | l'échec reste affiché, le toucher est sans effet, l'attente revient à l'écran du métier |
| « Ouvrir Dicta » rechargeait la page de vente une fois la session expirée | gênant | retenu | sans adresse rendue par le serveur, le bouton mène à `/connexion` |
| Plus et moins arrondissaient la quantité (12,5 plus 1 donnait 14) | gênant | retenu | le pas s'ajoute sans arrondir |
| Double toucher sur « Recommencer » : deux micros ouverts, un seul relâché | gênant | retenu | chaque demande de micro porte un numéro, une demande périmée relâche son flux |
| Un échec de transcription coûtait un essai | gênant | retenu | une dictée en échec ne compte plus ; `testUneDicteeEnEchecNeCoutePasUnEssai` |
| « Garder » lisait le prix courant du produit, qu'une autre ligne du même envoi venait de changer | mineur | retenu | lecture du prix d'exemple du produit |
| Une correction faite pendant l'envoi ne repartait pas | mineur | retenu | numéro de version des corrections |
| Réponses périmées : l'échec d'une dictée refaite coupait la nouvelle ; un suivi coupé se relançait | mineur | retenu | numéro de dictée, jeton de suivi |
| Témoins bloqués : le suivi tournait sans fin | soupçon | retenu | six réponses sans essai arrêtent le suivi, avec un message |
| « 1'200 » lu comme 1 franc | soupçon | retenu | apostrophes et espaces retirées avant la lecture |
| `essai_site` gardait les adresses de courriel après la suppression du compte | mineur | retenu | purge nocturne (`bin/supprimer-demos`) ; `testLesEssaisSansCompteSontPurgesAvecLeurAdresse` |
| `essais()` filtrait sur `metier_le` sans index | mineur | retenu | index ajouté à la migration |
| Prix tapé sur une ligne sans produit relu comme « exemple » | mineur | hors périmètre | la ligne garde son prix ; seul le titre du courriel (« Mettez vos prix ») en dépend |
| Choix du métier pendant que le traitement rend son verrou : l'offre attend le cron, une minute au plus | mineur | écarté | fenêtre de quelques millisecondes, rattrapée par le cron |
| Champ de quantité avec une virgule, toucher sur la marge de la fenêtre | soupçon | hors périmètre | à regarder à la recette sur iPhone |
| Jours fériés proposés à la réservation (25.12, 1.1) | mineur | à Xavier | décision de produit |
| Écarts au plan : `/essai/etat` en 200 « aucun », suite `/offres/N`, route `POST /essai` retirée, tests regroupés | mineur | retenu | `PLAN.md` corrigé |

Ce qui tient, d'après la lentille : une dictée d'artisan n'est jamais retenue ; le cron reprend après le choix du
métier ; le prix dicté reste à trancher quand seule la quantité change ; une ligne retirée revient ; le total de
l'écran égale celui du PDF ; fuseau, heure d'été, week-end et créneau en double du contact.

## Régression

| Trouvaille | Gravité | Verdict | Suite |
|---|---|---|---|
| La page de confidentialité disait « Dicta ne pose aucun autre cookie » | gênant | retenu | paragraphes ajoutés, marqués « à relire avant publication » ; à Xavier et au juriste (Origin 463) |
| L'audio d'un visiteur n'était effacé qu'avec son compte, alors que la SPEC dit « dès que l'offre est prête » | gênant | retenu | effacé à la première lecture de l'offre prête ; `testLAudioEstEffaceQuandLOffreEstPrete` |
| `public/index.php` : `mp4` absent de la liste du serveur local, dite identique à `.htaccess` | gênant | retenu | ajouté |
| `config/metiers-site.json` absent : erreur 500 sur toutes les routes, `/sante` comprise | gênant | retenu | fichier absent : la page reste servie sans adresses par métier ; fichier faux : arrêt, vu par les tests |
| Retour arrière sur base migrée : l'ancien cron rédigerait les dictées en attente ; l'ancien `LiensAcces` prendrait un lien `demo_site` pour un lien de mot de passe | gênant | hors périmètre | à écrire au retour arrière du roadmap avant le déploiement |
| `/admin/dictees` montre les dictées de visiteur, celles abandonnées restent « transcrit » 30 jours | mineur | hors périmètre | suivi des essais dans l'administration (Origin 464) |
| `PresentationTest` : toute balise `<a>` était exemptée, un `href="javascript:"` serait passé | mineur | retenu | seuls `/`, `#` et `https://` sont permis |
| Pas de règle de cache pour `mp4` | mineur | hors périmètre | à régler avec la vidéo définitive |
| Captures de la relecture qui citent une vidéo absente | mineur | hors périmètre | autre session |

Sans casse constatée, preuves à l'appui du relecteur : file de traitement (un seul appelant par requête modifiée),
listes de l'administration (`suivi`, `demosARappeler`, `chiffres`), lien `demo_site`, références à l'ancien formulaire
(aucune), service worker, sonde d'exposition, doublures de messagerie, `NoyauTest` et `IsolationRoutesTest`.

## Contrôle des relecteurs

Trois agents sur Opus, hors compteur des erreurs de délégation. Vérifié par moi avant de retenir : la limite des
courriels (lue dans `noterCourriel`), l'accès après création (lu dans `visiteur` et `corriger`), l'impasse du script
(lue dans `choisir` et `echecDictee`), l'arrondi des boutons, l'absence de `mp4` dans `index.php`. Une trouvaille
fausse : « réservation un samedi » donnée comme non testée, alors que `ContactSiteTest` la couvre.

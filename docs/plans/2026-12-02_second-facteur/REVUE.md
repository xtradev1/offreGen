# REVUE : second facteur des comptes d'équipe

2026-12-02. Surface sensible (authentification, droits) : revue lourde, quatre relecteurs Opus indépendants en lecture seule (correction, sécurité, régression, OWASP avec la skill `owasp-security`), sur le diff de `~/offreGen-2fa` contre `5e82fcf`. Rapports bruts : `scratchpad/revue/*.md` de la session (non versionnés). Chaque trouvaille retenue a été vérifiée dans le code avant correction ; chaque correctif a son test, et deux correctifs ont été cassés exprès pour voir leur test échouer.

| Trouvaille | Lentilles | Gravité | Verdict | Suite |
|---|---|---|---|---|
| Témoin `dicta_appareil` sans `Secure` : rien n'appelle `Response::prepare` (`public/index.php` envoie la réponse directement) | correction, sécurité, OWASP | important | retenu | `Secure` tiré de `APP_URL`, comme le témoin de session ; test (mutation attrapée) |
| Un artisan promu membre alors qu'il est connecté garde sa session et entre dans l'administration sans code | correction, sécurité | important | retenu | `DepotEquipe::rattacher` fait avancer `version_session` ; test (mutation attrapée) |
| Allumer l'interrupteur ou soumettre de nouveau un compte laisse ouvertes les sessions entrées au mot de passe seul | sécurité | important | retenu | `basculer(true)` ferme les sessions d'équipe non dispensées, `dispenser(false)` celles du compte ; tests. Rallumé par SQL, les sessions restent : écrit dans `DEPLOIEMENT.md` |
| `codeExige()` ne demandait pas de code à un administrateur sans clé installée | correction, sécurité, OWASP | important | retenu | condition retirée : sans clé, le droit ne se donne pas ; test |
| Deux installations en parallèle : la seconde écrase la clé et les codes de la première | correction, sécurité, OWASP | important | retenu | écriture conditionnelle (`second_facteur_cle IS NULL`) dans une transaction avec les codes ; contrôle dans le contrôleur ; test |
| Changer de téléphone ne ferme ni les autres sessions ni les appareils retenus | sécurité, OWASP | important | retenu | appareils oubliés, autres sessions fermées, la session courante gardée ; tests |
| Le mot de passe juste est noté « connexion réussie » avant le code | sécurité, OWASP | mineur | retenu | noté à l'ouverture réelle de la session ; test |
| Bandeau `role="alert"` sur toutes les pages d'un administrateur : deux tests d'`EquipeTest` qui cherchent `role="alert"` passaient pour de mauvaises raisons | régression | important | retenu | bandeau en `role="status"` ; test |
| Le panneau « Donner le droit » s'ouvre sur n'importe quelle erreur de la fiche | régression | mineur | retenu | ouvert sur sa seule erreur ; test |
| Formulaire du droit périmé ou envoyé deux fois : faux courriel, faux « code incorrect » | correction | mineur | retenu | rien ne se passe si le droit est déjà celui demandé ; test |
| `basculer` annonce un succès quand la ligne de l'interrupteur manque | correction, OWASP | mineur | retenu | rend `false`, la commande le dit (code 1) ; test |
| Les dix nouveaux gestes s'affichent « Geste de l'équipe » sur la fiche d'un artisan | régression | mineur | retenu | libellés ajoutés |
| `ext-sodium` absent de `composer.json` | régression | mineur | retenu | ajouté ; sodium vérifié sur le serveur de test (`php-8.5 -m`) |
| `oublierExpires` jamais appelé | correction | mineur | retenu | supprimé |
| Tests trop étroits : le « lien d'oubli » passait par le lien d'accès ; aucun nouveau membre jusqu'à l'installation | correction | mineur | retenu | deux tests ajoutés |
| Commentaire faux dans `BaseDeTest` | régression | mineur | retenu | corrigé |
| Cinq codes faux depuis une adresse IP bloquent 15 minutes toutes les connexions de cette adresse | régression | important | écarté | conforme au SPEC 11 (les codes faux comptent dans le frein) et au comportement déjà en place pour les mots de passe |
| Remettre à zéro le second facteur d'un autre administrateur ne demande pas de code | sécurité, OWASP | important | retenu (Xavier, 02.12) | code de l'auteur, puis confirmation par la personne depuis un courriel, pour tout compte de l'équipe (le retrait préalable du droit administrateur aurait contourné une règle propre aux administrateurs) |
| Force brute du code avec le mot de passe connu : environ 41 % en un an au rythme du frein ; compteur non atomique ; aucune alerte après des codes faux | sécurité, OWASP | important | retenu (Xavier, 02.12) | blocage par paliers compte par compte (3 codes 5 minutes, 5 codes 15 minutes, puis plus) et courriel à chaque palier, copie à Xavier |
| Codes de secours en HMAC rapide plutôt qu'en hachage lent | OWASP | mineur | écarté | 50 bits et clé du `.env` : une copie de la base seule ne suffit pas |
| Pas de version de la clé du coffre (rotation) | OWASP | mineur | hors périmètre | rotation = remise à zéro de chaque compte, écrite dans `DEPLOIEMENT.md` |
| Couper l'interrupteur ne laisse pas de trace | OWASP | important | écarté | un changement par SQL n'en laisse jamais ; `change_le` garde la date du dernier changement |
| La clé neuve d'installation est perdue après 10 minutes | correction | mineur | écarté | on rescanne un nouveau QR code ; rien n'est écrit en base avant le premier code |
| Une attente en cours ignore un interrupteur coupé entre-temps | correction | mineur | écarté | « Se déconnecter » puis le mot de passe suffit |
| Pas de case « se souvenir » sur l'écran du code de secours | correction | mineur | écarté | absente de la maquette validée (e4) |
| Le filtre de `apres` laisse passer `/\exemple.com` | sécurité | mineur | écarté | `apres` ne vient que du serveur |
| Base de test non migrée : `vider()` échoue sans dire « migration » | régression | mineur | écarté | sans effet sur le déploiement, qui reconstruit sa base |
| Poste partagé : `/connexion` renvoie au code pendant 10 minutes | régression | mineur | écarté | « Se déconnecter » sur l'écran du code |

Vérifié sans défaut par les relecteurs : pas de fixation de session ; l'attente seule n'ouvre aucune page ; CSRF sur tous les POST ; aucun membre n'agit sur un autre compte ; rejeu atomique ; comparaisons à temps constant ; `qr|raw` sans texte injecté ; courriels sans code ni clé ; les six appelants d'`ouvrirSession` ; migration additive, retour arrière sûr ; `fluide.js` et le service worker ne touchent pas les nouveaux écrans.

Preuves après correction : suite complète `OK (1936 tests, 16293 assertions)`, PHPStan `[OK] No errors`. Mutations : sans le correctif de la promotion ou du `Secure`, leurs tests échouent (`Tests: 2, Failures: 2`), et passent une fois le code rétabli.

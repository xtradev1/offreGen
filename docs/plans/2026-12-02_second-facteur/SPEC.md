# SPEC : second facteur des comptes d'équipe et chemins de réinitialisation

Décisions de Xavier du 2026-12-02 (roadmap, commits `03beee6` et `5e82fcf`) : « A, avec l'appareil retenu 60 jours » ; « il faut pouvoir réinitialiser […] il faut le faire ».

Réponses de Xavier au gate intention, 2026-12-02, telles quelles :

```
1 oui, 2 oui, 3 dans ce chantier Il faudra juste être sûr qu'en production ça marche. Parce que j'aimerais que le test et la production soient vraiment proches. Quitte à la limite à pouvoir pour les comptes de test enlever cet aspect du mot de passe et qui fonctionne sans mot de passe. De toute façon, j'ai accès à la base et puis je peux à tout moment couper cette fonction. L'idée en fait, c'est qu'il y ait un kill switch au côté administrateur qui permet depuis la base, on comprend pas une interface dedans, un kill switch qui permet de couper cette double connexion au cas où elle planterait. Voilà.
```

Lecture de Claude : un interrupteur général dans la base, sans écran pour le basculer, qui coupe le second facteur pour tous ; et une dispense par compte, réglée elle aussi dans la base, pour les comptes inventés du test. Le même code tourne sur le test et en production.

## Problème

Constaté dans le code (`5e82fcf`) :
- Un compte d'équipe (administrateur, modérateur, commercial) s'ouvre avec le courriel et le mot de passe seuls (`Authentification::connecter`). Le modérateur voit tous les artisans, l'administrateur voit tout : un mot de passe volé ouvre les données de tous les clients.
- Cinq chemins ouvrent une session, tous par `Authentification::ouvrirSession` : la connexion, le lien du mot de passe (`MotDePasseControleur::choisir`), le retour d'une démo d'entraînement vers le compte du membre (`DemoControleur::retourEspace`), le compte gratuit et le passage à l'essai (comptes d'artisans). Un second facteur posé sur la seule page de connexion serait contourné par le lien du mot de passe.
- Existe déjà et reste : mot de passe oublié par lien de courriel (1 heure, une fois, ferme les autres sessions), changement du mot de passe dans les réglages (mot de passe actuel redemandé), frein de 5 essais en 15 minutes par courriel et par adresse IP (`JournalConnexions`), journal des gestes de l'équipe (`JournalAdmin`), lien d'accès envoyé par l'administrateur, `bin/administrateur`. `CODING_RULES.md` retient déjà `spomky-labs/otphp` ou `pragmarx/google2fa`.
- Le droit administrateur ne se donne que par `bin/administrateur` (décision A1 du 18.11).

## Utilisateurs

- **Comptes d'équipe** : `administrateur = 1`, ou `role` modérateur ou commercial. Ils passent tous par le second facteur, sauf dispense.
- **Artisans** (essai, abonné, compte gratuit) et **démos** : rien ne change pour eux.
- **Administrateur** : remet à zéro le second facteur d'un membre, oublie ses appareils, donne ou retire le droit administrateur.
- **Xavier, par la base** : interrupteur général et dispenses.

## Périmètre

1. **Installation.** À la première connexion d'un compte d'équipe après la mise en service (et à la création d'un membre), aucune page ne s'ouvre avant l'installation : un QR code à scanner avec une application (Google Authenticator, Microsoft Authenticator ou autre application TOTP), la clé en texte pour qui ne peut pas scanner, puis un premier code tapé pour confirmer. Ensuite, 10 codes de secours affichés une seule fois, avec « Copier » et « Imprimer ».
2. **Code à la connexion.** Après le bon mot de passe, un écran demande le code à 6 chiffres. La session ne donne accès à rien avant ce code. Case « Se souvenir de cet appareil 60 jours ». Lien « Utiliser un code de secours ».
3. **Tous les chemins.** Le code est exigé quel que soit le chemin qui ouvre la session d'un compte d'équipe : connexion, lien du mot de passe oublié, lien d'accès d'un nouveau membre. Un mot de passe réinitialisé ne retire jamais le second facteur. Le retour d'une démo d'entraînement garde le second facteur déjà passé dans la même session.
4. **Appareil retenu 60 jours.** Un témoin sur l'appareil, son empreinte en base ; pendant 60 jours, le mot de passe seul suffit sur cet appareil. Le témoin ne vaut que pour son compte.
5. **Codes de secours.** Chacun sert une fois, à la place du code de l'application. Régénérer les 10 codes depuis le compte (les anciens meurent), avec le code actuel. Le compte affiche combien il en reste ; à 2 ou moins, un rappel.
6. **Changer de téléphone.** Depuis le compte, rubrique « Sécurité » : nouveau QR code, confirmé par le code de l'ancien téléphone ou un code de secours, puis un code du nouveau.
7. **Oublier mes appareils.** Depuis le compte, et par l'administrateur sur la fiche d'un membre : tous les appareils retenus du compte redemandent le code. Changer de mot de passe (réglages ou lien d'oubli) oublie aussi les appareils retenus (réponse 1).
8. **Remise à zéro par l'administrateur.** Sur la fiche d'un membre : « Réinitialiser son second facteur » (après l'avoir appelé, rappel à l'écran). L'administrateur tape son code ; la personne reçoit un courriel et confirme dans l'heure (Xavier, 02.12, remplace M2 A). Effets à la confirmation : clé, codes de secours et appareils retenus effacés, sessions du membre fermées ; il réinstalle à sa prochaine connexion. Un administrateur ne se remet pas à zéro lui-même depuis l'écran.
9. **Commande serveur de secours.** `bin/second-facteur <courriel> reinitialiser` : même effet que le point 8, pour le seul administrateur bloqué. Lancée par SSH chez Infomaniak.
10. **Courriel et journal.** Un courriel à la personne à chaque installation, changement de téléphone, usage d'un code de secours, régénération des codes, oubli des appareils, remise à zéro et dispense (« si ce n'était pas vous, prévenez Xavier »). Une ligne au journal des gestes de l'équipe pour chacun, avec l'auteur.
11. **Frein.** Les codes faux comptent dans le frein de la connexion (5 en 15 minutes). Un même code ne sert qu'une fois (rejeu refusé).
12. **Interrupteur général (kill switch).** Un réglage dans la base, sans écran pour le basculer, coupe le second facteur pour tous les comptes : le mot de passe seul suffit de nouveau, les clés et codes restent en place et reviennent quand on le rallume. Basculé par une requête SQL (phpMyAdmin chez Infomaniak) ou par `bin/second-facteur --tous couper|allumer`. Tant qu'il est coupé, un bandeau rouge le dit en haut de chaque page de l'administration (affichage seul, sans bouton). Lu à chaque ouverture de session : effet immédiat, sans déploiement.
13. **Dispense par compte.** Un réglage par compte dans la base (ou `bin/second-facteur <courriel> dispenser|soumettre`) laisse un compte d'équipe entrer sans code. Sert aux comptes inventés des recettes automatiques du test. Existe aussi en production, à l'identique ; la fiche du membre affiche « Dispensé du second facteur » et la liste de l'équipe le signale.
14. **Créer un administrateur depuis l'interface** (réponse 3, demande du 19.11). Sur la fiche d'un membre, un administrateur donne ou retire le droit administrateur, après avoir retapé un code de son application (même s'il est sur un appareil retenu). Un administrateur ne retire pas son propre droit (il resterait peut-être sans administrateur). Courriel et journal comme au point 10. `bin/administrateur` reste.
15. **Mêmes réglages sur le test et en production** (réponse 3). La seule différence est la clé de chiffrement propre à chaque site, dans son `.env` : à générer au déploiement de la production (manipulation écrite pour Xavier). La recette de production tient en quelques gestes écrits dans `RECETTE.md` : installer sur son compte, se reconnecter avec un code, essayer un code de secours, couper et rallumer l'interrupteur.

## Hors périmètre

- Second facteur des artisans (décision de Xavier : comptes d'équipe seulement).
- Code par SMS ou par courriel (écarté le 02.12), clés physiques et passkeys.
- Un écran pour basculer l'interrupteur général ou les dispenses (Xavier : depuis la base, sans interface).
- Récupération en libre-service sans téléphone ni codes de secours : passe par un autre administrateur ou par la commande serveur, volontairement.

## Critères de succès

- Sur le site de test, un compte commercial inventé : mot de passe juste et pas de code, aucune page d'équipe ni d'artisan ne s'ouvre (vérifié par l'adresse directe des pages).
- Le lien « mot de passe oublié » d'un compte d'équipe mène à l'écran du code, pas à l'application.
- Un appareil coché « Se souvenir » repasse sans code le lendemain (horloge avancée en test) et redemande le code au 61e jour ; après un changement de mot de passe, il redemande le code.
- Un code de secours ouvre une fois, pas deux.
- Après la remise à zéro par l'administrateur, le membre retrouve l'écran d'installation, et un courriel « [pour …] » arrive dans la boîte redirigée.
- Interrupteur coupé par SQL : un compte d'équipe entre au mot de passe seul, le bandeau rouge s'affiche ; rallumé : le code est redemandé, avec la même clé.
- Un compte dispensé entre sans code ; sa fiche le dit.
- Donner le droit administrateur depuis la fiche exige un code tapé ; le nouveau administrateur voit l'administration au clic suivant.
- Un compte artisan se connecte comme aujourd'hui, sans écran de plus.
- Suite PHPUnit et PHPStan vertes ; tests par chemin d'ouverture de session.

## Contraintes

- Règles opposables : `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md`. CSP fermée : pas de script ni d'image externe, le QR code est produit par le serveur.
- Bibliothèque TOTP : `spomky-labs/otphp` (déjà retenue dans `CODING_RULES.md`). QR code : la bibliothèque déjà présente pour la QR-facture si elle convient, sinon dépendance à justifier au plan.
- La clé de chaque compte est chiffrée en base avec une clé du `.env`, propre à chaque site : une copie de la base seule ne donne pas les codes.
- Ne pas casser : la connexion des artisans, le lien d'accès d'un nouveau compte, les démos par QR et par message, le compte gratuit, le retour d'une démo d'entraînement, le frein de connexion.
- Écrans au pouce (cibles de 48 px), textes courts, typographie française.

## Risques

1. **L'interrupteur et les dispenses sont dans la base** : qui peut écrire dans la base peut couper le second facteur. Accepté : qui écrit dans la base lit déjà toutes les données. Le bandeau rouge et la fiche du membre empêchent d'oublier un interrupteur coupé ou une dispense.
2. **Une dispense oubliée en production** laisse un compte d'équipe au mot de passe seul. Parade : l'administration la montre ; à relire avant chaque recette de production.
3. **Ton propre compte** : le jour du déploiement en production, tu installes le second facteur à ta première connexion. Garde les 10 codes de secours hors du téléphone (imprimés, ou dans ton gestionnaire de mots de passe). Avec l'interrupteur et la commande serveur, tu as deux portes de secours de plus.
4. Heure du téléphone ou du serveur décalée : le code est accepté avec 30 secondes d'écart dans chaque sens, au-delà il est refusé (message qui le dit). L'heure du serveur de production est à contrôler à la recette.
5. Le témoin de l'appareil vit dans le navigateur : vider les données du navigateur, ou passer de Safari à Chrome, redemande le code. Normal, à dire dans l'aide.
6. Les scripts de recette des autres sessions entrent sur des comptes d'équipe inventés : ces comptes reçoivent une dispense au déploiement sur le test, sinon leurs scripts s'arrêtent à l'écran du code. Liste à relever avant le déploiement.

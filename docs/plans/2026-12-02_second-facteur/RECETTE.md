# RECETTE : second facteur, site de test

Déployé le 2026-12-02 : commit `348b2d4` sur https://easy-offres.xtradev.ch, sonde verte. Interrupteur allumé, clé du site posée dans `partage/.env`, cinq comptes inventés des recettes dispensés.

## Préalables

- Avoir sur le téléphone Google Authenticator ou Microsoft Authenticator.
- Prévoir où ranger les 10 codes de secours (gestionnaire de mots de passe, ou papier).
- Aliette et l'école Tremplin (commerciales sur le test) installeront aussi l'application à leur prochaine connexion. Les prévenir, ou les dispenser : `bin/second-facteur <courriel> dispenser`.

## Gestes, au téléphone puis au PC

1. Se connecter avec ton compte : l'écran « Sécurité du compte » s'ouvre. Scanner le QR code, taper le code. Les 10 codes de secours s'affichent : « Copier », cocher « J'ai rangé mes codes », « Terminer ».
2. Se déconnecter, se reconnecter : l'écran du code. Taper le code, case « Se souvenir de cet appareil » cochée.
3. Se déconnecter, se reconnecter : le mot de passe suffit sur cet appareil.
4. Sur l'autre appareil (PC si tu as commencé au téléphone) : le code est demandé. Cette fois, « Utiliser un code de secours » : un de tes codes ouvre. Le même code, une seconde fois : refusé.
5. Plus, Sécurité : 9 codes sur 10, l'appareil retenu listé. Courriels reçus (redirigés vers toi) : installation, code de secours utilisé.
6. Équipe, fiche de Nina (prospects-nina) : la marque « Dispensé du code », les cartes « Sécurité » et « Droit administrateur ».
7. Couper puis rallumer : `bin/second-facteur --tous couper` (le bandeau rouge paraît dans l'administration, le mot de passe seul suffit), puis `--tous allumer` (le code est redemandé, avec la même clé).
8. Codes faux : sur un appareil sans témoin, taper trois codes faux. Le troisième répond « Réessayez dans 5 minutes » ; un courriel « Codes faux sur votre compte » arrive (redirigé vers toi), plus ta copie. Répondre à ce courriel : la réponse t'arrive. Après 5 minutes, le bon code ouvre.
9. Remise à zéro confirmée par la personne : Équipe, fiche d'un compte à toi ou d'Aliette, « Réinitialiser son second facteur ». Sans code : « Code incorrect », rien ne part. Avec ton code : « Demande envoyée », la fiche montre « en attente … jusqu'à ». Le courriel « Remettre à zéro le code de votre téléphone ? » arrive (redirigé vers toi). Ouvrir le lien : rien ne change tant que « Confirmer la remise à zéro » n'est pas touché. Confirmer : à la connexion suivante de ce compte, l'application se réinstalle. Rouvrir le lien : « Lien expiré ».

## À me dire

- Ce qui gêne à l'écran ou dans les courriels, écran par écran.

## Production (plus tard)

Ordre et manipulation : `docs/DEPLOIEMENT.md`, section « Second facteur ». Recette en quatre gestes : installer, se reconnecter avec un code, entrer avec un code de secours, couper puis rallumer.

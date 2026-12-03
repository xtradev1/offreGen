# Inventaire de la recette par vidéos (2026-12-01)

Source : roadmap de `origin/chantier-voix-offre` (`dea6f83`), section « In progress », les `RECETTE.md` et les « En attente de toi » des `ETAT.md`. Site de test en service : `638f6f8` (`/sante` lu le 01.12, base et migrations « ok »).

Légende de la colonne « Filmable » :
- **F** : joué honnêtement dans WebKit (profil iPhone 13, 390 px) et dans Chromium (1440 × 900).
- **F-C** : filmé dans Chromium seulement, aux deux tailles (390 px et 1440 px). Raison : la dictée (Chromium seul joue un fichier WAV comme micro) ou la coupure du réseau (seul Chromium la coupe aussi pour le service worker, par le débogueur).
- **F-1** : un seul format a un sens (le PC pour l'administration, le téléphone pour un geste du doigt).
- **iPhone** : ne se prouve que sur un vrai iPhone ; ne sera pas filmé, va dans la liste « à faire sur ton iPhone ».
- **Toi** : demande tes données ou ton jugement (tes vrais PDF, ta voix), pas un iPhone.
- **Périmé ?** : l'attendu de la RECETTE date d'avant un chantier qui a changé le comportement ; filmé tel quel, l'écart sera noté « attendu périmé » et non « défaut ».

« D » = nombre de dictées envoyées à Whisper (plafond du tournage : 30).

## Paquet 1, le cœur : recette regroupée (`2026-11-17_mise-en-production/RECETTE.md`)

Compte prévu par la RECETTE : `demo-peintre` et `essai-recette`. Remplacés par des comptes à moi (voir questions).

| Fiche | Gestes | Filmable | D | Remarques |
|---|---|---|---|---|
| C-1 Connexion et premiers pas | A1 à A3 | F | 0 | A1 : un seul mauvais mot de passe, sur mon compte (1 échec sur 5) |
| C-2 Dicter | A4 à A10 | F-C | 2 | A4 refusé avant l'envoi ; A10 « la page ne se zoome pas » : iPhone. Périmé ? A6 et A19 (le PDF s'ouvre seul depuis le parcours de la dictée) |
| C-3 Corriger l'offre | A11 à A21 | F | 0 | A21 « Envoyer » : partage simulé ; la vraie feuille : iPhone. Périmé ? A21 (envoi refusé sans les données de base, lot 15 de l'onboarding) |
| C-4 Importer un enregistrement | A22, A23 | F-C | 1 | fichier m4a fabriqué ; l'enregistreur de l'iPhone : iPhone |
| C-5 La liste des offres | A24 à A26 | F | 0 | Périmé ? « Mes offres » par blocs (relance des offres) |
| C-6 Facturer | A27 à A34 | F | 0 | A32 (QR lu par l'application bancaire) : iPhone |
| C-7 Clients, catalogue, réglages | A35 à A40 | F | 0 | A39 : logo inventé, pas le tien |
| C-8 Le compte d'essai | A41 à A43 | F-C | 2 | Périmé ? l'essai à 2 offres est remplacé par le compte gratuit (lot 13) |
| C-9 Sur le PC | B1 à B11 | F-1 (PC) | 1 | B7 : dictée au faux micro |
| C-10 Tablette | C1 à C3 | F-1 (iPad, WebKit) | 0 | si tu le veux (question 8) |

## Paquet 2, la dictée et la fluidité

**Parcours de la dictée** (`2026-11-25_parcours-dictee/RECETTE.md`), compte : « ton compte de test », remplacé par un compte à moi.

| Fiche | Filmable | D | Remarques |
|---|---|---|---|
| PD-1 Dictée propre, client connu, PDF | F-C | 1 | |
| PD-2 La pause | F-C | 1 | `MediaRecorder.pause` de Safari : iPhone |
| PD-3 L'alerte de silence | F-C | 0 | abandonnée sans envoi ; le contexte audio de Safari : iPhone |
| PD-4 Des lignes à relire | F-C | 1 | clavier ouvert par le curseur : iPhone |
| PD-5 Un nouveau client | F-C | 1 | |
| PD-6 Le même compte partout | F | 0 | |
| PD-7 La page de l'offre | F | 0 | |
| PD-8 Ajouter une ligne | F | 0 | clavier de l'iPhone : iPhone |
| PD-9 Chercher une offre | F | 0 | |
| PD-10 La fiche d'une ligne | F | 0 | |
| PD-11 Après l'envoi, la déconnexion | F | 0 | partage simulé |
| PD-12 Mettre en arrière-plan | F-C | 1 | |

**Sans rechargement** (`2026-11-23_sans-rechargement/RECETTE.md`), compte prévu `fluidite-test` (gardé pour toi), remplacé par une démo peintre à moi.

| Fiche | Filmable | D | Remarques |
|---|---|---|---|
| SR-1 Les gestes de l'offre | F | 0 | |
| SR-2 Ajouter des produits | F | 0 | |
| SR-3 Sans réseau | F-C | 0 | mode avion de l'iPhone : iPhone |
| SR-4 Se connecter, perdre le réseau | F-C | 0 | |
| SR-5 Déconnexion avec un changement en attente | F-C | 0 | |
| SR-6 Le PDF | F | 0 | partage simulé ; « Envoyer » sur iPhone : iPhone |
| SR-7 Deux corrections du 24.11 (ETAT) | F | 0 | corbeille et « Annuler » répétés ; « Annuler » sur la fiche d'un produit |

**Fluidité, suite** (`2026-11-24_fluidite-suite/RECETTE.md`), écrite pour l'iPhone.

| Fiche | Filmable | Remarques |
|---|---|---|
| FL-1 (F-1) Juste après un déploiement | non | demande un déploiement, que je ne fais pas |
| FL-2 (F-2) Gestes dès que l'offre paraît | F | |
| FL-3 (F-3, F-4) Mode avion, envoi | F-C | partage simulé |
| FL-5 (F-5, F-6) Pièce par puces, « Autre pièce » | F | |
| FL-7 (F-7) Créer la fiche depuis la dictée | F | sur une offre dictée de PD-5 |
| FL-8 (F-8) « Enregistrer » au premier toucher, clavier fermé | iPhone | |
| FL-9 (F-9) Fermer une fenêtre puis toucher une ligne | F | |
| FL-10 (F-10) Zoom de Safari | iPhone | |
| FL-11 (F-11) Offre gardée sans réseau | F-C | |

## Paquet 3, documents, lignes, modèles, options

**Documents et réglages** (`2026-11-24_documents-reglages/RECETTE.md`), compte prévu `documents-recette` (gardé pour toi), remplacé par une démo peintre neuve à moi (même offre « Rafraîchissement du séjour »).

| Fiche | Filmable |
|---|---|
| DR-1 Phrases du document | F |
| DR-2 L'assistant du premier lancement | F |
| DR-3 « Facturer » sans filigrane | F |
| DR-4 Variantes, quantité et unité reprises | F |

**Lignes et conditions** : **pas de RECETTE.** Scénarios écrits par moi d'après `PLAN.md` (lots 1 à 7) et `SPEC.md` ; l'attendu sera marqué « tiré du PLAN ». Deux correctifs trouvés sur le test ne sont pas commités (bandeau de renvoi après un texte, message de la fenêtre du rabais) : le défaut doit se voir.

| Fiche | Filmable |
|---|---|
| LC-1 Ligne offerte (0 tapé, prix barré ou « Offert ») | F |
| LC-2 Rabais sous le sous-total, % et CHF | F |
| LC-3 Conditions et textes propres à l'offre | F |
| LC-4 Représenté par | F |
| LC-5 Libellé d'acompte libre, finale qui liste les acomptes | F |
| LC-6 Escompte sur la facture, QR au montant plein | F |
| LC-7 Bandeau « Modifiée depuis l'envoi · Renvoyer » | F |

**Douze modèles** (`2026-11-19_modeles-offre/RECETTE.md`), reste à recetter d'après l'ETAT : 2, 2 bis, 8 bis, 8 ter. Comptes prévus `demo-platrier`, `demo-macon` : remplacés par deux démos à moi des mêmes métiers.

| Fiche | Filmable | Remarques |
|---|---|---|
| MO-2 Voir en grand, choisir, changer de couleur | F | glissement du doigt (geste 5) : WebKit tactile |
| MO-2b Une couleur trop claire | F | |
| MO-8b Les phrases de Lettre | F | |
| MO-8t Réécrire les phrases, dans les douze modèles | F | |
| (MO-10 L'enveloppe à fenêtre) | Toi | imprimante ; pas en attente dans l'ETAT, cité pour mémoire |

**Options et variantes** (`2026-11-22_options-variantes/RECETTE.md`), compte prévu `options-recette` : jamais créé d'après la mémoire ; démo peintre à moi.

| Fiche | Filmable | D |
|---|---|---|
| OV-1 Option et variante sans la voix | F | 0 |
| OV-2 Le choix du client sans recharger | F | 0 |
| OV-3 Facturer le choix | F | 0 |
| OV-4 Le document dans plusieurs modèles | F | 0 |
| OV-5 Les gestes de rattrapage | F | 0 |
| OV-6 La dictée (fiches 21, 23, 27) | F-C | 3 |

## Paquet 4, catalogue, activités, métiers

| Fiche | Source | Filmable | D | Remarques |
|---|---|---|---|---|
| IC-1 Importer d'anciennes offres en PDF | `2026-11-20_import-catalogue/ETAT.md` | F | 0 | avec des PDF inventés (sortis de Dicta) ; la justesse sur tes vraies offres : Toi |
| AC-1 Créer une démo d'informatique | `2026-11-22_familles-activite/RECETTE.md` | F | 0 | compte d'équipe à moi |
| AC-2 Dicter une prestation | idem | F-C | 2 | RECETTE : cinq dictées ; deux (avec et sans parties annoncées) |
| AC-3 En-tête et document d'une prestation | idem | F | 0 | |
| AC-4 Changer l'activité d'un compte | idem | F | 0 | RECETTE : « un des testeurs » ; un compte à moi |
| AC-5 Un jardinier | idem | F-C | 2 | RECETTE : cinq dictées ; deux |
| AC-6 Rien ne change au bâtiment | idem | F-C | 1 | |
| AC-7 Les unités | idem | F | 0 | |
| ME-1 Une dictée par nouveau métier (lot 11) | `2026-11-19_metiers-demo/ETAT.md` | F-C | 3 | six métiers demandés ; trois tiennent dans le plafond (question 5) |

## Paquet 5, onboarding et relance

**Onboarding** : la RECETTE date d'avant les lots 13, 13 b et 15. Scénarios 1, 2 et 6 de la RECETTE, plus des scénarios écrits par moi d'après `PLAN.md` (R1 à R26), attendu marqué « tiré du PLAN ». Scénarios 3 à 5 de la RECETTE : périmés (passage à l'essai retiré pour un client, avertissement « Envoyer quand même » retiré par R25).

| Fiche | Filmable | D | Remarques |
|---|---|---|---|
| ON-1 Arrivée d'un commercial, chronométrée (scénario 1) | F-C | 1 | commercial créé par mon administrateur dans « Équipe » (un courriel vers ta boîte) |
| ON-2 Le client ouvre son compte gratuit (scénario 2 revu, R2 à R5) | F | 0 | second navigateur à la place du second téléphone ; courriel de confirmation vers ta boîte |
| ON-3 Deux courriels, première offre (R12) | F-C | 1 | le courriel lu dans ta boîte : Toi |
| ON-4 Plafond, dernière offre, formules (R6, R7, R13, R14) | F | 0 | plafond atteint par une correction SQL sur mon compte, pas par cinq dictées |
| ON-5 Mise en route par le registre, cinq étapes (R19 à R22) | F | 0 | appels réels au registre LINDAS depuis le serveur de test |
| ON-6 Carte de l'offre, TVA non définie, « + TVA » (R23, R24, R26) | F | 0 | |
| ON-7 Pas d'envoi sans les données de base (R25) | F | 0 | |
| ON-8 Aide à la vente et suivi (scénario 6) | F | 0 | |

**Relance des offres** : **pas de RECETTE.** Scénarios tirés de l'ETAT (« En attente ») et du PLAN.

| Fiche | Filmable | Remarques |
|---|---|---|
| RO-1 Onglets « Offre, Suivi » collés, bascule sans rechargement | F | |
| RO-2 Envoyer, puis « Pas envoyée » | F | partage simulé |
| RO-3 Relancer par message, par appel | F | appel : le retour d'appel (`visibilitychange`) : iPhone |
| RO-4 Accepter, toucher une ligne d'une offre acceptée | F | |
| RO-5 Facturer une offre en attente | F | |
| RO-6 « Mes chiffres » | F | |
| RO-7 « Mes offres » en quatre blocs, colonne du PC | F | dates d'envoi reculées en SQL sur mon compte pour « À relancer » |
| RO-8 Boutons du suivi, « Voir l'offre », « Renvoyer » | F | « Renvoyer » sur un vrai iPhone : iPhone |

## Paquet 6, équipe et le reste

| Fiche | Source | Filmable | D | Remarques |
|---|---|---|---|---|
| PR-1 à PR-7 Prospects | `2026-11-24_prospects/RECETTE.md` | F (PR-7 : F-1 PC) | 0 | comptes Nina et Léo, désignés par la RECETTE ; PR-7 avec mon administrateur |
| AD-1 Équipe : créer, changer de rôle, retirer | `2026-11-19_admin-comptes/ETAT.md` (lots 2, 3) | F-1 (PC) | 0 | pas de RECETTE ; courriels vers ta boîte |
| AD-2 Artisans : liste, fiche, offrir des offres, fil | idem (lot 4) | F-1 (PC) | 0 | pas de RECETTE |
| CH-1 Chronomètre : dictée, liste, rapport, rejeu, CSV | `31-chronometre-dictees/RECETTE.md` | F-C | 2 | la dictée et son rejeu ; « Safari, iPhone » dans la liste : iPhone |
| AB-1 Dictée coupée, reprise (sous-chantier 27) | `27-enregistrement-abri/ETAT.md` | F-C (PC) | 1 | navigateur tué puis relancé ; Safari fermé de force, micro sur « Autoriser » : iPhone |
| PA-1 Page d'accueil sans connexion, `/connexion` sur grand écran | `2026-11-17_mise-en-production/ETAT.md` | F | 0 | formulaire d'essai : un courriel vers ta boîte |
| PJ-1 Les trois pages juridiques | `2026-11-20_pages-juridiques/ETAT.md` | F | 0 | bandeau « Projet de texte » |
| RT-1 Page de relecture | `2026-11-24_relecture-textes/ETAT.md` | F | 0 | rien n'est écrit sur le serveur |
| DM-1 Dictée A6 refaite (sous-chantier 30) | `30-dictee-mal-comprise/ETAT.md` | Toi | 0 | ta voix, pas une synthèse |

## Plafond des dictées

| Paquet | D |
|---|---|
| 1 cœur | 6 |
| 2 dictée et fluidité | 5 |
| 3 options | 3 |
| 4 activités et métiers | 8 |
| 5 onboarding | 2 |
| 6 chronomètre et abri | 3 |
| **Total** | **27** sur 30 |

Une dictée est filmée une fois (au format téléphone, dans Chromium) ; le format PC montre l'offre qui en sort.

## À faire sur ton iPhone (seul reste pour toi)

Gestes exacts dans la page ; liste provisoire :
1. PD-2 la pause (`MediaRecorder.pause`), PD-3 l'onde et l'alerte de silence, PD-4 et PD-8 le clavier ouvert par le curseur.
2. A10 et FL-10 : le zoom de Safari ; FL-8 : « Enregistrer » au premier toucher après fermeture du clavier.
3. A21, SR-6, RO-8 : la vraie feuille de partage, « Offre N envoyée » au retour.
4. A22 : un enregistrement de l'application Dictaphone importé (format du fichier).
5. A32 : le code QR de la facture lu par ton application bancaire, sans payer.
6. SR-3 et FL-3 : le mode avion réel.
7. RO-3 : le retour d'un appel téléphonique (fenêtre « Résultat de l'appel »).
8. AB-1 : Safari fermé de force pendant une dictée, puis micro réglé sur « Autoriser ».
9. CH-1 : une dictée de 30 s qui apparaît « Safari, iPhone » dans l'administration.

## Pour toi, sans iPhone

- IC-1 : tes vraies offres en PDF dans l'import.
- DM-1 : la dictée A6 refaite avec ta voix ; OV-6 et options : les fiches 21 à 28 avec ta voix, pour le banc.
- ON-3 : les courriels du compte gratuit lus dans ta boîte.
- MO-10 : l'enveloppe à fenêtre (imprimante).

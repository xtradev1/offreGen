# Comptes Équipe : revue (phase 7)

Trois relecteurs indépendants (Opus, lecture seule, 14.12) : connexion et isolation, paiement, administration et
données. Chaque trouvaille a été relue à la source avant d'être corrigée.

| # | Trouvaille | Gravité | Vérifiée | Suite donnée |
|---|---|---|---|---|
| 1 | L'effacement à 30 jours d'un compte fermé échoue s'il a un abonnement (`fk_abonnement_artisan` sans ON DELETE) ; le test passait sur un compte sans abonnement | bloquant | oui (`Version20261206100001.php:51`) | corrigé : compte payant anonymisé (adresse, mot de passe, contact, IBAN), abonnements gardés ; test avec abonnement |
| 2 | Un lien d'oubli ou d'accès ouvert avant un changement de titulaire remplace ensuite le mot de passe du mauvais compte | bloquant | oui (`LiensAcces::utiliser`) | corrigé : tous les liens ouverts de l'entreprise tombent dans la transaction ; test |
| 3 | Le plafond de 20 invitations par jour se contournait (refus d'adresse avant le plafond, inviter puis annuler, renvois sans plafond) | important | oui | corrigé : un envoi = un lien compté, avant toute vérification ; une invitation annulée reste notée (statut `annulee`) ; test |
| 4 | Le rattrapage d'un webhook perdu ne voyait pas la tentative de passage (Solo reste en vigueur pendant l'attente) : double prélèvement possible | important | oui | corrigé à l'accueil (`AccueilControleur`) ; non couvert par un test automatique |
| 5 | La facture jointe au courriel d'ouverture d'un passage n'avait qu'une ligne | important | oui (`DepotPayrexx::paiementDe`) | corrigé : mêmes colonnes que la facture téléchargée |
| 6 | Le courriel d'ouverture d'un passage parlait de « tarif préférentiel » | mineur | oui | corrigé : pas de tarif quand il s'agit d'une déduction |
| 7 | « Abonnement ouvert » s'affichait au retour d'un passage avant le paiement d'Équipe | mineur | oui | corrigé : le message attend la formule payée |
| 8 | La fermeture ne résiliait qu'un abonnement et laissait payable une tentative en attente | mineur | oui | corrigé : tous les abonnements prélevés, tentatives annulées |
| 9 | Une page de passage payée tard garde une déduction périmée | important (revue) | en partie | déjà couvert après 30 minutes (tentative annulée, paiement classé « payé après abandon », alerte à Xavier) ; reste une fenêtre de 30 minutes autour d'un renouvellement de Solo |
| 10 | `changerDeTitulaire` réécrit `artisan.contact_nom`, le contact signataire des documents | important (revue) | oui | laissé tel quel, **à trancher par Xavier** : le nom du titulaire sert aussi aux courriels et au bandeau D-0361 |
| 11 | Changer de titulaire sur un compte fermé | mineur | oui | corrigé (`ferme_le IS NULL`) |
| 12 | Connexion à un compte fermé plus rapide qu'un mauvais mot de passe | mineur | oui | corrigé : le hachage se vérifie d'abord |
| 13 | `sur_mesure` et `payrexx_simule` ouverts à un membre | mineur | oui | corrigé (`ReserveAuTitulaire`) |
| 14 | Retour vers un espace de l'équipe de Dicta pour un membre (démo d'entraînement) | mineur | oui | corrigé (`DemoControleur`) |
| 15 | `CREATE TABLE personne` sans `IF NOT EXISTS` | mineur | oui | corrigé |
| 16 | Unicité d'une adresse entre `artisan` et `personne` contrôlée sans verrou (course entre une invitation et une création de compte) | mineur | oui | laissé : fenêtre étroite, aucune élévation de droit ; une table d'adresses unique réglerait le cas |
| 17 | Ajout de clés étrangères sur `offre` et `enregistrement` : copie de table sous MariaDB | mineur | non mesuré | à surveiller au déploiement en production (tables petites aujourd'hui) |

Points relus sans faille par les relecteurs : isolation par `{id}`, sessions (retrait, invitée, numéro de session par
personne, session neuve à chaque ouverture), second facteur et rôles jamais hérités par un membre, croisement des liens
(invitation, oubli), montant envoyé à Payrexx égal au montant attendu par le webhook, calcul de `Prorata`, `enVigueur`
sans effet sur la reprise après refus et les codes de promotion, échange de « qui a dicté », exclusion de l'équipe de
Dicta à la fermeture, courriels de dictée au membre.

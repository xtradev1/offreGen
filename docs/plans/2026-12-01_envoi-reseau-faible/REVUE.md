# Revue, première partie (A et B)

Intensité légère, faite par Claude dans la session : le diff ne change ni le contrôle des fichiers audio (type, taille, rangement), ni les droits, ni la connexion. Il ajoute une mesure de temps à `/import`, une étape au chronomètre, des chiffres à une page réservée à l'administrateur, et un message à l'écran d'envoi.

| # | Trouvaille | Verdict |
|---|---|---|
| R1 | `DepotEtapes::seulementReception` ignorait une étape `transfert` : le chronomètre n'aurait plus noté l'attente avant traitement des nouvelles dictées. | Corrigé, test dans `ChronoEnvoiTest::testLeTransfertEtLaReceptionSontSepares` (vu rouge sans le correctif). |
| R2 | `{{ l.debit ~ '&nbsp;Ko/s' }}` est échappé par Twig (`&amp;nbsp;`) ; le premier test passait sur la phrase des statistiques. | Corrigé ; le test vise la cellule et refuse `&amp;nbsp;` (vu rouge). |
| R3 | `OFFREGEN_DEBUT_SCRIPT` vient de `$_SERVER`, posé par `public/index.php` ; un client ne peut pas le fournir (pas d'en-tête `HTTP_`). Des heures incohérentes (début avant l'arrivée, ou après maintenant) retombent sur la mesure d'avant. | Sans suite. |
| R4 | `envoi_ms` reste borné à 1 h par le serveur ; la phrase « gardée sur ce téléphone » ne s'affiche que pour un fichier choisi ou une dictée à l'abri. | Sans suite. |
| R5 | Un téléphone qui garde l'ancien `app.js` envoie la mesure courte ; la colonne prend le max avec le serveur. | Sans suite (décision fragile 3). |

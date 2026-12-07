# Risque quantique sur RSA et les courbes elliptiques : où en est Dicta

Note du 2026-12-05, question de Xavier après les papiers de 2026 sur le coût d'une attaque quantique.

## Les papiers

Aucun ne casse RSA ni les courbes elliptiques aujourd'hui. Ce sont des estimations du nombre de qubits nécessaires à une machine qui n'existe pas encore, et elles baissent. Lus en résumé de recherche seulement, pas dans le texte :

- Alice & Bob (octobre 2026) : environ 22 600 qubits physiques pour RSA-2048 en trois jours, environ 29 600 pour une courbe de 256 bits en une heure.
- Google (mars 2026) : moins de 500 000 qubits physiques pour la courbe de Bitcoin.
- Chevignard et coll. (EUROCRYPT 2026) : 1 193 qubits logiques pour une courbe de 256 bits.

## Le code de Dicta

Recherche sur toute la branche `chantier-voix-offre` (tête `801061d`, hors `vendor`) : aucun `openssl_`, aucun JWT, aucune signature asymétrique. Tout est symétrique :

- mots de passe : Argon2id (`src/Http/Conteneur.php`) ;
- secrets du second facteur : secretbox de libsodium, clé de 256 bits (`src/Compte/Coffre.php`) ;
- empreintes internes : HMAC-SHA256 (`Coffre.php`, `EssaisSite.php`) ;
- liens d'accès et jetons : 256 bits aléatoires (`src/Compte/LiensAcces.php`).

Contre ces primitives, une machine quantique divise au mieux la force de la clé par deux : il reste 128 bits.

## Autour de l'application

- HTTPS du site : seul sujet réel, un trafic enregistré aujourd'hui serait déchiffrable plus tard. Mesuré sur le test (poignée de main seule, OpenSSL 3.0.13) : TLS 1.3, certificat RSA 4096, échange X25519. Constaté par Xavier sur `dicta.ch` avec Firefox 161, qui propose l'échange hybride `mlkem768x25519` : le serveur choisit `x25519` seul. Le serveur Cloud managé d'Infomaniak tient la terminaison TLS, rien à régler de notre côté.
- SSH de déploiement (clés ed25519) et DKIM : une signature ne se casse pas après coup, les clés se changeront quand les outils suivront.
- Appels vers l'IA d'Infomaniak et vers Payrexx : même HTTPS, hors de notre main.

## Lecture du risque (Claude)

Faible : dictées de chantier, offres et prix perdent leur valeur bien avant qu'une telle machine existe. Rien à changer dans le code.

## Suite

Message au support d'Infomaniak rédigé (groupe hybride prévu ? réglage possible ?), à envoyer le 2027-01-11 : tâche Origin 674, le texte est dans sa description. Avant l'envoi, refaire le contrôle dans Firefox (F12, Réseau, première ligne, onglet Sécurité, « Groupe d'échange de clés »).

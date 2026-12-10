#!/bin/bash
# Remet à zéro la base du prototype (offregen_lot14_vue, données inventées) avant une capture : base vidée et rejouée
# par les migrations, courriels locaux effacés, compte administrateur de Xavier recréé sans code du téléphone.
# Usage : wsl -d Ubuntu -u root -e bash vrai-remettre.sh
set -e
cd /home/xavie/offreGen-lot14
grep -q '^DB_NOM=offregen_lot14_vue$' .env || { echo "refus : ce n'est pas la base du prototype"; exit 1; }
mysql -e "DROP DATABASE IF EXISTS offregen_lot14_vue; CREATE DATABASE offregen_lot14_vue CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
rm -f var/courriels/*.eml var/courriels-recus/*.eml
su xavie -c 'cd /home/xavie/offreGen-lot14 && vendor/bin/doctrine-migrations migrate --no-interaction --allow-no-migration -q && php bin/creer-compte xavier@lot14.test "XtraDev" --acces > /dev/null && php bin/administrateur xavier@lot14.test oui > /dev/null && php bin/second-facteur xavier@lot14.test dispenser > /dev/null'
echo "base du prototype remise à zéro"

#!/usr/bin/env bash
# Met en production un commit déjà servi par le site de test.
#
# Entorses au protocole (docs/DEPLOIEMENT.md), décidées par Xavier le 2026-12-04 pour le lancement
# (docs/plans/2026-11-17_mise-en-production/LANCEMENT-2026-12-04.md) :
#   E1  aucune sauvegarde propre avant les migrations. Filet en attendant (Xavier, 2026-12-04) : la sauvegarde
#       quotidienne de la base par Infomaniak, gardée 7 jours. La sauvegarde chiffrée hors hébergement, sur le
#       modèle d'Addiction Jura, est prévue la semaine du 07.12 ou du 14.12 ; ce script le rappelle sans bloquer.
#   E2  le statut controles-test-verts n'existe pas. Trois preuves le remplacent : le commit est dans main,
#       le workflow « Contrôles » est vert sur ce commit, /sante du site de test rend ce commit.
#   E3  ni maintenance ni retour arrière de la base. Sonde rouge : retour au code précédent ; s'il n'y en a
#       pas (premier déploiement), le lien current est retiré et le site ne sert plus rien.
#
# Même disposition que le test (outils/deployer-test.sh) : <app>/public -> current/public,
# <app>/current -> releases/<commit>, <app>/partage/ (.env, .env.structure, données ; fermé).
# Ce script ne lance pas les tests : ils ont tourné sur ce commit (preuve E2). Il n'écrit aucune donnée
# métier et n'envoie aucun courriel.
#
# Réglages, par l'environnement ou par ~/.offregen-production (droits 600, hors du dépôt) :
#   PROD_CIBLE=utilisateur@hote   PROD_PORT=22   PROD_CLE=~/.ssh/<clé>
#   PROD_URL=https://<domaine>    PROD_APP=sites/<domaine>   PROD_PHP=php-8.5
# Usage : outils/deployer-production.sh <commit de 40 caractères>
#   CONTROLES_VERTS_SUR=<commit>  quand gh n'est pas installé : la personne qui lance atteste avoir vu le
#                                 workflow « Contrôles » vert sur ce commit.
#
# Zones exclues de la production (Xavier, 2026-12-04) : outils/exclus-production.txt, lu dans le commit mis en
# production, liste les fichiers et dossiers du dépôt qui ne partent jamais sur le serveur (tests, documents,
# outils du site de test). Un chemin par ligne, depuis la racine du dépôt.
set -euo pipefail

reglages="$HOME/.offregen-production"
if [ -f "$reglages" ]; then
  [ "$(stat -c %a "$reglages")" = "600" ] || { echo "REFUS : $reglages doit être en 600."; exit 1; }
  # shellcheck disable=SC1090
  . "$reglages"
fi
for v in PROD_CIBLE PROD_CLE PROD_URL PROD_APP; do
  [ -n "${!v:-}" ] || { echo "REFUS : réglage $v absent (environnement ou $reglages)."; exit 1; }
done
CIBLE="$PROD_CIBLE"; PORT="${PROD_PORT:-22}"; CLE="${PROD_CLE/#\~/$HOME}"; URL="${PROD_URL%/}"; APP="$PROD_APP"
PHP_DISTANT="${PROD_PHP:-php-8.5}"
URL_TEST="https://easy-offres.xtradev.ch"
GARDER=5
TEMOINS="/.sonde-temoin /sonde-temoin.php /sonde-temoin.bin /sonde-temoin.sql"
VERROU="/tmp/offregen-deployer-production.verrou"

case "$URL" in https://*) ;; *) echo "REFUS : PROD_URL doit commencer par https://."; exit 1 ;; esac
[ "$URL" != "$URL_TEST" ] || { echo "REFUS : PROD_URL est l'adresse du site de test."; exit 1; }
# Le test et la production partagent l'hébergement et son utilisateur (constaté le 2026-12-04) : seul le dossier
# du site les sépare. Le dossier du test est donc refusé ici.
case "${APP%/}" in sites/easy-offres.xtradev.ch) echo "REFUS : PROD_APP est le dossier du site de test."; exit 1 ;; esac
case "$APP" in sites/?*) ;; *) echo "REFUS : PROD_APP doit être de la forme sites/<domaine>."; exit 1 ;; esac
[ -f "$CLE" ] || { echo "REFUS : clé $CLE introuvable."; exit 1; }

SSH=(ssh -i "$CLE" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=15 -p "$PORT" "$CIBLE")
racine="$(cd "$(dirname "$0")/.." && pwd)"
cd "$racine"
etape() { printf '\n== %s\n' "$1"; }
# La sonde part du serveur vers l'adresse publique du site, comme pour le test (requêtes perdues depuis WSL).
sonde() { "${SSH[@]}" "SONDE_TEMOINS='$TEMOINS' bash -s -- '$URL' '$1'" < scripts/securite/sonde-exposition.sh; }

etape "Preuves du commit (E2)"
commit="${1:-}"
[[ "$commit" =~ ^[0-9a-f]{40}$ ]] || { echo "Usage : $0 <commit de 40 caractères>"; exit 2; }
git fetch -q origin
git cat-file -e "$commit^{commit}" 2>/dev/null || { echo "REFUS : commit $commit inconnu du dépôt."; exit 1; }
git merge-base --is-ancestor "$commit" origin/main || { echo "REFUS : $commit n'est pas dans origin/main."; exit 1; }
echo "dans main : $commit ($(git log -1 --format=%s "$commit"))"

sante_test=""
for i in 1 2 3 4 5; do
  sante_test="$(curl -s -m 15 "$URL_TEST/sante" || true)"
  [ -n "$sante_test" ] && break
  sleep 3
done
[ "$sante_test" = "{\"commit\":\"$commit\",\"base\":\"ok\",\"migrations\":\"ok\"}" ] \
  || { echo "REFUS : le site de test ne sert pas ce commit en bon état. /sante du test : ${sante_test:-aucune réponse}"; exit 1; }
echo "servi par le test : oui"

if command -v gh > /dev/null 2>&1; then
  depot="$(git remote get-url origin | sed -E 's#^(git@github\.com:|https://github\.com/)##; s#\.git$##')"
  verdict="$(gh api "repos/$depot/commits/$commit/check-runs" --jq '[.check_runs[] | select(.name == "controles") | .conclusion] | join(",")')"
  [ "$verdict" = "success" ] || { echo "REFUS : workflow « Contrôles » sur ce commit : ${verdict:-aucun passage}."; exit 1; }
  echo "contrôles GitHub : verts"
else
  [ "${CONTROLES_VERTS_SUR:-}" = "$commit" ] \
    || { echo "REFUS : gh absent. Vérifier le workflow « Contrôles » sur ce commit, puis relancer avec CONTROLES_VERTS_SUR=$commit."; exit 1; }
  echo "contrôles GitHub : attestés verts par la personne qui lance (CONTROLES_VERTS_SUR)"
fi

etape "Ce que cette mise en production emporte"
# Constaté le 2026-12-05 : un correctif accordé « test seulement » est parti en production dans le commit d'une
# autre session, parce que tout le monde pousse sur la même branche. Deux gardes (Xavier, 2026-12-05) : une
# recette encore attendue bloque, et la liste de tout ce qui part est lue avant d'être confirmée.
attente="$(git show "$commit:outils/attente-recette.txt" 2>/dev/null | sed -e 's/#.*//' -e 's/[[:space:]]*$//' | grep -v '^$' || true)"
if [ -n "$attente" ]; then
  echo "REFUS : ce commit porte du travail dont Xavier n'a pas rendu la recette (outils/attente-recette.txt) :"
  printf '%s\n' "$attente" | sed 's/^/  /'
  exit 1
fi
echo "recette attendue : aucune"
en_service="$("${SSH[@]}" "cat $APP/current/REVISION 2>/dev/null" || true)"
if [[ "$en_service" =~ ^[0-9a-f]{40}$ ]] && git cat-file -e "$en_service^{commit}" 2>/dev/null; then
  echo "en service : $en_service"
  nombre="$(git rev-list --no-merges --count "$en_service..$commit")"
  git log --no-merges --date=format:'%d.%m %H:%M' --format='  %h  %ad  %s' "$en_service..$commit"
  retires="$(git rev-list --no-merges --count "$commit..$en_service")"
  [ "$retires" = "0" ] || echo "RETOUR ARRIÈRE : $retires commits en service ne sont pas dans cette version, ils quittent la production."
else
  echo "en service : aucune version connue du dépôt. Toute l'application part, les 20 derniers commits :"
  nombre="$(git rev-list --no-merges --count "$commit")"
  git log --no-merges -20 --date=format:'%d.%m %H:%M' --format='  %h  %ad  %s' "$commit"
fi
echo "Commits qui partent en production : $nombre."
if [ -t 0 ]; then
  read -r -p "Taper oui pour les mettre en production : " reponse
  [ "$reponse" = "oui" ] || { echo "REFUS : pas de « oui », rien n'est envoyé."; exit 1; }
else
  [ "${COMMITS_VUS:-}" = "$nombre" ] \
    || { echo "REFUS : montrer cette liste à Xavier, puis relancer avec COMMITS_VUS=$nombre."; exit 1; }
  echo "liste attestée vue (COMMITS_VUS=$nombre)"
fi

etape "Verrou"
exec 9> "$VERROU"
flock -n 9 || { echo "REFUS : une autre mise en production est en cours."; exit 1; }
echo "verrou pris"

etape "Construction"
construction="$(mktemp -d)"
trap 'rm -rf "$construction"' EXIT
git archive "$commit" | tar -x -C "$construction"
liste="$construction/outils/exclus-production.txt"
[ -f "$liste" ] || { echo "REFUS : ce commit n'a pas outils/exclus-production.txt (zones exclues de la production)."; exit 1; }
exclus=0
while IFS= read -r chemin || [ -n "$chemin" ]; do
  chemin="${chemin%%#*}"; chemin="${chemin#"${chemin%%[![:space:]]*}"}"; chemin="${chemin%"${chemin##*[![:space:]]}"}"; chemin="${chemin%/}"
  [ -n "$chemin" ] || continue
  # Un chemin du dépôt, rien d'autre : ni absolu, ni remontée, ni un dossier dont le site a besoin pour servir.
  case "$chemin" in
    /*|*..*|*'*'*|*'?'*) echo "REFUS : chemin exclu invalide : $chemin"; exit 1 ;;
    public|src|vendor|config|bin|templates|migrations|composer.json|composer.lock) echo "REFUS : $chemin ne peut pas être exclu, le site en a besoin."; exit 1 ;;
  esac
  if [ -e "$construction/$chemin" ]; then rm -rf "${construction:?}/$chemin"; exclus=$((exclus + 1)); fi
done < "$liste"
echo "zones exclues : $exclus retirées de la version"
# Ceinture : l'outil de relecture des textes ne part jamais en production (Xavier, 2026-12-04).
if [ -e "$construction/public/relecture-textes" ] || [ -e "$construction/relecture" ]; then
  echo "REFUS : ce commit porte encore l'outil de relecture des textes (public/relecture-textes, relecture/)."; exit 1
fi
for t in $TEMOINS; do
  [ -f "$construction/public$t" ] || { echo "REFUS : témoin de la sonde absent du commit : public$t"; exit 1; }
done
printf '%s\n' "$commit" > "$construction/REVISION"
mkdir -p "$construction/var/cache"
( cd "$construction" && composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --quiet )
echo "$(du -sh "$construction" | cut -f1), $(find "$construction" -type f | wc -l) fichiers"

etape "Avant l'envoi : réglages du serveur"
# Rien n'est envoyé tant que le serveur n'a pas ses réglages. Les valeurs ne sortent jamais : seuls leurs noms.
"${SSH[@]}" bash -s -- "$APP" "$PHP_DISTANT" "$URL" <<'DISTANT'
set -euo pipefail
app="$1"; php="$2"; url="$3"
cd "$HOME/$app" 2>/dev/null || { echo "REFUS : dossier $app absent sur le serveur."; exit 1; }
refus=0
dire() { echo "REFUS : $1"; refus=1; }
command -v "$php" > /dev/null || dire "$php introuvable sur le serveur."
"$php" -m 2>/dev/null | grep -qix bcmath || dire "extension bcmath absente de $php (QR-facture)."
[ -f partage/.env ] || { echo "REFUS : partage/.env absent. Le créer d'après .env.example, en 600, avant le premier déploiement."; exit 1; }
[ -f partage/.env.structure ] || dire "partage/.env.structure absent (DB_STRUCTURE_UTILISATEUR, DB_STRUCTURE_MOT_DE_PASSE)."
for f in partage/.env partage/.env.structure; do
  [ ! -f "$f" ] || [ "$(stat -c %a "$f")" = "600" ] || dire "$f doit être en 600."
done
val() { grep -E "^$1=" partage/.env | tail -1 | cut -d= -f2- | sed -e "s/^['\"]//" -e "s/['\"]\$//"; }
vaut() { [ "$(val "$1")" = "$2" ] || dire "$1 doit valoir $2."; }
rempli() { [ -n "$(val "$1")" ] || dire "$1 est vide."; }
vaut APP_ENV prod
vaut APP_URL "$url"
vaut MESSAGERIE smtp
rempli MAILER_DSN
rempli COURRIELS_EXPEDITEUR
[ -z "$(val COURRIELS_REDIRIGER_VERS)" ] || dire "COURRIELS_REDIRIGER_VERS est rempli : les courriels des clients partiraient tous à une seule adresse."
[ "$(val RELECTURE_TEXTES)" != "1" ] || dire "RELECTURE_TEXTES=1 est un réglage du site de test."
rempli ALERTES_A
vaut TRANSCRIPTION api
rempli TRANSCRIPTION_CLE
vaut EXTRACTION api
rempli EXTRACTION_CLE
vaut ADRESSES swisstopo
vaut REGISTRE_COMMERCE lindas
rempli SECOND_FACTEUR_CLE
rempli DB_HOTE
rempli DB_MOT_DE_PASSE
base="$(val DB_NOM)"
[ -n "$base" ] || dire "DB_NOM est vide."
case "$base" in *_test|*test*) dire "DB_NOM ($base) ressemble à une base de test." ;; esac
ffmpeg="$(val FFMPEG)"; ffmpeg="${ffmpeg/#\~/$HOME}"
if [ -n "$ffmpeg" ] && { [ -x "$ffmpeg" ] || command -v "$ffmpeg" > /dev/null; }; then
  echo "ffmpeg : $("$ffmpeg" -version 2>/dev/null | head -1 | cut -c1-80)"
else
  dire "FFMPEG ne désigne pas un programme exécutable."
fi
echo "purge de l'audio : $(grep -qx 'PURGE_AUDIO=1' partage/.env && echo allumée || echo 'éteinte (E7)')"
echo "indexation : $([ "$(val INDEXABLE)" = "1" ] && echo 'ouverte (INDEXABLE=1)' || echo fermée)"
[ "$refus" = "0" ] || exit 1
echo "réglages du serveur : complets"
DISTANT

etape "Envoi"
"${SSH[@]}" "mkdir -p $APP/releases/$commit $APP/partage"
rsync -a --delete -e "ssh -i $CLE -o IdentitiesOnly=yes -o BatchMode=yes -p $PORT" "$construction/" "$CIBLE:$APP/releases/$commit/"
"${SSH[@]}" "chmod 711 $APP/releases && chmod 755 $APP/releases/$commit && chmod 700 $APP/partage"
echo "$APP/releases/$commit"

etape "Liens, IA, migrations, bascule, cron"
precedent="$("${SSH[@]}" bash -s -- "$APP" "$commit" "$PHP_DISTANT" "$GARDER" <<'DISTANT'
set -euo pipefail
app="$1"; commit="$2"; php="$3"; garder="$4"
cd "$HOME/$app"
r="releases/$commit"
precedent="$(readlink current 2>/dev/null || true)"
ln -sfn ../../partage/.env "$r/.env"
ln -sfn ../../partage/.env.structure "$r/.env.structure"
for d in audio logos log sessions courriels alertes payrexx; do mkdir -p "partage/var/$d"; rm -rf "$r/var/$d"; ln -sfn "../../../partage/var/$d" "$r/var/$d"; done
# Le message de Dotenv recopie la ligne fautive, mot de passe compris (incident du 2026-11-14) : seul son numéro sort.
( cd "$r" && "$php" -r '
  require "vendor/autoload.php";
  try { (new Symfony\Component\Dotenv\Dotenv())->parse((string) file_get_contents(".env"), ".env"); }
  catch (Symfony\Component\Dotenv\Exception\FormatException $e) {
    fwrite(STDERR, "REFUS : .env illisible à la ligne " . $e->getContext()->getLineno() . " (valeur avec espace, # ou \$ : la mettre entre apostrophes).\n");
    exit(1);
  }' ) || exit 1
# Jeton, produit et modèles de l'IA : n'envoie ni audio ni texte (docs/DEPLOIEMENT.md, IA d'Infomaniak).
( cd "$r" && "$php" bin/verifier-ia >&2 ) || { echo "REFUS : bin/verifier-ia en échec, rien n'est basculé." >&2; exit 1; }
( cd "$r" && "$php" vendor/bin/doctrine-migrations migrate --no-interaction --allow-no-migration >&2 )
# robots.txt de ce site, d'après son .env (INDEXABLE) : sans ce fichier, Infomaniak sert le sien à la place de
# l'application (2026-12-04). La garde couvre le retour arrière vers une version sans la commande.
[ ! -f "$r/bin/robots" ] || ( cd "$r" && "$php" bin/robots > public/robots.txt.neuf && mv -f public/robots.txt.neuf public/robots.txt )
ln -sfn "$r" current.nouveau && mv -Tf current.nouveau current
[ "$(readlink public 2>/dev/null)" = "current/public" ] || echo "ALERTE : $app/public ne pointe pas sur current/public" >&2
for v in $(ls -1dt releases/*/ | sed 's#/$##' | tail -n +"$((garder + 1))"); do
  if [ "$v" != "$r" ]; then rm -rf "$v"; fi
done
# Les mêmes tâches que sur le test (outils/deployer-test.sh, où chaque ligne est expliquée).
journal="\$HOME/$app/partage/var/log/cron.log"
ligne="* * * * * cd \$HOME/$app/current && $php bin/traiter-file --silencieux >> $journal 2>&1"
purge="17 3 * * * grep -qx 'PURGE_AUDIO=1' \$HOME/$app/partage/.env && cd \$HOME/$app/current && $php bin/purger-audio >> $journal 2>&1"
rappels="*/10 * * * * cd \$HOME/$app/current && $php bin/rappeler-demos >> $journal 2>&1"
demos="27 3 * * * cd \$HOME/$app/current && test -f bin/supprimer-demos && $php bin/supprimer-demos >> $journal 2>&1"
offres="*/10 * * * * cd \$HOME/$app/current && test -f bin/rappeler-offres && $php bin/rappeler-offres >> $journal 2>&1"
gratuits="*/10 * * * * cd \$HOME/$app/current && test -f bin/rappeler-gratuits && $php bin/rappeler-gratuits >> $journal 2>&1"
# La table des tâches est commune au test et à la production (même utilisateur) : ne retirer que les lignes de
# ce site, reconnues à son dossier. Les lignes du test restent.
# Récapitulatif de Xavier (registre D-0084) : chaque matin à 7 h 05, seulement s'il y a du nouveau. Même garde « test -f ».
recap="5 7 * * * cd \$HOME/$app/current && test -f bin/recapituler && $php bin/recapituler >> $journal 2>&1"
# Prélèvements par Dicta (registre D-0399) : chaque heure à la 35e minute ; sans Payrexx réglé dans le .env, rien.
prelever="35 * * * * cd \$HOME/$app/current && test -f bin/prelever && $php bin/prelever >> $journal 2>&1"
# Surveillance de sécurité (registres D-0420, D-0421) : chaque heure à la 50e minute, un courriel si un seuil est franchi.
surveiller="50 * * * * cd \$HOME/$app/current && test -f bin/surveiller && $php bin/surveiller >> $journal 2>&1"
( crontab -l 2>/dev/null | grep -v -F "/$app/" || true
  echo "$ligne"; echo "$purge"; echo "$rappels"; echo "$demos"; echo "$offres"; echo "$gratuits"; echo "$recap"; echo "$prelever"; echo "$surveiller" ) | crontab -
echo "$precedent"
DISTANT
)"
echo "en service : releases/$commit ; précédente : ${precedent:-aucune}"

etape "Attente de la nouvelle version"
"${SSH[@]}" bash -s -- "$URL" "$commit" <<'DISTANT' || echo "ALERTE : /sante n'annonce pas encore $commit, la sonde tranchera"
for i in $(seq 1 30); do
  curl -s -m 10 "$1/sante" | grep -q "\"commit\":\"$2\"" && { echo "/sante annonce $2 après $((i * 5 - 5)) s"; exit 0; }
  sleep 5
done
exit 1
DISTANT

etape "Sonde d'exposition"
if sonde "$commit"; then
  echo; echo "EN PRODUCTION : $commit sur $URL"
  echo "Rappel : sauvegarde propre à poser (E1, filet : la sauvegarde quotidienne d'Infomaniak) ; ni maintenance ni retour arrière de la base (E3)."
  exit 0
fi
if [ -n "$precedent" ] && [ "$precedent" != "releases/$commit" ]; then
  etape "Sonde rouge : retour à $precedent"
  "${SSH[@]}" "cd $APP && ln -sfn '$precedent' current.nouveau && mv -Tf current.nouveau current"
  sonde "$(basename "$precedent")" || echo "ALERTE CRITIQUE : la version précédente est rouge elle aussi."
else
  etape "Sonde rouge, aucune version précédente : le site est fermé"
  "${SSH[@]}" "cd $APP && rm -f current"
  echo "Lien current retiré : le site ne sert plus rien tant que la cause n'est pas corrigée."
fi
exit 1

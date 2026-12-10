#!/usr/bin/env bash
# CI directe (sans GitHub Actions) — même base que credits-management (scripts/direct/ci.sh) et la chaîne locale
# (~/ll-it-sc/projets/infra/ci-k3s/chaine-locale). Rejoue sur un commit exact les contrôles bloquants des workflows
# .github/workflows/phpunit.yml et secrets.yml, plus les tests unitaires du front.
#
#   scripts/direct/ci.sh [<commit>] [--statut] [--db sqlite|mysql|pgsql|tous] [--mesure]
#
# <commit> : défaut HEAD. Testé dans une copie propre (git worktree détaché dans un dossier temporaire) : ni .env, ni
#            fichiers non suivis, ni modifications locales.
# --statut : publie le résultat sur le commit (statuts GitHub). Les statuts de commit ne passent pas par GitHub
#            Actions : ils restent disponibles quand Actions est bloqué.
# --db     : moteur de la suite PHPUnit (chantier docs/chantiers/MIGRATION_POSTGRESQL.md) :
#            sqlite (défaut) : contrôles actuels, statut « direct-ci », le seul exigé avant une fusion ;
#            mysql  : suite sur MySQL 8.0 (moteur de la prod), statut « direct-ci-mysql » ;
#            pgsql  : suite sur PostgreSQL 15 (comme Cloud SQL), schéma de base database/schema/pgsql-schema.sql,
#                     statut « direct-ci-pgsql » ;
#            tous   : sqlite (direct-ci), puis mysql et pgsql, chacun sous son statut ; échoue si l'un échoue.
# --mesure : n'échoue pas sur les tests rouges, écrit la liste des rouges par moteur (echecs-<moteur>.txt) et, avec
#            mysql et pgsql, l'écart propre à PostgreSQL (ecart-pgsql.txt). Incompatible avec --statut.
#
# Jobs : secrets (gitleaks, commits absents de origin/main) et front (vitest) avec sqlite ; phpunit sur chaque moteur
# demandé. MySQL et PostgreSQL tournent sur tmpfs dans un réseau Docker dédié, aucun port publié.
# Prérequis : git, docker, node/npm ; gh pour --statut. Journaux : ${DIRECT_LOG_DIR:-/tmp/ci-direct}/byc-<commit court>/.
set -euo pipefail

COMMIT=HEAD
STATUT=0
DB=sqlite
MESURE=0
while [ "$#" -gt 0 ]; do
  case "$1" in
    --statut) STATUT=1 ;;
    --db) DB="${2:-}"; shift ;;
    --mesure) MESURE=1 ;;
    -h|--help) sed -n '2,24p' "$0"; exit 0 ;;
    -*) echo "option inconnue : $1" >&2; exit 2 ;;
    *) COMMIT="$1" ;;
  esac
  shift
done
case "$DB" in
  sqlite) MOTEURS=(sqlite) ;;
  mysql) MOTEURS=(mysql) ;;
  pgsql) MOTEURS=(pgsql) ;;
  tous) MOTEURS=(sqlite mysql pgsql) ;;
  *) echo "--db : sqlite, mysql, pgsql ou tous" >&2; exit 2 ;;
esac
[ "$MESURE" = 0 ] || [ "$STATUT" = 0 ] || { echo "--mesure ne publie pas de statut" >&2; exit 2; }

ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"
GH_REPO="${GH_REPO:-olegrand1976/bookyourcoach}"
heure() { TZ=Europe/Brussels date +%H:%M:%S; }
etape() { echo "== $(heure) $*"; }

for outil in git docker node npm python3; do
  command -v "$outil" >/dev/null || { echo "outil manquant : $outil" >&2; exit 1; }
done
[ "$STATUT" = 0 ] || command -v gh >/dev/null || { echo "outil manquant : gh (--statut)" >&2; exit 1; }

git fetch -q origin main 2>/dev/null || echo "AVERTISSEMENT : fetch de origin/main impossible, référence locale utilisée"
SHA="$(git rev-parse --verify "${COMMIT}^{commit}")"
SHORT="${SHA::12}"
etape "commit ${SHORT} ($(git log -1 --format=%s "$SHA" | cut -c1-80)), moteur(s) : ${MOTEURS[*]}"

LOG_DIR="${DIRECT_LOG_DIR:-${TMPDIR:-/tmp}/ci-direct}/byc-${SHORT}"
mkdir -p "$LOG_DIR"
WT="$(mktemp -d "${TMPDIR:-/tmp}/byc-ci-XXXXXX")"
# Étiquette tirée du Dockerfile du commit : une autre CI lancée en même temps sur une branche à l'ancien Dockerfile
# (sans pdo_pgsql) ne peut plus remplacer l'image sous la même étiquette.
IMAGE_PHP="byc-php-test:$(git show "${SHA}:docker/php-test/Dockerfile" | sha256sum | cut -c1-12)"
NOM="byc-ci-${SHORT}-$$"
CACHE_COMPOSER="${XDG_CACHE_HOME:-$HOME/.cache}/byc-ci/composer"
mkdir -p "$CACHE_COMPOSER"

contexte() { case "$1" in sqlite) echo direct-ci ;; *) echo "direct-ci-$1" ;; esac; }
statut() { # statut <moteur> <state> <description>
  [ "$STATUT" = 1 ] || return 0
  gh api -X POST "repos/${GH_REPO}/statuses/${SHA}" -f state="$2" -f context="$(contexte "$1")" \
    -f description="$(hostname -s) · $3" >/dev/null || echo "AVERTISSEMENT : statut non publié" >&2
}
nettoyer() {
  docker rm -f "${NOM}-db" >/dev/null 2>&1 || true
  docker network rm "$NOM" >/dev/null 2>&1 || true
  git worktree remove --force "$WT" >/dev/null 2>&1 || rm -rf "$WT"
}
DEBUT=$(date +%s)
minutes() { echo $(( ($(date +%s) - DEBUT) / 60 )); }
ECHECS=()
# echec <moteur> <job> : statut du moteur en échec ; on continue avec les autres moteurs (--db tous).
echec() {
  statut "$1" failure "$2 en échec, $(minutes) min"
  echo "ÉCHEC : $2 (journal : $LOG_DIR/$2.log)" >&2
  tail -n 25 "$LOG_DIR/$2.log" >&2 || true
  ECHECS+=("$2")
}
trap nettoyer EXIT

for m in "${MOTEURS[@]}"; do statut "$m" pending "CI en cours"; done
git worktree add -q --detach "$WT" "$SHA"
cd "$WT"

etape "image PHP de test (docker/php-test)"
docker build -q -f docker/php-test/Dockerfile -t "$IMAGE_PHP" . >"$LOG_DIR/image.log" 2>&1 || {
  for m in "${MOTEURS[@]}"; do echec "$m" image; done; exit 1; }

# php_run <réseau|-> <commande> [-e VAR=…]… : conteneur PHP sur la copie de travail, utilisateur courant.
php_run() {
  local reseau="$1" cmd="$2"; shift 2
  local opts=()
  [ "$reseau" = - ] || opts=(--network "$reseau")
  docker run --rm "${opts[@]}" --user "$(id -u):$(id -g)" -v "$WT:/var/www/html" -v "$CACHE_COMPOSER:/composer-cache" \
    -w /var/www/html -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -e COMPOSER_CACHE_DIR=/composer-cache \
    -e COMPOSER_ALLOW_SUPERUSER=1 "$@" "$IMAGE_PHP" sh -c "$cmd"
}

# Rouges d'un rapport JUnit : un « Classe::test » par ligne.
lister_rouges() { # lister_rouges <junit.xml> <sortie>
  python3 - "$1" "$2" <<'PY'
import sys, xml.etree.ElementTree as ET
racine = ET.parse(sys.argv[1]).getroot()
cas = list(racine.iter("testcase"))
rouges = sorted({f"{c.get('class') or c.get('classname')}::{c.get('name')}" for c in cas
                 if c.find("failure") is not None or c.find("error") is not None})
open(sys.argv[2], "w").write("\n".join(rouges) + ("\n" if rouges else ""))
print(f"{len(cas)} tests, {len(rouges)} rouges")
PY
}

PHPUNIT='mkdir -p storage/logs && php -d memory_limit=1G vendor/bin/phpunit --log-junit storage/logs/junit.xml'
[ "$MESURE" = 0 ] || PHPUNIT="$PHPUNIT || true"

etape "composer install"
php_run - 'composer install --no-interaction --prefer-dist --no-progress' >"$LOG_DIR/composer.log" 2>&1 || {
  for m in "${MOTEURS[@]}"; do echec "$m" composer; done; exit 1; }

phpunit_moteur() { # phpunit_moteur <sqlite|mysql|pgsql>
  local moteur="$1" image_db port_db user_db
  local db_run=() db_pret=() env_db=()
  rm -f "$WT/storage/logs/junit.xml"
  if [ "$moteur" = sqlite ]; then
    etape "phpunit sur SQLite"
    php_run - "mkdir -p database && touch database/testing.sqlite && $PHPUNIT" >"$LOG_DIR/phpunit-sqlite.log" 2>&1 \
      || { echec sqlite phpunit-sqlite; return 1; }
  else
    if [ "$moteur" = mysql ]; then
      etape "MySQL 8.0 (tmpfs)"
      image_db=mysql:8.0; port_db=3306; user_db=root
      db_run=(--tmpfs /var/lib/mysql -e MYSQL_ROOT_PASSWORD=password -e MYSQL_DATABASE=testing)
      db_args=(--default-authentication-plugin=mysql_native_password)
      db_pret=(mysql -uroot -ppassword -e 'SELECT 1' testing)
    else
      etape "PostgreSQL 15 (tmpfs)"
      image_db=postgres:15; port_db=5432; user_db=postgres
      # Collation ICU « und » comme la cible Cloud SQL (même choix qu'Infiswap) : tri proche de utf8mb4_unicode_ci.
      db_run=(--tmpfs /var/lib/postgresql/data -e POSTGRES_PASSWORD=password -e POSTGRES_DB=testing
        -e POSTGRES_INITDB_ARGS="--locale-provider=icu --icu-locale=und --locale=en_US.UTF-8")
      db_args=()
      db_pret=(psql -U postgres -d testing -tAc 'SELECT 1')
    fi
    docker rm -f "${NOM}-db" >/dev/null 2>&1 || true
    # Sous-shell : son « exit » ne sort que de l'attente.
    (
      docker run -d --name "${NOM}-db" --network "$NOM" "${db_run[@]}" "$image_db" "${db_args[@]}" &&
      for _ in $(seq 1 60); do
        docker exec "${NOM}-db" "${db_pret[@]}" >/dev/null 2>&1 && exit 0
        sleep 2
      done
      echo "base pas prête après 120 s"; docker logs "${NOM}-db" 2>&1 | tail -20; exit 1
    ) >"$LOG_DIR/db-${moteur}.log" 2>&1 || { echec "$moteur" "db-${moteur}"; return 1; }

    etape "phpunit sur ${moteur}"
    env_db=(-e TEST_DB_CONNECTION="$moteur" -e DB_CONNECTION="$moteur" -e DB_HOST="${NOM}-db" -e DB_PORT="$port_db"
      -e DB_DATABASE=testing -e DB_USERNAME="$user_db" -e DB_PASSWORD=password)
    php_run "$NOM" "$PHPUNIT" "${env_db[@]}" >"$LOG_DIR/phpunit-${moteur}.log" 2>&1 \
      || { echec "$moteur" "phpunit-${moteur}"; return 1; }
    docker rm -f "${NOM}-db" >/dev/null 2>&1 || true
  fi
  if [ "$MESURE" = 1 ]; then
    if [ -f "$WT/storage/logs/junit.xml" ]; then
      etape "${moteur} : $(lister_rouges "$WT/storage/logs/junit.xml" "$LOG_DIR/echecs-${moteur}.txt")"
      cp "$WT/storage/logs/junit.xml" "$LOG_DIR/junit-${moteur}.xml"
    else
      echec "$moteur" "phpunit-${moteur}"; return 1
    fi
  fi
}

docker network create "$NOM" >/dev/null 2>&1 || { for m in "${MOTEURS[@]}"; do echec "$m" reseau; done; exit 1; }

for moteur in "${MOTEURS[@]}"; do
  if [ "$moteur" = sqlite ]; then
    etape "secrets (gitleaks)"
    BASE="$(git merge-base "$SHA" origin/main 2>/dev/null || true)"
    RANGE="${BASE:+${BASE}..}${SHA}"
    [ "$BASE" = "$SHA" ] && RANGE="${SHA}~1..${SHA}"
    # Copie de travail liée : son .git pointe vers le dépôt principal, monté au même chemin dans le conteneur.
    COMMUN="$(cd "$(git rev-parse --git-common-dir)" && pwd)"
    if ! docker run --rm -v "$WT:$WT" -v "$COMMUN:$COMMUN:ro" -w "$WT" \
        -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0='*' \
        zricethezav/gitleaks:v8.24.0 \
        detect --source="$WT" --config="$WT/.gitleaks.toml" --log-opts="$RANGE" --redact --no-banner \
        >"$LOG_DIR/secrets.log" 2>&1 || grep -q "partial scan" "$LOG_DIR/secrets.log"; then
      echec sqlite secrets; continue
    fi
    phpunit_moteur sqlite || continue
    etape "front (vitest)"
    ( cd frontend && npm ci --no-audit --no-fund && npm run test ) >"$LOG_DIR/front.log" 2>&1 || { echec sqlite front; continue; }
  else
    phpunit_moteur "$moteur" || continue
  fi
  statut "$moteur" success "CI verte, $(minutes) min"
  etape "$(contexte "$moteur") vert"
done

if [ "$MESURE" = 1 ] && [ -f "$LOG_DIR/echecs-mysql.txt" ] && [ -f "$LOG_DIR/echecs-pgsql.txt" ]; then
  etape "rouges sur PostgreSQL seulement (écart propre au moteur) :"
  LC_ALL=C comm -13 "$LOG_DIR/echecs-mysql.txt" "$LOG_DIR/echecs-pgsql.txt" | tee "$LOG_DIR/ecart-pgsql.txt"
  etape "rouges sur MySQL seulement :"
  LC_ALL=C comm -23 "$LOG_DIR/echecs-mysql.txt" "$LOG_DIR/echecs-pgsql.txt" | tee "$LOG_DIR/ecart-mysql.txt"
fi

if [ "${#ECHECS[@]}" -gt 0 ]; then
  etape "ÉCHEC en $(minutes) min : ${ECHECS[*]} (journaux : $LOG_DIR)"
  exit 1
fi
etape "CI verte en $(minutes) min (journaux : $LOG_DIR)"

#!/usr/bin/env bash
# Chantier PostgreSQL de BookYourCoach (docs/chantiers/MIGRATION_POSTGRESQL.md), lot 1 : génère le schéma de base
# PostgreSQL database/schema/pgsql-schema.sql à partir des migrations MySQL existantes. Même méthode qu'Infiswap France.
#
#   scripts/postgresql/generer-schema.sh [<commit>]
#
# Les migrations historiques sont écrites pour MySQL (ENUM modifiés par ALTER … MODIFY, SHOW INDEX,
# information_schema) : on ne les porte pas. On les joue sur un MySQL 8.0 jetable et VIDE (jamais depuis la prod),
# pgloader convertit le résultat (schéma + données posées par les migrations + table migrations) vers un PostgreSQL 15
# jetable, puis pg_dump écrit le fichier. Laravel charge ce fichier sur une base pgsql vide avant de jouer les
# migrations qu'il ne contient pas : toute nouvelle migration doit donc tourner sur les deux moteurs.
#
# Conversions (scripts/postgresql/mysql-vers-pgsql.load) : tinyint(1) → boolean, entiers non signés → type signé plus
# large, enum → varchar + contrainte CHECK (comme Laravel sur pgsql, apres-chargement.sql), json → jsonb, dates
# « zéro » → NULL. Tout tourne dans Docker, aucun port publié. Prérequis : git, docker.
set -euo pipefail

COMMIT="${1:-HEAD}"
ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"
# Clé de test de phpunit.xml (jamais une clé réelle), lue plutôt que recopiée.
APP_KEY_TEST="$(grep -oE 'name="APP_KEY" value="[^"]+"' phpunit.xml | sed -E 's/.*value="([^"]+)"/\1/')"
SHA="$(git rev-parse --verify "${COMMIT}^{commit}")"
NOM="byc-pgschema-${SHA::12}-$$"
WT="$(mktemp -d "${TMPDIR:-/tmp}/byc-pgschema-XXXXXX")"
LOG_DIR="${DIRECT_LOG_DIR:-${TMPDIR:-/tmp}/ci-direct}/byc-pgschema-${SHA::12}"
CACHE_COMPOSER="${XDG_CACHE_HOME:-$HOME/.cache}/byc-ci/composer"
# Étiquette tirée du Dockerfile du commit : une autre CI lancée en même temps sur une branche à l'ancien Dockerfile
# (sans pdo_pgsql) ne peut plus remplacer l'image sous la même étiquette.
IMAGE_PHP="byc-php-test:$(git show "${SHA}:docker/php-test/Dockerfile" | sha256sum | cut -c1-12)"
mkdir -p "$LOG_DIR" "$CACHE_COMPOSER"
etape() { echo "== $(TZ=Europe/Brussels date +%H:%M:%S) $*"; }
nettoyer() {
  docker rm -f "${NOM}-mysql" "${NOM}-pg" >/dev/null 2>&1 || true
  docker network rm "$NOM" >/dev/null 2>&1 || true
  git worktree remove --force "$WT" >/dev/null 2>&1 || rm -rf "$WT"
}
echec() { echo "ÉCHEC : $1 (journal : $LOG_DIR/$1.log)" >&2; tail -n 25 "$LOG_DIR/$1.log" >&2 || true; exit 1; }
trap nettoyer EXIT

git worktree add -q --detach "$WT" "$SHA"
etape "image PHP de test (docker/php-test)"
docker build -q -f "$WT/docker/php-test/Dockerfile" -t "$IMAGE_PHP" "$WT" >"$LOG_DIR/image.log" 2>&1 || echec image

etape "MySQL 8.0 + PostgreSQL 15 (tmpfs)"
(
  docker network create "$NOM" &&
  docker run -d --name "${NOM}-mysql" --network "$NOM" --tmpfs /var/lib/mysql \
    -e MYSQL_ROOT_PASSWORD=password -e MYSQL_DATABASE=testing mysql:8.0 \
    --default-authentication-plugin=mysql_native_password &&
  docker run -d --name "${NOM}-pg" --network "$NOM" --tmpfs /var/lib/postgresql/data \
    -e POSTGRES_PASSWORD=password -e POSTGRES_DB=testing \
    -e POSTGRES_INITDB_ARGS="--locale-provider=icu --icu-locale=und --locale=en_US.UTF-8" postgres:15 &&
  for _ in $(seq 1 60); do
    docker exec "${NOM}-mysql" mysql -uroot -ppassword -e 'SELECT 1' testing >/dev/null 2>&1 &&
      docker exec "${NOM}-pg" psql -U postgres -d testing -tAc 'SELECT 1' >/dev/null 2>&1 && exit 0
    sleep 2
  done
  exit 1
) >"$LOG_DIR/bases.log" 2>&1 || echec bases

etape "migrations MySQL"
docker run --rm --network "$NOM" --user "$(id -u):$(id -g)" \
  -v "$WT:/var/www/html" -v "$CACHE_COMPOSER:/composer-cache" -w /var/www/html \
  -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -e COMPOSER_CACHE_DIR=/composer-cache \
  -e APP_ENV=testing -e APP_KEY="$APP_KEY_TEST" \
  -e DB_CONNECTION=mysql -e DB_HOST="${NOM}-mysql" -e DB_PORT=3306 -e DB_DATABASE=testing \
  -e DB_USERNAME=root -e DB_PASSWORD=password \
  -e CACHE_STORE=array -e CACHE_DRIVER=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync -e LOG_CHANNEL=stderr \
  "$IMAGE_PHP" sh -c '
    set -e
    mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
    composer install --no-interaction --prefer-dist --no-progress
    php artisan migrate --force
  ' >"$LOG_DIR/migrations.log" 2>&1 || echec migrations

etape "pgloader MySQL → PostgreSQL"
sed -e "s/@MYSQL@/${NOM}-mysql/; s/@PG@/${NOM}-pg/" "$ROOT/scripts/postgresql/mysql-vers-pgsql.load" >"$LOG_DIR/charge.load"
docker run --rm --network "$NOM" -v "$LOG_DIR:/travail" dimitri/pgloader:latest \
  pgloader --on-error-stop /travail/charge.load >"$LOG_DIR/pgloader.log" 2>&1 || echec pgloader

etape "ENUM → varchar + CHECK"
docker exec -i "${NOM}-pg" psql -v ON_ERROR_STOP=1 -U postgres -d testing \
  <"$ROOT/scripts/postgresql/apres-chargement.sql" >"$LOG_DIR/apres.log" 2>&1 || echec apres

etape "pg_dump → database/schema/pgsql-schema.sql"
mkdir -p "$ROOT/database/schema"
{
  echo "-- Schéma de base PostgreSQL de BookYourCoach, généré par scripts/postgresql/generer-schema.sh"
  echo "-- depuis ${SHA::12} ($(git log -1 --format=%cs "$SHA")). Ne pas modifier à la main : régénérer."
  docker exec "${NOM}-pg" pg_dump -U postgres -d testing --no-owner --no-privileges --no-comments \
    | sed -e '/^SET default_table_access_method/d' -e '/^SELECT pg_catalog.set_config/d' -e '/^\\restrict/d' -e '/^\\unrestrict/d'
} >"$ROOT/database/schema/pgsql-schema.sql" 2>"$LOG_DIR/pg_dump.log" || echec pg_dump
etape "fait : database/schema/pgsql-schema.sql ($(wc -l <"$ROOT/database/schema/pgsql-schema.sql") lignes)"

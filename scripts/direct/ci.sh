#!/usr/bin/env bash
# CI directe (sans GitHub Actions) — même base que credits-management (scripts/direct/ci.sh) et la chaîne locale
# (~/ll-it-sc/projets/infra/ci-k3s/chaine-locale). Rejoue sur un commit exact les contrôles bloquants des workflows
# .github/workflows/phpunit.yml et secrets.yml, plus les tests unitaires du front.
#
#   scripts/direct/ci.sh [<commit>] [--statut]
#
# <commit> : défaut HEAD. Testé dans une copie propre (git worktree détaché dans un dossier temporaire) : ni .env, ni
#            fichiers non suivis, ni modifications locales.
# --statut : publie le résultat sur le commit (statut GitHub « direct-ci »). Les statuts de commit ne passent pas par
#            GitHub Actions : ils restent disponibles quand Actions est bloqué.
#
# Jobs, dans cet ordre :
#   secrets : gitleaks (config .gitleaks.toml) sur les commits de <commit> absents de origin/main ;
#   phpunit : image docker/php-test (docker run, sans compose), composer install, phpunit (SQLite) ;
#   front   : npm ci, npm run test (vitest) dans frontend/.
#
# Prérequis : git, docker, node/npm ; gh pour --statut. Journaux : ${DIRECT_LOG_DIR:-/tmp/ci-direct}/byc-<commit court>/.
set -euo pipefail

COMMIT=HEAD
STATUT=0
while [ "$#" -gt 0 ]; do
  case "$1" in
    --statut) STATUT=1 ;;
    -h|--help) sed -n '2,19p' "$0"; exit 0 ;;
    -*) echo "option inconnue : $1" >&2; exit 2 ;;
    *) COMMIT="$1" ;;
  esac
  shift
done

ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"
GH_REPO="${GH_REPO:-olegrand1976/bookyourcoach}"
heure() { TZ=Europe/Brussels date +%H:%M:%S; }
etape() { echo "== $(heure) $*"; }

for outil in git docker node npm; do
  command -v "$outil" >/dev/null || { echo "outil manquant : $outil" >&2; exit 1; }
done
[ "$STATUT" = 0 ] || command -v gh >/dev/null || { echo "outil manquant : gh (--statut)" >&2; exit 1; }

git fetch -q origin main 2>/dev/null || echo "AVERTISSEMENT : fetch de origin/main impossible, référence locale utilisée"
SHA="$(git rev-parse --verify "${COMMIT}^{commit}")"
SHORT="${SHA::12}"
etape "commit ${SHORT} ($(git log -1 --format=%s "$SHA" | cut -c1-80))"

LOG_DIR="${DIRECT_LOG_DIR:-${TMPDIR:-/tmp}/ci-direct}/byc-${SHORT}"
mkdir -p "$LOG_DIR"
WT="$(mktemp -d "${TMPDIR:-/tmp}/byc-ci-XXXXXX")"
IMAGE_PHP="byc-php-test:ci"

statut() { # statut <state> <description>
  [ "$STATUT" = 1 ] || return 0
  gh api -X POST "repos/${GH_REPO}/statuses/${SHA}" -f state="$1" -f context=direct-ci \
    -f description="$(hostname -s) · $2" >/dev/null || echo "AVERTISSEMENT : statut non publié" >&2
}
nettoyer() {
  git worktree remove --force "$WT" >/dev/null 2>&1 || rm -rf "$WT"
}
DEBUT=$(date +%s)
echec() { statut failure "$1 en échec, $(( ($(date +%s) - DEBUT) / 60 )) min"; echo "ÉCHEC : $1 (journal : $LOG_DIR/$1.log)" >&2; exit 1; }
trap nettoyer EXIT

statut pending "CI en cours"
git worktree add -q --detach "$WT" "$SHA"
cd "$WT"

etape "secrets (gitleaks)"
BASE="$(git merge-base "$SHA" origin/main 2>/dev/null || true)"
RANGE="${BASE:+${BASE}..}${SHA}"
[ "$BASE" = "$SHA" ] && RANGE="${SHA}~1..${SHA}"
# Copie de travail liée : son .git pointe vers le dépôt principal, monté au même chemin dans le conteneur.
COMMUN="$(cd "$(git rev-parse --git-common-dir)" && pwd)"
docker run --rm -v "$WT:$WT" -v "$COMMUN:$COMMUN:ro" -w "$WT" \
  -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0='*' \
  zricethezav/gitleaks:v8.24.0 \
  detect --source="$WT" --config="$WT/.gitleaks.toml" --log-opts="$RANGE" --redact --no-banner \
  >"$LOG_DIR/secrets.log" 2>&1 || echec secrets
grep -q "partial scan" "$LOG_DIR/secrets.log" && echec secrets

etape "phpunit (docker/php-test)"
{
  docker build -q -f docker/php-test/Dockerfile -t "$IMAGE_PHP" . &&
  docker run --rm --user "$(id -u):$(id -g)" -v "$WT:/var/www/html" -w /var/www/html \
    -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -e COMPOSER_ALLOW_SUPERUSER=1 "$IMAGE_PHP" sh -c \
    'mkdir -p database && touch database/testing.sqlite && composer install --no-interaction --prefer-dist --no-progress && php -d memory_limit=1G vendor/bin/phpunit'
} >"$LOG_DIR/phpunit.log" 2>&1 || echec phpunit

etape "front (vitest)"
( cd frontend && npm ci --no-audit --no-fund && npm run test ) >"$LOG_DIR/front.log" 2>&1 || echec front

DUREE=$(( ($(date +%s) - DEBUT) / 60 ))
statut success "CI verte, ${DUREE} min"
etape "CI verte en ${DUREE} min (journaux : $LOG_DIR)"

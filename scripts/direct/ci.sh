#!/usr/bin/env bash
# CI directe (sans GitHub Actions) : rejoue sur un commit exact les contrôles bloquants des workflows « PHPUnit »
# (.github/workflows/phpunit.yml) et « Détection de secrets » (.github/workflows/secrets.yml), sur la machine locale
# (Z620, dellstation, i3…). Décision d'Olivier du 30/11/2026 : GitHub Actions en dernier recours seulement ; la chaîne
# locale appelle ce script.
#
#   scripts/direct/ci.sh [<commit>] [--statut]
#
# <commit>   : défaut HEAD. Testé dans une copie propre (git worktree détaché dans un dossier temporaire) : ni .env, ni
#              fichiers non suivis, ni modifications locales.
# --statut   : publie le résultat sur le commit (statut GitHub « direct-ci », visible sur la PR). Les statuts de
#              commit ne passent pas par GitHub Actions.
#
# Jobs rejoués, dans cet ordre (mêmes commandes que les workflows ; À GARDER SYNCHRONES, contrôlé par
# scripts/direct/coherence_test.sh) :
#   gitleaks : gitleaks (image officielle ghcr.io/gitleaks/gitleaks) avec .gitleaks.toml sur les commits propres au
#              commit testé : origin/main..<commit> (comme sur une pull request), ou le seul <commit> s'il est déjà
#              sur main/develop (comme sur un push) ;
#   phpunit  : PHP 8.3 (conteneur officiel php:8.3-cli + gd, extensions du workflow incluses, memory_limit=1G), composer
#              install --no-interaction --prefer-dist --optimize-autoloader, base SQLite database/testing.sqlite,
#              php -d memory_limit=1G vendor/bin/phpunit (suite complète).
#
# Prérequis : git, Docker ; gh pour --statut. Journaux : ${DIRECT_LOG_DIR:-/tmp/ci-direct}/<commit court>/.
set -euo pipefail

PHP_IMAGE=php:8.3-cli
PHP_CI_IMAGE=ci-direct/bookyourcoach-php:8.3
COMPOSER_IMAGE=composer:2
GITLEAKS_IMAGE=ghcr.io/gitleaks/gitleaks:v8.24.3
COMMIT=HEAD
STATUT=0
while [ "$#" -gt 0 ]; do
  case "$1" in
    --statut) STATUT=1 ;;
    -h|--help) sed -n '2,23p' "$0"; exit 0 ;;
    -*) echo "option inconnue : $1" >&2; exit 2 ;;
    *) COMMIT="$1" ;;
  esac
  shift
done

ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"
GIT_COMMUN="$(cd "$(git rev-parse --git-common-dir)" && pwd)"
GH_REPO="${GH_REPO:-olegrand1976/bookyourcoach}"
heure() { TZ=Europe/Brussels date +%H:%M:%S; }
etape() { echo "== $(heure) $*"; }

for outil in git docker; do
  command -v "$outil" >/dev/null || { echo "outil manquant : $outil" >&2; exit 1; }
done
[ "$STATUT" = 0 ] || command -v gh >/dev/null || { echo "outil manquant : gh (--statut)" >&2; exit 1; }

git fetch -q origin 2>/dev/null || echo "AVERTISSEMENT : fetch de origin impossible, références locales utilisées"
SHA="$(git rev-parse --verify "${COMMIT}^{commit}")"
SHORT="${SHA::12}"
etape "commit ${SHORT} ($(git log -1 --format=%s "$SHA" | cut -c1-80))"

LOG_DIR="${DIRECT_LOG_DIR:-${TMPDIR:-/tmp}/ci-direct}/${SHORT}"
mkdir -p "$LOG_DIR"
MACHINE="$(hostname -s)"
statut() { # état description
  [ "$STATUT" = 1 ] || return 0
  gh api -X POST "repos/${GH_REPO}/statuses/${SHA}" -f state="$1" -f context=direct-ci \
    -f description="$(printf '%s' "$2 (${MACHINE})" | cut -c1-140)" >/dev/null || echo "statut GitHub non publié" >&2
}

# --- Copie propre du commit ----------------------------------------------------------------------------------------
TRAVAIL="$(mktemp -d "${TMPDIR:-/tmp}/ci-direct-${SHORT}-XXXXXX")"
SRC="$TRAVAIL/src"
nettoyer() {
  git -C "$ROOT" worktree remove --force "$SRC" >/dev/null 2>&1 || true
  # Docker non rootless : fichiers créés par root dans les conteneurs, supprimés par un conteneur.
  rm -rf "$TRAVAIL" 2>/dev/null || docker run --rm -v "$TRAVAIL:/t" alpine:3.20 rm -rf /t/src >/dev/null 2>&1 || true
  rm -rf "$TRAVAIL" 2>/dev/null || true
  git -C "$ROOT" worktree prune >/dev/null 2>&1 || true
}
trap nettoyer EXIT
trap 'exit 130' INT TERM HUP
git worktree add -q --detach "$SRC" "$SHA"

job() { # nom commande… (lancée dans la copie propre, journal à part)
  local nom="$1"; shift
  local t0; t0=$(date +%s)
  etape "${nom} (journal : ${LOG_DIR}/${nom}.log)"
  # Sous-shell en arrière-plan puis wait : dans un « if », set -e serait ignoré et une étape en échec passerait.
  (cd "$SRC" && "$@") >"${LOG_DIR}/${nom}.log" 2>&1 &
  if ! wait "$!"; then
    tail -40 "${LOG_DIR}/${nom}.log"
    echo "== ${nom} : ÉCHEC"
    statut failure "${nom} en échec"
    exit 1
  fi
  echo "== ${nom} : OK ($(( $(date +%s) - t0 )) s)"
}

job_gitleaks() {
  local plage b
  plage="origin/main..${SHA}"
  for b in main develop; do
    if git rev-parse -q --verify "refs/remotes/origin/${b}" >/dev/null && git merge-base --is-ancestor "$SHA" "origin/${b}"; then
      plage="${SHA}^..${SHA}"   # déjà intégré : seulement ce commit (comme l'analyse d'un push)
    fi
  done
  [ -n "$(git rev-list "$plage" 2>/dev/null | head -1)" ] || plage="${SHA}^..${SHA}"
  echo "commits analysés : ${plage}"
  # Le worktree référence le dépôt commun : monté au même chemin. GITLEAKS_CONFIG=.gitleaks.toml comme le workflow.
  docker run --rm --user 0 -v "$PWD:$PWD" -v "$GIT_COMMUN:$GIT_COMMUN:ro" -w "$PWD" \
    -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0='*' \
    -e GITLEAKS_CONFIG=.gitleaks.toml \
    "$GITLEAKS_IMAGE" detect --source . --redact -v --exit-code=2 \
    --log-opts="--no-merges --first-parent ${plage}"
}
job_phpunit() {
  local cache="${XDG_CACHE_HOME:-$HOME/.cache}/ci-direct/composer"
  mkdir -p "$cache"
  # PHP 8.3 officiel + gd (présente d'office dans le PHP des runners GitHub, exigée par simplesoftwareio/simple-qrcode
  # dans composer.lock) + composer.
  docker build -q -t "$PHP_CI_IMAGE" - <<EOF
FROM ${COMPOSER_IMAGE} AS composer
FROM ${PHP_IMAGE}
RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg-dev libfreetype6-dev unzip git \\
 && docker-php-ext-configure gd --with-jpeg --with-freetype && docker-php-ext-install gd \\
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
EOF
  docker run --rm -v "$PWD:/app" -w /app -v "$cache:/tmp/composer-cache" -e COMPOSER_CACHE_DIR=/tmp/composer-cache \
    "$PHP_CI_IMAGE" bash -euo pipefail -c '
      php -v | sed -n 1p
      php -r "exit(PHP_MAJOR_VERSION.\".\".PHP_MINOR_VERSION === \"8.3\" ? 0 : 1);" || { echo "PHP 8.3 attendu"; exit 1; }
      modules="$(php -m)"  # lu une fois : « php -m | grep -q » échouerait par SIGPIPE (pipefail)
      for e in mbstring xml ctype fileinfo json tokenizer pdo pdo_sqlite sqlite3; do
        grep -qix "$e" <<<"$modules" || { echo "extension PHP manquante : $e"; exit 1; }
      done
      composer install --no-interaction --prefer-dist --optimize-autoloader
      mkdir -p database && touch database/testing.sqlite
      php -d memory_limit=1G vendor/bin/phpunit'
}
statut pending "tests en cours"
debut=$(date +%s)
if [ -f "$SRC/scripts/direct/coherence_test.sh" ]; then
  job coherence bash scripts/direct/coherence_test.sh
fi
job gitleaks job_gitleaks
job phpunit job_phpunit
duree=$(( ($(date +%s) - debut) / 60 ))
etape "tests verts sur ${SHORT} (${duree} min)"
statut success "gitleaks + phpunit verts en ${duree} min"

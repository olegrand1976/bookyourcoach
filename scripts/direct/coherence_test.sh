#!/usr/bin/env bash
# Cohérence des replis directs avec les workflows GitHub (décision d'Olivier du 30/11/2026 : GitHub Actions en dernier
# recours seulement) : échoue dès qu'un workflow change une commande que scripts/direct/ci.sh ou
# scripts/direct/deploy-prod-gcp.sh rejoue, ou ajoute un job. Contrôle textuel, sans réseau ni Docker. Lancé par
# scripts/direct/ci.sh (job « coherence »).
#
#   bash scripts/direct/coherence_test.sh
# shellcheck disable=SC2016  # motifs cherchés tels quels (${…} littéraux des workflows)
set -euo pipefail
cd "$(dirname "$0")/../.."
PHPUNIT_YML=.github/workflows/phpunit.yml
SECRETS_YML=.github/workflows/secrets.yml
PROD_YML=.github/workflows/deploy-production-security.yml
CI_SH=scripts/direct/ci.sh
PROD_SH=scripts/direct/deploy-prod-gcp.sh
ECHECS=0
ko() { echo "INCOHÉRENT : $*"; ECHECS=1; }
contient() { # fichier texte description
  grep -qF -- "$2" "$1" || ko "$3 : « $2 » absent de $1"
}
jobs_de() { awk '/^jobs:/{j=1; next} j && /^  [a-z0-9_-]+:$/ {sub(/^  /,""); sub(/:$/,""); print}' "$1" | sort | tr '\n' ' '; }

# --- PHPUnit → ci.sh (job phpunit) ----------------------------------------------------------------------------------
[ "$(jobs_de "$PHPUNIT_YML")" = "phpunit " ] || ko "jobs de ${PHPUNIT_YML} : « $(jobs_de "$PHPUNIT_YML")» ≠ « phpunit »"
contient "$PHPUNIT_YML" "php-version: '8.3'" "version de PHP"
contient "$CI_SH" 'PHP_IMAGE=php:8.3-cli' "version de PHP"
contient "$PHPUNIT_YML" 'extensions: mbstring, xml, ctype, fileinfo, json, tokenizer, pdo, pdo_sqlite, sqlite3' "extensions PHP"
contient "$CI_SH" 'for e in mbstring xml ctype fileinfo json tokenizer pdo pdo_sqlite sqlite3; do' "extensions PHP"
for cmd in \
  'composer install --no-interaction --prefer-dist --optimize-autoloader' \
  'mkdir -p database && touch database/testing.sqlite' \
  'php -d memory_limit=1G vendor/bin/phpunit'; do
  contient "$PHPUNIT_YML" "run: $cmd" "commande du workflow"
  contient "$CI_SH" "$cmd" "commande rejouée"
done

# --- Détection de secrets → ci.sh (job gitleaks) --------------------------------------------------------------------
[ "$(jobs_de "$SECRETS_YML")" = "gitleaks " ] || ko "jobs de ${SECRETS_YML} : « $(jobs_de "$SECRETS_YML")» ≠ « gitleaks »"
# Deux formes admises : l'action gitleaks (push / pull_request) ou, en lancement manuel seul, l'image gitleaks de
# même version que ci.sh sur une plage de commits (l'action analyserait tout l'historique, fuite de 2025 comprise).
if grep -qF 'uses: gitleaks/gitleaks-action@v2' "$SECRETS_YML"; then
  contient "$SECRETS_YML" 'GITLEAKS_CONFIG: .gitleaks.toml' "configuration gitleaks"
else
  img="$(sed -n 's/^GITLEAKS_IMAGE=//p' "$CI_SH")"
  contient "$SECRETS_YML" "uses: docker://${img}" "image gitleaks (même version que ${CI_SH})"
  contient "$SECRETS_YML" '--config=/github/workspace/.gitleaks.toml' "configuration gitleaks"
  contient "$SECRETS_YML" '--log-opts=' "plage de commits"
fi
contient "$CI_SH" 'GITLEAKS_CONFIG=.gitleaks.toml' "configuration gitleaks"
contient "$CI_SH" 'GITLEAKS_IMAGE=ghcr.io/gitleaks/gitleaks:v8' "image gitleaks"

# --- Déploiement GCP Cloud Run (prod) → deploy-prod-gcp.sh (manuel) --------------------------------------------------
[ "$(jobs_de "$PROD_YML")" = "build-images deploy notify prepare security-check test-deployment " ] \
  || ko "jobs de ${PROD_YML} : « $(jobs_de "$PROD_YML")» (à reporter dans ${PROD_SH} ; notify : sans objet hors GitHub)"
for v in GCP_PROJECT GCP_REGION AR_HOST AR_REPO API_SERVICE WEB_SERVICE MIGRATE_JOB; do
  val="$(awk -v k="  ${v}:" 'index($0,k)==1 {sub(/^[^:]*: */,""); print; exit}' "$PROD_YML")"
  [ -n "$val" ] || { ko "variable ${v} absente de ${PROD_YML}"; continue; }
  contient "$PROD_SH" "${v}=${val}" "variable ${v}"
done
for motif in \
  "request()->header('Authorization')" \
  "role !== 'admin'" \
  '"app/Http/Controllers/Api/AdminController.php"' \
  '"bootstrap/app.php"' \
  '--port=80' \
  '--port=3000' \
  '--args="artisan,migrate,--force"' \
  '--vpc-egress=private-ranges-only' \
  '--set-secrets="APP_KEY=bookyourcoach-app-key-prod:latest,DB_PASSWORD=bookyourcoach-database-url-password:latest"' \
  '"DB_DATABASE: bookyourcoach_prod"' \
  '"DB_USERNAME: byc_app"' \
  '--filter="metadata.name~^bookyourcoach-cron-"' \
  '/api/admin/dashboard'; do
  contient "$PROD_YML" "$motif" "étape de déploiement"
  contient "$PROD_SH" "$motif" "étape rejouée"
done
contient "$PROD_YML" 'context: ./frontend' "contexte web"
contient "$PROD_SH" './frontend' "contexte web"
contient "$PROD_YML" 'platforms: linux/amd64' "plateforme"
contient "$PROD_SH" '--platform linux/amd64' "plateforme"
contient "$PROD_YML" 'MAXMIND_LICENSE_KEY=${{ secrets.MAXMIND_LICENSE_KEY }}' "argument MaxMind"
contient "$PROD_SH" '--build-arg MAXMIND_LICENSE_KEY' "argument MaxMind"

if [ "$ECHECS" = 0 ]; then echo "replis directs cohérents avec les workflows"; else exit 1; fi

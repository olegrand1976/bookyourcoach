#!/usr/bin/env bash
# Déploiement MANUEL de la PRODUCTION GCP Cloud Run, sans GitHub Actions : mêmes étapes que « 🚀 Déploiement GCP Cloud
# Run » (.github/workflows/deploy-production-security.yml), qui part aujourd'hui sur chaque push de main. Décision
# d'Olivier du 30/11/2026 : GitHub Actions en dernier recours seulement ; la prod n'est JAMAIS lancée par la chaîne
# locale : ce script est lancé à la main, par Olivier, sur une machine où gcloud est déjà connecté.
#
#   scripts/direct/deploy-prod-gcp.sh [--commit <sha>] [--confirmer-prod] [--sans-build] [--sans-deploiement] [--force]
#
# Par défaut (sans --confirmer-prod) : essai à blanc — garde-fous et contrôle sécurité exécutés, commandes de build,
# push et gcloud seulement AFFICHÉES. Aucune écriture GCP.
# --confirmer-prod     : exécute vraiment (build + push Artifact Registry, gcloud run deploy, migrations, jobs cron,
#                        contrôles post-déploiement). Exige le statut « direct-ci » vert sur le commit (--force : passe
#                        outre, avertissement).
# --commit             : défaut la tête de origin/main ; doit être sur origin/main.
# --sans-build         : comme l'entrée skip_build (déploie le tag <sha> déjà présent dans Artifact Registry).
# --sans-deploiement   : comme l'entrée skip_deploy (build et push seulement).
# Identifiants : ceux de gcloud déjà présents sur la machine (gcloud auth login / compte de service activé). Jamais de
# clé dans le dépôt ni dans les journaux. MAXMIND_LICENSE_KEY facultatif (variable d'environnement, jamais affiché).
#
# Étapes (À GARDER SYNCHRONES avec le workflow, contrôlé par scripts/direct/coherence_test.sh) : prepare (tag = sha),
# security-check (php -l + absence d'auth manuelle), build-images (api : contexte ., web : contexte ./frontend,
# linux/amd64, tags latest et <sha>), deploy (API port 80, Web port 3000, job de migration, image des jobs
# bookyourcoach-cron-*), test-deployment (santé API, 401 admin, front 200).
set -euo pipefail

GCP_PROJECT=premedica-prod-2025
GCP_REGION=europe-west9
AR_HOST=europe-west1-docker.pkg.dev
AR_REPO=europe-west1-docker.pkg.dev/premedica-prod-2025/bookyourcoach
API_SERVICE=bookyourcoach-api-prod
WEB_SERVICE=bookyourcoach-web-prod
MIGRATE_JOB=bookyourcoach-migrate

COMMIT=""
CONFIRME=0
BUILD=1
DEPLOIEMENT=1
FORCE=0
while [ "$#" -gt 0 ]; do
  case "$1" in
    --commit) COMMIT="${2:?--commit <sha>}"; shift ;;
    --confirmer-prod) CONFIRME=1 ;;
    --dry-run) CONFIRME=0 ;;
    --sans-build) BUILD=0 ;;
    --sans-deploiement) DEPLOIEMENT=0 ;;
    --force) FORCE=1 ;;
    -h|--help) sed -n '2,24p' "$0"; exit 0 ;;
    *) echo "option inconnue : $1" >&2; exit 2 ;;
  esac
  shift
done

ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"
GH_REPO="${GH_REPO:-olegrand1976/bookyourcoach}"
etape() { echo "== $(TZ=Europe/Brussels date +%H:%M:%S) $*"; }
# Exécute (prod confirmée) ou affiche (essai à blanc) une commande.
lancer() {
  if [ "$CONFIRME" = 1 ]; then "$@"; else printf '[essai à blanc]'; printf ' %q' "$@"; echo; fi
}

for outil in git docker; do command -v "$outil" >/dev/null || { echo "outil manquant : $outil" >&2; exit 1; }; done
if [ "$CONFIRME" = 1 ]; then
  for outil in gcloud gh curl; do command -v "$outil" >/dev/null || { echo "outil manquant : $outil" >&2; exit 1; }; done
fi

# --- prepare ---------------------------------------------------------------------------------------------------------
git fetch -q origin main 2>/dev/null || echo "AVERTISSEMENT : fetch impossible, référence locale utilisée"
SHA="$(git rev-parse --verify "${COMMIT:-origin/main}^{commit}")"
git merge-base --is-ancestor "$SHA" origin/main || { echo "commit ${SHA::12} hors de origin/main : refusé" >&2; exit 1; }
IMAGE_TAG="$SHA"
etape "PRODUCTION ${GCP_PROJECT} — commit ${SHA::12} ($(git log -1 --format=%s "$SHA" | cut -c1-70))$([ "$CONFIRME" = 1 ] || echo ' — ESSAI À BLANC')"

if [ "$CONFIRME" = 1 ]; then
  etat="$(gh api "repos/${GH_REPO}/commits/${SHA}/statuses" --jq '[.[] | select(.context=="direct-ci")][0].state // "absent"' 2>/dev/null || echo inconnu)"
  if [ "$etat" != success ]; then
    [ "$FORCE" = 1 ] || { echo "statut direct-ci « ${etat} » sur ${SHA::12} : lancer scripts/direct/ci.sh ${SHA::12} --statut (ou --force)" >&2; exit 1; }
    echo "AVERTISSEMENT : statut direct-ci « ${etat} », --force"
  fi
fi

TRAVAIL="$(mktemp -d "${TMPDIR:-/tmp}/deploy-prod-byc-XXXXXX")"
SRC="$TRAVAIL/src"
trap 'git -C "$ROOT" worktree remove --force "$SRC" >/dev/null 2>&1 || true; rm -rf "$TRAVAIL"' EXIT
git worktree add -q --detach "$SRC" "$SHA"
cd "$SRC"

# --- security-check (php -l dans le conteneur officiel PHP 8.3) ------------------------------------------------------
etape "security-check"
for f in \
  "app/Http/Controllers/Api/AdminController.php" \
  "app/Http/Controllers/Api/TeacherController.php" \
  "app/Http/Controllers/Api/StudentController.php" \
  "routes/api.php" \
  "bootstrap/app.php"; do
  [ -f "$f" ] || { echo "❌ Manquant : $f" >&2; exit 1; }
  docker run --rm -v "$PWD:/app:ro" -w /app php:8.3-cli php -l "$f"
done
manual_auth=$(grep -c "request()->header('Authorization')" routes/api.php || true)
role_checks=$(grep -c "role !== 'admin'" routes/api.php || true)
[ "${manual_auth:-0}" -gt 0 ] && { echo "❌ Auth manuelle détectée" >&2; exit 1; }
[ "${role_checks:-0}" -gt 0 ] && { echo "❌ Vérification de rôle en dur détectée" >&2; exit 1; }
echo "✅ Sécurité OK"

# --- build-images ----------------------------------------------------------------------------------------------------
if [ "$BUILD" = 1 ]; then
  etape "build-images → ${AR_REPO}"
  lancer gcloud auth configure-docker "$AR_HOST" --quiet
  # MAXMIND_LICENSE_KEY passé par l'environnement (--build-arg sans valeur), jamais sur la ligne de commande.
  lancer env MAXMIND_LICENSE_KEY="${MAXMIND_LICENSE_KEY:-}" docker build --platform linux/amd64 --build-arg MAXMIND_LICENSE_KEY \
    -t "${AR_REPO}/api:latest" -t "${AR_REPO}/api:${IMAGE_TAG}" .
  lancer docker build --platform linux/amd64 \
    -t "${AR_REPO}/web:latest" -t "${AR_REPO}/web:${IMAGE_TAG}" ./frontend
  for t in latest "$IMAGE_TAG"; do
    lancer docker push "${AR_REPO}/api:${t}"
    lancer docker push "${AR_REPO}/web:${t}"
  done
fi
[ "$DEPLOIEMENT" = 1 ] || { etape "build seulement (--sans-deploiement)"; exit 0; }

# --- deploy ----------------------------------------------------------------------------------------------------------
etape "deploy Cloud Run"
lancer gcloud run deploy "$API_SERVICE" --image="${AR_REPO}/api:${IMAGE_TAG}" --region="$GCP_REGION" \
  --project="$GCP_PROJECT" --port=80 --quiet
lancer gcloud run deploy "$WEB_SERVICE" --image="${AR_REPO}/web:${IMAGE_TAG}" --region="$GCP_REGION" \
  --project="$GCP_PROJECT" --port=3000 --quiet

etape "migrations (Cloud Run Job ${MIGRATE_JOB})"
IMAGE="${AR_REPO}/api:${IMAGE_TAG}"
ENV_FILE="$TRAVAIL/byc-migrate-env.yaml"
printf '%s\n' \
  "APP_ENV: production" \
  "APP_DEBUG: \"false\"" \
  "DB_CONNECTION: mysql" \
  "DB_SOCKET: \"/cloudsql/${GCP_PROJECT}:${GCP_REGION}:ll-it-mysql\"" \
  "DB_DATABASE: bookyourcoach_prod" \
  "DB_USERNAME: byc_app" \
  "LOG_CHANNEL: stderr" \
  >"$ENV_FILE"
migrate_job_flags=(
  --image="$IMAGE"
  --region="$GCP_REGION"
  --project="$GCP_PROJECT"
  --command="php"
  --args="artisan,migrate,--force"
  --service-account="bookyourcoach-run@${GCP_PROJECT}.iam.gserviceaccount.com"
  --vpc-connector="projects/${GCP_PROJECT}/locations/${GCP_REGION}/connectors/premedica-connector"
  --vpc-egress=private-ranges-only
  --set-cloudsql-instances="${GCP_PROJECT}:${GCP_REGION}:ll-it-mysql"
  --env-vars-file="$ENV_FILE"
  --set-secrets="APP_KEY=bookyourcoach-app-key-prod:latest,DB_PASSWORD=bookyourcoach-database-url-password:latest"
  --quiet
)
if [ "$CONFIRME" = 1 ] && gcloud run jobs describe "$MIGRATE_JOB" --region="$GCP_REGION" --project="$GCP_PROJECT" >/dev/null 2>&1; then
  lancer gcloud run jobs update "$MIGRATE_JOB" "${migrate_job_flags[@]}"
elif [ "$CONFIRME" = 1 ]; then
  lancer gcloud run jobs create "$MIGRATE_JOB" "${migrate_job_flags[@]}"
else
  lancer gcloud run jobs update "$MIGRATE_JOB" "${migrate_job_flags[@]}"   # ou « create » si le job n'existe pas
fi
lancer gcloud run jobs execute "$MIGRATE_JOB" --region="$GCP_REGION" --project="$GCP_PROJECT" --wait --quiet

etape "image des jobs bookyourcoach-cron-*"
if [ "$CONFIRME" = 1 ]; then
  for job in $(gcloud run jobs list --region="$GCP_REGION" --project="$GCP_PROJECT" \
      --filter="metadata.name~^bookyourcoach-cron-" --format="value(metadata.name)"); do
    lancer gcloud run jobs update "$job" --image="$IMAGE" --region="$GCP_REGION" --project="$GCP_PROJECT" --quiet
  done
else
  lancer gcloud run jobs list --region="$GCP_REGION" --project="$GCP_PROJECT" \
    --filter="metadata.name~^bookyourcoach-cron-" --format="value(metadata.name)"
  echo "[essai à blanc] puis, pour chaque job : gcloud run jobs update <job> --image=${IMAGE} --region=${GCP_REGION} --project=${GCP_PROJECT} --quiet"
fi

# --- test-deployment (avertissements, comme le workflow) -------------------------------------------------------------
etape "test-deployment"
if [ "$CONFIRME" = 1 ]; then
  API_URL=$(gcloud run services describe "$API_SERVICE" --region="$GCP_REGION" --project="$GCP_PROJECT" --format='value(status.url)')
  WEB_URL=$(gcloud run services describe "$WEB_SERVICE" --region="$GCP_REGION" --project="$GCP_PROJECT" --format='value(status.url)')
  http_code=$(curl -s -o /dev/null -w "%{http_code}" --max-time 15 "$API_URL/api/health" || echo "000")
  [ "$http_code" = "200" ] && echo "✅ API health OK" || echo "⚠️  API health HTTP $http_code"
  admin_code=$(curl -s -o /dev/null -w "%{http_code}" --max-time 15 -H "Authorization: Bearer invalid" "$API_URL/api/admin/dashboard" || echo "000")
  [ "$admin_code" = "401" ] && echo "✅ Routes admin sécurisées" || echo "⚠️  Routes admin HTTP $admin_code"
  web_code=$(curl -s -o /dev/null -w "%{http_code}" --max-time 15 "$WEB_URL" || echo "000")
  [ "$web_code" = "200" ] && echo "✅ Frontend OK" || echo "⚠️  Frontend HTTP $web_code"
  etape "déploiement de production terminé (tag ${IMAGE_TAG})"
else
  echo "[essai à blanc] contrôles : \$API_URL/api/health = 200, /api/admin/dashboard avec jeton invalide = 401, \$WEB_URL = 200"
  etape "essai à blanc terminé : rien n'a été construit, poussé ni déployé (--confirmer-prod pour exécuter)"
fi

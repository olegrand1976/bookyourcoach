#!/usr/bin/env bash
# Déploiement prod par Cloud Build, sans GitHub Actions (modèle credits-management : CI sur la chaîne locale,
# prod jamais automatique). Crée, si absents :
#   1. la connexion Cloud Build ↔ GitHub (une par compte GitHub, partagée par tous les projets) ;
#   2. le lien vers le dépôt ;
#   3. le déclencheur « push sur main » → infra/gcp/cloudbuild-prod.yaml, AVEC APPROBATION :
#      le build attend une validation (console Cloud Build ou `gcloud builds approve <id>`) avant de s'exécuter.
#
# Idempotent. Première exécution : la création de la connexion affiche un lien d'autorisation GitHub à ouvrir
# dans le navigateur (installer l'application « Google Cloud Build » sur le dépôt), puis relancer le script.
#
# Usage : ./infra/gcp/setup-cloudbuild-trigger.sh [--dry-run]
set -euo pipefail

PROJECT="${GCP_PROJECT_ID:-premedica-prod-2025}"
REGION="${CLOUDBUILD_REGION:-europe-west1}"
CONNECTION="${CLOUDBUILD_CONNECTION:-github-olegrand1976}"
REPO_NAME="${CLOUDBUILD_REPO:-bookyourcoach}"
REMOTE_URI="${REMOTE_URI:-https://github.com/olegrand1976/bookyourcoach.git}"
TRIGGER="${CLOUDBUILD_TRIGGER:-bookyourcoach-prod-main}"
# Compte de build dédié (S1, revue GCP 17/12) : plus le compte Compute par défaut (rôle Editor). Journaux : Cloud
# Logging (options.logging: CLOUD_LOGGING_ONLY dans cloudbuild-prod.yaml), aucun bucket requis pour le déclencheur.
BUILD_SA="${CLOUDBUILD_SA:-build-byc@${PROJECT}.iam.gserviceaccount.com}"

DRY=""
[[ "${1:-}" == "--dry-run" ]] && DRY="echo [dry-run]"

g() { $DRY gcloud --project="$PROJECT" "$@"; }

# 1. Connexion GitHub (2e génération, stockée dans Secret Manager par l'agent Cloud Build)
if ! gcloud builds connections describe "$CONNECTION" --region="$REGION" --project="$PROJECT" >/dev/null 2>&1; then
  g builds connections create github "$CONNECTION" --region="$REGION"
  echo "→ Ouvrir le lien ci-dessus, autoriser et installer l'app Google Cloud Build sur olegrand1976/$REPO_NAME, puis relancer."
  exit 0
fi
stage="$(gcloud builds connections describe "$CONNECTION" --region="$REGION" --project="$PROJECT" \
  --format='value(installationState.stage)')"
if [[ "$stage" != "COMPLETE" ]]; then
  gcloud builds connections describe "$CONNECTION" --region="$REGION" --project="$PROJECT" \
    --format='value(installationState.actionUri,installationState.message)'
  echo "→ Connexion « $CONNECTION » à l'état $stage : terminer l'autorisation via le lien, puis relancer."
  exit 1
fi

# 2. Dépôt
if ! gcloud builds repositories describe "$REPO_NAME" --connection="$CONNECTION" --region="$REGION" \
    --project="$PROJECT" >/dev/null 2>&1; then
  g builds repositories create "$REPO_NAME" --remote-uri="$REMOTE_URI" \
    --connection="$CONNECTION" --region="$REGION"
fi
REPO_PATH="projects/$PROJECT/locations/$REGION/connections/$CONNECTION/repositories/$REPO_NAME"

# 3. Déclencheur push main, avec approbation obligatoire
flags=(
  --name="$TRIGGER" --region="$REGION"
  --repository="$REPO_PATH" --branch-pattern='^main$'
  --build-config=infra/gcp/cloudbuild-prod.yaml
  --service-account="projects/$PROJECT/serviceAccounts/$BUILD_SA"
  --require-approval
  --description="BYC prod : push main → build + déploiement Cloud Run, après approbation"
)
if gcloud builds triggers describe "$TRIGGER" --region="$REGION" --project="$PROJECT" >/dev/null 2>&1; then
  g builds triggers delete "$TRIGGER" --region="$REGION" --quiet
fi
g builds triggers create github "${flags[@]}"

echo "OK : déclencheur $TRIGGER ($REGION). Après un push sur main :"
echo "  gcloud builds list --region=$REGION --project=$PROJECT --filter='status=PENDING'"
echo "  gcloud builds approve <BUILD_ID> --region=$REGION --project=$PROJECT"

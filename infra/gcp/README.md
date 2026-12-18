# Déploiement GCP — bookyourcoach

## MySQL partagé

Une instance **`ll-it-mysql`** (Infiswap + bookyourcoach). Ne pas créer `byc-db-staging` isolée.

```bash
../../infra/shared-mysql/setup-gcp.sh
../../infra/shared-mysql/setup-backups.sh
```

Base : `bookyourcoach_prod` — secret `bookyourcoach-database-url`.
Pas d'environnement staging (abandonné le 10/11/2026 : jamais déployé ; la base
`bookyourcoach_staging` et ses secrets `*-staging` ne servent plus).

Import depuis serveur dédié :

```bash
../../infra/shared-mysql/import-database.sh bookyourcoach_prod /path/dump.sql
```

Restore incident prod :

```bash
../../infra/shared-mysql/restore-prod-database.sh bookyourcoach_prod
```

## Neo4j (phase 1 Cloud Run)

Analyses graphiques (`Neo4jAnalysisService`) : **désactivées** sur Cloud Run via `NEO4J_ENABLED=false` (mock dans `AppServiceProvider`).

Phase ultérieure : Neo4j Aura Free ou VM dédiée — activer `NEO4J_ENABLED=true` + variables `NEO4J_URI`, etc.

## Déploiement

```bash
./infra/gcp/predeploy.sh
# Déploiement courant (sans GitHub Actions, même base que credits-management, décision du 02/12/2026) :
#   - CI : chaîne locale (ci-k3s/chaine-locale, Z620) → scripts/direct/ci.sh <sha>, statut « direct-ci » ;
#   - prod : push sur main → déclencheur Cloud Build bookyourcoach-prod-main (europe-west1), qui ATTEND
#     une approbation, puis build, déploiement API + web, migrations (job bookyourcoach-migrate),
#     image des jobs bookyourcoach-cron-*, contrôle de santé.
./infra/gcp/setup-cloudbuild-trigger.sh        # une fois (connexion GitHub + déclencheur)
gcloud builds list --region=europe-west1 --filter='status=PENDING'   # build en attente après un push
gcloud builds approve <BUILD_ID> --region=europe-west1               # feu vert prod
gcloud builds submit --config=infra/gcp/cloudbuild-prod.yaml \
  --service-account=projects/premedica-prod-2025/serviceAccounts/build-byc@premedica-prod-2025.iam.gserviceaccount.com \
  --gcs-log-dir=gs://premedica-prod-2025-build-journaux/byc \
  --substitutions=_APP_COMMIT=$(git rev-parse --short HEAD)  # déploiement manuel depuis la copie locale (commit affiché)
./infra/gcp/setup-prod-custom-domain.sh
./infra/gcp/print-ovh-dns-prod.sh
```

DNS OVH → GCP : [infra/gcp/DNS-CUTOVER-OVH.md](../../infra/gcp/DNS-CUTOVER-OVH.md)

Worker queue : `../../infra/shared-workers/setup-gcp.sh`

## Scaling prod (activibe.be)

Fenêtre **7:45–18h** Paris, `min=0` la nuit — voir `../../infra/gcp/setup-prod-scaling.sh`.

```bash
../../infra/gcp/ensure-prod-warm.sh byc   # post-deploy si dans fenêtre
./infra/gcp/setup-scale-scheduler.sh     # alias infra partagée
```

## Redis

DB 3 (sessions/queues), DB 4 (cache) — voir [docs/REDIS.md](../docs/REDIS.md).

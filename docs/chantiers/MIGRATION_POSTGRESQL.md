# Chantier : activibe (BookYourCoach) de MySQL à PostgreSQL

**Préparation seulement : aucune bascule tant que les lots ci-dessous ne sont pas terminés et acceptés.**

## Pourquoi, et quand

- **Contexte** : l'instance Cloud SQL MySQL `ll-it-mysql` (projet `premedica-prod-2025`, ≈ 30 €/mois) ne porte plus
  que `infiswap_prod`/`infiswap_staging` (Infiswap France, chantier ouvert) et `bookyourcoach_prod`. Une fois les deux
  passés sur PostgreSQL, l'instance est supprimée. Plan d'ensemble : `infra/gcp/optimisation/mysql-vers-postgresql.md`
  dans le dépôt `projets`.
- **Décision Q297 (08/12/2026)** : BookYourCoach est traité **après les autres chantiers**.
- **Demande d'Olivier (09/12/2026)** : « prévoir un transfert de MySQL vers PostgreSQL pour activibe ». Elle ouvre la
  **préparation** (ce document, lot 1). La bascule de la prod reste soumise à l'ordre de Q297 et à l'accord d'Olivier.
- **Exigences d'Olivier (08/12/2026)**, l'application étant **en production** : suite complète sur les deux moteurs,
  E2E de tous les parcours, les 12 tâches planifiées rejouées sur une copie de la prod, comparaison des résultats
  MySQL/PostgreSQL sur les mêmes données, répétitions chronométrées du transfert, période d'observation sur un staging.
- **Cible** : instance `premedica-db-staging` (PostgreSQL 15, `europe-west9`), comme Infiswap France (Q293). Malgré son
  nom, elle porte déjà des bases de prod (kore, lesson_studio, business_management…). À confirmer avec le staging
  d'observation (Q425). **Rien n'est créé sur GCP dans ce lot.**

## Méthode (reprise d'Infiswap France)

Dépôt `back-infiswap`, `docs/chantiers/MIGRATION_POSTGRESQL.md` et PR #36.

- **Les migrations historiques ne sont pas portées** : `scripts/postgresql/generer-schema.sh` les joue sur un MySQL
  8.0 jetable et vide (jamais depuis la prod), pgloader (`mysql-vers-pgsql.load`) convertit le résultat vers un
  PostgreSQL 15 jetable, `apres-chargement.sql` remplace les types ENUM par `varchar` + `CHECK` (comme Laravel sur
  pgsql), puis `pg_dump` écrit `database/schema/pgsql-schema.sql`. Sur une base pgsql vide, Laravel charge ce fichier
  (avec `psql`) puis ne joue que les migrations qu'il ne contient pas.
- **Conversions** : `tinyint(1)` → `boolean` ; entiers non signés → type signé plus large ; `enum` → `varchar(255)` +
  `CHECK <table>_<colonne>_check` ; `json` → `jsonb` ; dates « zéro » → `NULL`.
- **Collation ICU `und`** côté PostgreSQL (`--locale-provider=icu --icu-locale=und`) : tri proche de
  `utf8mb4_unicode_ci` (la collation glibc ignore espaces et ponctuation).
- **`App\Support\Sql`** : fragments SQL au même résultat sur les moteurs, avec un test de parité
  (`tests/Unit/Support/SqlTest.php`) joué sur chacun.
- **`whereLike`** au lieu de `where(…, 'like', …)` : `ILIKE` sur PostgreSQL, `LIKE` (collation sans casse) sur MySQL.
- **Pièges notés par Infiswap** (à reprendre aux lots 5 à 9) :
  - pgloader : utiliser le binaire de l'image officielle `dimitri/pgloader` ; celui de Debian 12 ne connaît pas les
    collations de MySQL 8 (« 76 fell through ECASE »). Pour un job Cloud Run, copier le binaire et ses bibliothèques
    dans une Debian 12 (`infra/gcp/postgresql/outil.Dockerfile` d'Infiswap) ;
  - socat pour relier les sockets Cloud SQL (`/cloudsql/…`) à des ports TCP : pgloader ne lit pas les « : » des noms
    d'instance dans une URL ;
  - Cloud SQL refuse `NOSUPERUSER` dans `CREATE ROLE` : rôles créés sans cette clause ;
  - la connexion `pgsql` de Laravel lit `DB_URL` ; les secrets de prod s'appellent `…-database-url` : à aligner
    (`'url' => env('DATABASE_URL', env('DB_URL'))`) au lot 5 ;
  - PostgreSQL renvoie de vrais booléens (MySQL : 1/0) : réponses JSON à garder identiques ;
  - un identifiant non numérique dans une URL (`/lessons/abc`) donne une erreur SQLSTATE 22P02 (500) là où MySQL ne
    trouvait rien (404) ;
  - tri des `NULL` (en tête en ASC sur MySQL, en fin sur PostgreSQL), `GROUP BY` strict, `SELECT … FOR UPDATE` qui ne
    pose pas de verrou de plage sur PostgreSQL.

## Inventaire du code propre à MySQL (relevé du 09/12/2026, `origin/main` e3234402e)

### Migrations (158 fichiers au relevé, 159 avec la messagerie)

On ne les porte pas (schéma de base), mais elles montrent ce que pgloader doit convertir :

| Élément | Nombre |
|---|---|
| Fichiers de migration | 158 au relevé (+ `helpers/SqliteCompatibilityHelper.php`) ; 159 avec la messagerie miroir (PR #57) |
| Tables du schéma final | 83 |
| Colonnes `enum` | 34 dans 29 fichiers → 30 contraintes `CHECK` dans le schéma final |
| Colonnes `boolean` (`tinyint(1)`) | 54 dans 43 fichiers |
| Colonnes `json` (→ `jsonb`) | 52 dans 31 fichiers |
| `->change()` | 8 fichiers |
| SQL brut (`DB::statement`, `DB::select`…) | 42 appels dans 9 fichiers : `ALTER TABLE … MODIFY COLUMN … ENUM` (1), `SHOW INDEX` (4), `information_schema` (2), `ALTER TABLE … DROP FOREIGN KEY` / `ADD PRIMARY KEY` avec accents graves |
| Branches selon le moteur (`getDriverName`, `'sqlite'`) | 20 fichiers (SQLite ↔ MySQL ; aucune branche PostgreSQL) |
| `JSON_CONTAINS` (correction de données) | 1 (`2025_11_03_230000_fix_course_types_prices_from_club_settings`) |
| `->after()` (ignoré hors MySQL, sans effet) | 155 |
| Index plein texte, `charset`/`collation` explicites | 0 |

Mesure : les 158 migrations passent sur MySQL 8.0 vide (≈ 1 min) ; le schéma converti fait 8 576 lignes.

### Application (`app/`, `routes/`, seeders)

| Où | Quoi | Remplacement portable | Lot |
|---|---|---|---|
| `SubscriptionRecurringSlotDiagnosticsService`, `LegacyRecurringSlotService`, `LessonDeletionService`, `RecurringSlotController`, `SubscriptionController` | `DAYOFWEEK(x)` (5 endroits, branche SQLite à part pour 4) | `Sql::jourSemaine()` | **1, fait** |
| mêmes fichiers + `ClubPlanningController` | `TIME(x) = ?` (7 endroits) | `Sql::heure()` (`CAST(x AS time)`) | **1, fait** |
| `SubscriptionRecurringSlot::scopeLessonLikeTimeWindow` | `TIME_TO_SEC(TIMEDIFF(fin, début))` | `Sql::dureeSecondes()` | **1, fait** |
| `CommissionCalculationService::yearMonthSelect` | `YEAR(x)`, `MONTH(x)` | `Sql::annee()`, `Sql::mois()` | **1, fait** |
| `LessonCalendarDate::sqlDateExpression` | `DATE(CONVERT_TZ(x, …))` (si fuseau de stockage ≠ fuseau du calendrier) | `Sql::convertirFuseau()` (`AT TIME ZONE`) + `Sql::date()` | **1, fait** |
| `RelinkFutureLessonsCommand`, `ClubClosureDayService`, `TeacherController` | `DATE(x)` | existe aussi sur PostgreSQL (`date()`) ; `Sql::date()` là où le code a été touché | 1 (partiel) |
| `ClubDashboardController` (3) | `'"no_name" as missing_field'` : chaîne entre guillemets doubles (= identifiant sur PostgreSQL) | guillemets simples | **1, fait** |
| 10 fichiers de recherche (`ClubController`, `SubscriptionController`, `RecurringSlotController`, `Student/DashboardController`, `ClubCancelledLessonController`, `ClubLessonActionLogController`, `AdminController`, `AdminDashboardController`, `CourseType`, `CommissionCalculationService`) | `where(…, 'like', …)` : sans casse sur MySQL, avec casse sur PostgreSQL | `whereLike` / `orWhereLike` / `orWhereNotLike` (42 filtres) | **1, fait** |
| `SubscriptionTemplateController:150`, `Subscription:258` | `like 'MOD-%'`, `like 'AAAA-MM-%'` | motifs sans lettre variable : inchangé | — |
| `StudentController::findAccountByEmail` | égalité d'e-mail sans casse | déjà portable (`LOWER(email) = ?` hors MySQL) | — |
| `AnalyzeModelsCoherence` (commande de diagnostic) | `SHOW TABLES`, `SHOW COLUMNS`, `information_schema` MySQL | `Schema::getTables()` / `getColumns()` / `getForeignKeys()` | 3 |
| Seeders et commandes de test (`AdvancedLessonSeeder`, `CompleteTestEnvironmentSeeder`, `SeedClubCalendar`…) | `like` (19) | `whereLike` | 3 |

À relire en entier au lot 3 (comportements différents, pas d'erreur visible) :

- **74 expressions SQL brutes** dans 27 fichiers (`DB::raw`, `selectRaw`, `whereRaw`, `DB::select`…) ; celles du
  tableau sont traitées, les autres sont du SQL standard (`COALESCE`, `NULLIF`, `CASE`, `CONCAT`, `SUM`) à confirmer
  par les tests.
- **Absents** du code applicatif : `GROUP_CONCAT`, `FIELD()`, fonctions `JSON_*`, `REGEXP`, `FOREIGN_KEY_CHECKS`,
  `INSERT IGNORE`/`ON DUPLICATE KEY` (2 `upsert` Eloquent, portables), index plein texte, `MATCH … AGAINST`.
- 22 `groupBy`, 151 `orderBy` (place des `NULL`), 2 `lockForUpdate`, 49 `whereDate` / 18 `whereTime|Year|Month`
  (compilés par Laravel pour chaque moteur), comparaisons texte/entier, booléens exposés tels quels par
  `DB::table(...)` (1/0 sur MySQL, true/false sur PostgreSQL).
- **Accents** : `utf8mb4_unicode_ci` ignore casse **et** accents (« celine » trouve « Céline ») ; `ILIKE` ignore la casse
  seulement. Décision demandée (Q426).
- **Neo4j** (`Neo4jSyncService`, `Neo4jAnalysisService`…, 8 fichiers) : hors sujet, désactivé sur Cloud Run
  (`NEO4J_ENABLED=false`) ; la synchronisation lit la base par Eloquent.

### Infra et exploitation (lot 5)

- `Dockerfile.cloudrun.api` : `pdo_pgsql` et `postgresql-client` à ajouter (aujourd'hui `pdo_mysql`, `mysql-client`).
- `infra/gcp/cloudbuild-prod.yaml`, `infra/gcp/lib/gcp-env-prod.sh`, `infra/gcp/setup-scheduler-jobs.sh` :
  `DB_CONNECTION: mysql`, `DB_SOCKET: /cloudsql/…`, `--set-cloudsql-instances=…:ll-it-mysql`, secret
  `bookyourcoach-database-url-password`, utilisateur `byc_app` ; job `bookyourcoach-migrate` ; 12 jobs
  `bookyourcoach-cron-*`.
- `docker/start-workers.sh` : attente de la base par `mysqladmin ping`.
- `infra/shared-mysql/*` (dépôt `projets`) : exports, sauvegardes, restauration, anonymisation (`sanitize-dump.sh`).
- **Pas de staging** depuis le 10/11/2026 (`infra/gcp/README.md`) : à recréer pour la période d'observation.

## Lot 1 (cette PR) : CI sur les deux moteurs, schéma de base, premiers correctifs

### Comment la suite couvre MySQL et PostgreSQL

`phpunit.xml` fixe `DB_CONNECTION=sqlite`, et `tests/TestCase.php` force SQLite dès que `pdo_sqlite` est chargé : la
suite (1 458 tests) n'a jamais tourné sur MySQL, le moteur de la prod. Choix :

- **SQLite reste le statut `direct-ci`** pendant le chantier : c'est la CI actuelle, rapide (≈ 3 min), seul statut
  exigé avant une fusion. La changer d'un coup rendrait toutes les PR rouges (voir les mesures).
- **`scripts/direct/ci.sh --db mysql|pgsql|tous`** joue la même suite sur MySQL 8.0 (`direct-ci-mysql`) et sur
  PostgreSQL 15 (`direct-ci-pgsql`), bases sur tmpfs dans un réseau Docker, sans port publié. `--db tous` = SQLite
  (`direct-ci`) + MySQL + PostgreSQL, chacun sous son statut. `--mesure` n'échoue pas sur les rouges et écrit les listes
  (`echecs-<moteur>.txt`) et l'écart propre à PostgreSQL (`ecart-pgsql.txt`).
- `tests/TestCase.php` : `TEST_DB_CONNECTION=mysql|pgsql` garde la connexion de l'environnement, avec un garde-fou (la
  base doit s'appeler `testing`). Sans la variable, rien ne change.
- Pourquoi MySQL **et** PostgreSQL, pas PostgreSQL seul : la comparaison qui compte est MySQL (la prod) ↔ PostgreSQL
  (la cible) sur la même suite ; SQLite masque des différences des deux côtés (types, dates, casse).
- **Après la bascule** : `direct-ci` passera sur PostgreSQL, et SQLite sera retiré.

### Mesures (09/12/2026)

Suite PHPUnit complète (`scripts/direct/ci.sh <commit> --db tous --mesure`, ThinkPad, MySQL 8.0 et PostgreSQL 15 sur
tmpfs) :

| Moteur | Avant les correctifs (`origin/main` e3234402e + outils) | Après (cette PR, sur `origin/main` 284925640 avec la messagerie) | Durée |
|---|---|---|---|
| SQLite (`direct-ci`) | 1 458 tests, **0 rouge** | 1 492 tests (+ 9 tests de parité, + messagerie), **0 rouge** | ≈ 3 min 30 |
| MySQL 8.0 (`direct-ci-mysql`) | 1 458 tests, **46 rouges** | 1 492 tests, **46 rouges** (les mêmes) | ≈ 5 min |
| PostgreSQL 15 (`direct-ci-pgsql`) | 1 458 tests, **163 rouges** | 1 492 tests, **48 rouges** : les 46 de MySQL + 2 propres à PostgreSQL | ≈ 4 min |

**Les 46 rouges communs à MySQL et PostgreSQL** ne viennent pas du moteur cible : la suite n'avait jamais tourné que sur
SQLite, dont le schéma (branches `sqlite` des migrations) est plus permissif que celui de la prod :

- 41 : `lessons.club_id` est `NOT NULL` sur MySQL (et donc sur PostgreSQL), nullable sur SQLite ; les fabriques de
  cours de ces tests n'en donnent pas (`StudentDashboardControllerTest` 15, `TeacherLessonReplacementControllerTest`
  15, `TeacherControllerTest` 8, `DisciplineTest`, `FacilityTest`, `LessonCreationFlowTest`) ;
- 3 : `RecurringSlotServiceTest` (génération des cours de série : aucun cours créé, même cause probable) ;
- 2 : `AssignTeacherColorsCommandTest` (couleur plus longue que la colonne `varchar` : SQLite ne contrôle pas la
  longueur).

C'est un premier résultat utile : la prod (MySQL) n'était pas couverte par la CI. À corriger au lot 3 (fabriques et
données de test), sans toucher au code de l'application.

**Les 2 rouges propres à PostgreSQL** (même cause) :

- `TwoFactorTest::a_verification_in_progress_on_the_same_challenge_makes_the_other_wait_then_fail_cleanly` ;
- `Mailbox\ClubMailboxTest::overlapping_passes_are_prevented_by_a_lock` (messagerie, fusionnée pendant ce lot).

Verrou du magasin de cache `database` pris deux fois dans la transaction du test : l'INSERT refusé annule la
transaction sur PostgreSQL (MySQL continue). En prod le cache est sur Redis (`CACHE_STORE: redis`) : propre à
l'environnement de test, à traiter au lot 3 (magasin de cache des tests). La migration de la messagerie, absente du
schéma de base, passe sur PostgreSQL après son chargement.

**Corrigés par ce lot** : 116 des 117 rouges propres à PostgreSQL d'avant : `strftime` appelé hors SQLite (branche
« sinon » pensée pour SQLite) dans `LegacyRecurringSlotService` (17), `TIMEDIFF`/`TIME_TO_SEC` (12), `TIME(x)` (erreur
de syntaxe sur PostgreSQL, 3), `CONVERT_TZ` (1), les transactions annulées qui en découlaient (60), les réponses 500
(23) et une recherche sensible à la casse (`RecurringSlotDiagnosticsTest`, corrigée par `whereLike`).

La suite tourne bien sur le moteur demandé : `tests/CreatesApplication.php` forçait SQLite quelle que soit la
configuration (corrigé, et vérifié par `SqlTest::la_suite_tourne_sur_le_moteur_demande`).

## Lots jusqu'à la bascule

Estimations en jours de travail, hors attente des décisions et hors période d'observation.

| Lot | Contenu | Fin quand | Estimation |
|---|---|---|---|
| 1 | Outils (ci.sh `--db`, image de test avec `pdo_mysql`/`pdo_pgsql`, `generer-schema.sh`), schéma de base, `App\Support\Sql` + parité, premiers correctifs (tableau ci-dessus) | **cette PR** ; mesures ci-dessus | 1 j (fait) |
| 2 | `direct-ci-mysql` et `direct-ci-pgsql` posés par la chaîne locale à chaque PR (sans bloquer au début) ; règle « toute nouvelle migration passe sur les deux moteurs » appliquée en revue | statuts présents sur chaque PR | 0,5 j |
| 3 | Code portable complet : rouges MySQL propres à la suite (tests écrits pour SQLite), puis rouges PostgreSQL ; relecture des 74 SQL bruts, des `orderBy` (NULL), des `groupBy`, des booléens exposés, id non numériques → 404 ; seeders ; `AnalyzeModelsCoherence` ; accents (selon la réponse) | suite complète **verte sur les trois moteurs** ; `direct-ci-mysql` et `direct-ci-pgsql` deviennent bloquants | 3 à 4 j |
| 4 | **E2E de tous les parcours** (Playwright, `frontend/`) contre l'API sur MySQL puis sur PostgreSQL ; **balayage des routes GET** par rôle (admin, club, enseignant, élève, compte double, foyer) sur la même copie de données, réponses comparées sans données personnelles (outils `balayage-routes.php` / `comparer-balayages.py` d'Infiswap) | aucun écart non expliqué | 3 j |
| 5 | Infra : `pdo_pgsql` dans l'image, connexion `pgsql` lisant `DATABASE_URL`, Cloud Build, jobs migrate/cron, `start-workers.sh` ; base et rôles sur l'instance cible (propriétaire `byc_migrate`, appli `byc_app` en DML seul), secrets ; **staging d'observation** (selon la réponse) ; sauvegardes et export nocturne PostgreSQL | staging activibe sur PostgreSQL | 2 j |
| 6 | **Les 12 tâches planifiées rejouées sur une copie de la prod**, sur MySQL puis sur PostgreSQL, à heure figée, mails capturés : `volunteer:fetch-expense-limits`, `recurring-slots:prolong`, `recurring-slots:expire-subscriptions`, `subscriptions:consume-past-lessons`, `lesson-replacements:send-pending-reminders`, `lesson-replacements:send-validation-reminders`, `club:send-daily-planning-insights`, `subscriptions:watch-expiring`, `planning:check-consistency`, `lessons:send-eve-reminders`, `auth:prune-idle-tokens`, `auth:prune-login-history` ; **comparaison des résultats** (tables modifiées exportées triées, compteurs d'abonnements recalculés, mails) | résultats identiques, ou écarts expliqués et acceptés | 2 j |
| 7 | **Transfert** : pgloader en mode données seules vers le schéma de base, `apres-chargement.sql`, contrôles (lignes par table, sommes de contrôle des colonnes clés, séquences, clés étrangères validées) ; **deux répétitions chronométrées** sur une copie de la prod, dans GCP (jamais sur un poste) ; procédure écrite minute par minute | deux répétitions identiques, durée connue | 1,5 j |
| 8 | **Observation sur le staging** PostgreSQL (copie de prod rafraîchie, parcours rejoués, journaux d'erreurs comparés) | durée à fixer avec Olivier (proposition : 2 semaines sans écart) | calendrier |
| 9 | **Bascule de la prod** (accord d'Olivier, après Q297) : fenêtre de nuit, maintenance, MySQL **mis en lecture seule** (droits d'écriture retirés à `byc_app`), export, chargement, contrôles, changement de secret et de connexion, déploiement, smoke, tâches planifiées. **Retour arrière** : repasser la connexion sur MySQL, intact en lecture seule ; les écritures faites sur PostgreSQL entre-temps sont exportées et rejouées (procédure répétée au lot 7). MySQL gardé N jours (à fixer, proposition : 14) | prod sur PostgreSQL, smoke vert | 0,5 j + suivi |
| 10 | Nettoyage : retrait des branches SQLite/MySQL du code, de `mysql-client`, du statut SQLite ; export final de `bookyourcoach_prod` dans `gs://premedica-prod-2025-db-exports/`, base retirée de `ll-it-mysql`. **Suppression de l'instance `ll-it-mysql`** : après Infiswap France (dernière base), par Olivier | — | 0,5 j |

Total : ≈ 14 jours de travail, plus l'observation.

## Règle pendant le chantier : toute nouvelle migration passe sur les deux moteurs

Tant que la prod reste sur MySQL, toute nouvelle migration doit tourner sur MySQL **et** sur PostgreSQL (sur pgsql,
Laravel charge le schéma de base puis joue les migrations plus récentes). Donc :

- constructeur de schéma Laravel seulement ; pas de `DB::statement` propre à MySQL (`MODIFY`, `SHOW INDEX`,
  accents graves, `ENUM` modifié à la main) ; pour un `enum` à étendre, `string` + règle de validation ;
- vérifier avec `scripts/direct/ci.sh <commit> --db tous` avant de demander la fusion ;
- `database/schema/pgsql-schema.sql` est régénéré (`scripts/postgresql/generer-schema.sh`) à chaque lot du chantier,
  pas par les autres chantiers.

Deux chantiers ajoutent des migrations en ce moment : `thinkpad/paie-mois-valide` (PR #56, fusionnée le 09/12, sa
migration `2026_12_09_200000_create_club_payroll_snapshots_table` est dans le schéma de base) et
`thinkpad/messagerie-miroir-l1` (PR #57, fusionnée le 09/12 pendant ce lot : sa migration
`2026_12_09_120000_create_club_mailboxes_tables` n'est **pas** dans le schéma de base, Laravel la joue après le
chargement ; c'est le premier cas réel de la règle). Ce lot ne touche pas leurs fichiers : les 4 filtres `like` de
`ClubMailboxMessageController` (recherche dans les messages) passeront en `whereLike` au lot 3.

## Questions

Posées au portail le 09/12/2026 (réponses à reporter ici) :

- **Q425** : où faire la période d'observation (staging recréé dans GCP sur `premedica-db-staging`, sur la Z620, ou
  pas de staging) ; recommandation : GCP, min=0. Bloque les lots 5 et 8.
- **Q426** : recherches sans accents comme aujourd'hui (`unaccent`, accepter la différence, ou colonne normalisée) ;
  recommandation : `unaccent`. Bloque le lot 3.

## Décisions

| Date | Décision |
|---|---|
| 08/12/2026 | Q297 : BookYourCoach après les autres chantiers. |
| 08/12/2026 | Exigences de tests avant bascule (voir « Pourquoi, et quand »). |
| 09/12/2026 | Demande d'Olivier : ouvrir la préparation (lot 1). |

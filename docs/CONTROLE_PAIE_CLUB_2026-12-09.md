# Contrôle de la paie club — 9 décembre 2026

Demande : « effectuer un contrôle complet de la partie paie du club car à priori les calculs sont erronés ;
analyser pourquoi et corriger ».

Périmètre lu : `app/Services/CommissionCalculationService.php` (calcul), `app/Http/Controllers/Api/ClubPayrollController.php`
(écran club), `app/Http/Controllers/Api/PayrollController.php` (écran admin), `app/Console/Commands/GenerateMonthlyPayrollReport.php`
(`payroll:generate`), `app/Console/Commands/PayrollDiagnosticCommand.php` (`payroll:diagnose`), `frontend/pages/club/payroll.vue`,
`frontend/components/payroll/EditPaymentsModal.vue`, `frontend/utils/payrollPeriod.ts`, `app/Models/Lesson.php`,
`app/Http/Controllers/Api/LessonReplacementController.php`, `app/Services/LessonReplacementRequestService.php`,
`app/Models/TeacherContract.php`, `ClubController` (tarifs).

Les numéros de ligne « avant » renvoient à `origin/main` au 9 décembre 2026 (commit `0e2ff9430`).
Les exemples sont fictifs et reproduits par `tests/Feature/ClubPayrollControlTest.php`.

## 1. Règles de calcul en vigueur

| Sujet | Règle appliquée par le code | Où |
|---|---|---|
| Période | Mois civil, fuseau de l'application (`Europe/Paris`, même heure que `Europe/Brussels`) : du 1er à 00:00 au dernier jour à 23:59:59. Les heures sont stockées en heure locale (`LESSON_DB_STORAGE_TIMEZONE`). | `CommissionCalculationService::computePayrollReport`, `config/app.php:80`, `config/bookyourcoach.php:76-78` |
| Rattachement au mois | `date_paiement` dans le mois ; à défaut (`date_paiement` vide), début du cours dans le mois. La validation pose `date_paiement` = dernier jour du mois validé, le report = dernier jour du mois suivant. | `payrollLessonsQuery`, `ClubPayrollController::updatePayments` |
| Statuts comptés | `confirmed`, `completed`. Non comptés : `pending`, `cancelled` (y compris annulation tardive), `no_show`, `available`. `no_show` ne peut pas être posé par l'API (`LessonController.php:1028`) : un élève absent laisse le cours confirmé, donc payé. | idem |
| Cours supprimés | Suppression douce (`SoftDeletes`) : jamais comptés. | `Lesson.php:35` |
| Cours « non payé » | Note `[NON PAYÉ] …` posée par la modale : exclu de la paie. | idem |
| Jours de congé club | Cours d'un jour `ClubClosureDay` exclus (date calendaire du cours, `LessonCalendarDate`). | `filterOutLessonsOnClubClosureDays` |
| Montant d'un cours | Tarif horaire × durée : tarif du rattachement club (`club_teachers.hourly_rate` > 0), sinon tarif du profil (`teachers.hourly_rate` > 0). Sans tarif : `montant` du cours, sinon `price`, sinon prorata du carnet (`montant` de l'abonnement ÷ séances du modèle, séances offertes comprises). | `resolveLessonPayrollAmountWithBasis` |
| Durée | `end_time − start_time` en minutes entières. Sans `end_time` : pas de durée, donc paie au prix (pas au tarif). | `lessonScheduledDurationMinutes` |
| Heures (VH) | Σ minutes des cours ÷ 60 (pas d'arrondi par cours). | `computePayrollReport` |
| Attente entre cours | Même enseignant, même jour : l'intervalle entre deux cours est payé au tarif horaire du cours suivant (ou montant ÷ durée). Aucun plafond. | `applyInterLessonGapCompensation` |
| Abonnements | Un paiement d'abonnement sans aucun cours relié compte en entier (100 %) pour `subscription_instances.teacher_id`. Dès qu'un cours y est relié, la paie passe par les cours. | `computePayrollReport` partie 1 |
| DCL / NDCL | Deux paniers au même taux (100 %). `est_legacy` du cours prime, sinon celui de l'abonnement. Les colonnes `est_legacy` sont `NOT NULL DEFAULT false` : la règle « null = NDCL » ne s'applique jamais en pratique. | `lessonCountsAsDcl` |
| Cours de groupe | Un cours (`lessons`) avec plusieurs élèves (`lesson_student`) est payé une fois (durée × tarif). | idem |
| Remplacements | L'acceptation réécrit `lessons.teacher_id` : le cours est payé au remplaçant, à son tarif dans le club. | `LessonReplacementController.php:300-305` |
| Compte double club + enseignant | Aucune règle propre : la fiche enseignant du gérant est payée comme les autres ; l'accès à l'écran passe par `club_user.is_admin`. | `ClubPayrollController::getClubId` |
| Arrondis | 2 décimales par cours, puis par cumul. | — |
| Mois futurs | Refusés (422). Le mois en cours est permis et compte déjà les cours confirmés à venir du mois : c'est un montant provisoire. | `isPayrollPeriodInFuture` |
| Historique | Un mois **validé** par le club est figé en base et relu tel quel (§ 6, Q378). Un mois non validé est recalculé à chaque affichage avec les données et tarifs du jour (le fichier JSON écrit par « Générer » ne sert qu'à lister le mois ; son contenu n'est jamais relu). | `ClubPayrollSnapshotService`, `ClubPayrollController::getReports` |

## 2. Anomalies avérées (corrigées dans la branche `thinkpad/paie-club-controle`)

### A1 — « Report mois suivant » et « Total payé » faux

- Avant : `ClubPayrollController.php:968-1036`. Le report prenait tous les cours dont `date_paiement` tombe le mois
  suivant et créés avant la fin du mois (`created_at`), au prix du cours, puis les retirait du total :
  `total_paye = total_a_payer + report`.
- Deux erreurs :
  1. un cours reporté a déjà sa `date_paiement` le mois suivant, il est donc **déjà absent** du total à payer : il était
     retiré une seconde fois ;
  2. un cours **du mois suivant** validé normalement (créé à l'avance par la récurrence, 26 semaines) remplissait aussi
     le critère : une fois décembre validé, tous les cours de décembre étaient retirés du « Total payé » de novembre.
  Le montant utilisé était le prix du cours, pas le tarif horaire.
- Exemple (tarif 30 €/h, prix 25 €) : en novembre, un cours payé (1 h), un cours reporté en décembre (1 h), un cours de
  décembre validé. Avant : total à payer 30 €, report −50 €, **total payé −20 €**. Après : report −30 €, total payé 30 €.
- Correction : `CommissionCalculationService::computeDeferredLessonsAmount` (cours dont le début est dans le mois et la
  `date_paiement` après le mois, au montant de paie du rapport) ; `total_paye = total_a_payer`. Les abonnements sortent
  du report : rien ne distingue un paiement reporté d'un paiement normal du mois suivant.
- Test : `a1_report_mois_suivant_ne_retire_pas_deux_fois_ni_les_cours_du_mois_suivant`.

### A2 — La modale « Modifier les paiements » ne donne pas le même total que le rapport

- Avant : `ClubPayrollController.php:533-661`.
  - cours sur abonnement exclus (`whereDoesntHave('subscriptionInstances')`, l. 536) alors que le rapport les paie
    depuis mai 2026 ;
  - commission = `montant` ou `price` du cours (l. 570-573) au lieu du tarif horaire × durée ;
  - cours marqués « non payé » comptés dans les totaux ;
  - paiements d'abonnement comptés en entier même quand des cours y sont reliés (l. 601-617), alors que le rapport ne
    les compte alors plus ;
  - attente entre cours absente.
- Exemple (tarif 30 €/h) : un cours de 30 min à 25 €, un cours d'1 h relié à un carnet de 200 €, un cours NDCL d'1 h,
  un cours marqué non payé. Rapport : 90 € (15 + 30 + 30 + 15 d'attente). Modale avant : **275 €** (3 × 25 € + 200 €).
- Correction : la modale lit les cours par la même requête que le rapport (`payrollLessonsQuery`), calcule chaque ligne
  par `lessonPayrollBreakdown` (base de calcul en infobulle), liste les cours « non payé » sans les compter, met à 0 les
  abonnements payés via leurs cours (note « Payé via les cours reliés »), et ajoute l'attente (`total_attente`) et le
  total à payer.
- Test : `a2_modale_paiements_meme_total_que_le_rapport`.

### A3 — Attente entre cours comptée depuis la fin du mauvais cours

- Avant : `CommissionCalculationService.php:727-736`. L'attente partait de la fin du cours précédent dans l'ordre des
  débuts. Avec des cours qui se chevauchent (données anciennes, remplacement accepté, enseignant dans deux clubs vu par
  l'admin), elle partait de la fin du cours le plus court.
- Exemple (30 €/h) : 10:00-12:00, 10:30-11:00, 12:30-13:00. Avant : 90 min d'attente (11:00 → 12:30), 45 €.
  Après : 30 min (12:00 → 12:30), 15 €.
- Correction : l'attente part de la fin d'occupation la plus tardive.
- Test : `a3_attente_calculee_depuis_la_fin_reelle_d_occupation`.

### A4 — Jour de congé club ignoré pour un cours réglé un autre mois

- Avant : `CommissionCalculationService.php:619-620`. Les fermetures lues étaient celles du mois du rapport, alors qu'un
  cours peut y entrer par sa `date_paiement` (report, validation tardive).
- Exemple : cours du 15/10 (club fermé ce jour-là), reporté au 30/11 : payé 30 € en novembre.
- Correction : les fermetures sont lues sur les dates des cours eux-mêmes.
- Test : `a4_conge_club_exclu_meme_si_le_cours_est_regle_un_autre_mois`.

### A5 — Liste des rapports : mois manquants

- Avant : `CommissionCalculationService.php:1027-1060`. La liste des mois disponibles ne regardait que les cours hors
  abonnement ayant un prix. Un mois dont tous les cours sont sur abonnement n'apparaissait pas dans la liste de l'écran
  (seul « Générer » y donnait accès). La requête utilisait aussi `YEAR()`, absent de SQLite (erreur 500 en test).
- Correction : même périmètre que le rapport (cours sur abonnement compris, aucun filtre de prix), expression année/mois
  compatible MySQL et SQLite.
- Test : `a5_liste_des_rapports_inclut_les_mois_de_cours_sur_abonnement`.

### A6 — Commandes : impossible de retrouver le total de l'écran du club

- Avant : `GenerateMonthlyPayrollReport.php:76` et `PayrollDiagnosticCommand.php:84` calculaient tous les clubs
  ensemble : un enseignant présent dans deux clubs avait un total cumulé, différent de l'écran de chaque club. Le
  diagnostic comptait aussi les cours « non payé ».
- Correction : option `--club=<id>` sur les deux commandes ; le diagnostic utilise la requête du rapport et affiche les cas
  sensibles (voir § 5).
- Test : `a6_commandes_limitees_a_un_club`.

### A7 — Écran : tuile « Total payé »

- Avant : `frontend/pages/club/payroll.vue:253` affichait `total_paye || total_a_payer` : un total payé de 0 € affichait le
  total à payer. Corrigé (`??`). La tuile « Report mois suivant » précise que ces cours sont déjà hors du total.

### A8 — Abonnements payés à personne, sans que le club le voie

- Constat en production (relevé en lecture seule du 9 décembre 2026, un club) : le calcul journalise « Abonnement N
  sans enseignant assigné, ignoré dans le rapport de paie » pour 9 abonnements, payés entre février et décembre 2026.
  Ils n'ont pas d'enseignant (`subscription_instances.teacher_id` vide) et aucun cours relié : leur montant n'entre dans
  la paie d'aucun enseignant, et l'écran n'en disait rien (`CommissionCalculationService::computePayrollReport`,
  partie 1, `Log::warning` puis `continue`).
- Décision d'Olivier du 9 décembre 2026 : **ne jamais attribuer d'enseignant automatiquement** ; le signaler au club, qui
  corrige lui-même.
- Correction :
  - `CommissionCalculationService::unassignedSubscriptionPayments` liste, pour un mois et un club, les abonnements payés
    (montant > 0, actifs ou terminés) sans enseignant ni cours relié : abonnement, formule, élève(s), date de paiement,
    montant non compté. Lecture seule, filtrée par `club_id` ;
  - API : `GET /club/payroll/reports/{année}/{mois}` renvoie `unassigned_subscriptions` ; les statistiques de chaque mois
    (liste des rapports comprise) portent `abonnements_sans_enseignant` et `montant_abonnements_sans_enseignant` ;
  - écran « Paie » : bandeau dans le mois concerné (« N abonnements ne sont comptés dans la paie d'aucun enseignant :
    attribuez-leur un enseignant »), une ligne par abonnement avec un lien vers sa fiche
    (`/club/subscriptions?instance=<id>`), et un indicateur dans la liste des mois ;
  - `payroll:diagnose --club=<id>` : ligne « Abonnements payés sans enseignant ni cours relié » dans les cas sensibles,
    et tableau de ces abonnements.
- **Écran d'attribution manquant** : aucun écran ne permet aujourd'hui au club de choisir l'enseignant d'un abonnement
  (`SubscriptionController::updateInstance` n'accepte pas `teacher_id`, la modale d'édition de `club/subscriptions.vue`
  n'a pas ce champ ; `teacher_id` n'est rempli par aucun écran). La seule voie actuelle est de relier un cours à
  l'abonnement (la paie passe alors par le cours). Proposition la plus simple : un champ « Enseignant (paie) » dans la
  modale d'édition de l'abonnement, limité aux enseignants rattachés au club (`club_teachers`), enregistré par
  `updateInstance` avec ce contrôle de cloisonnement. Non fait ici, en attente d'accord.
- Tests : `a8_abonnement_sans_enseignant_signale_au_club_et_paye_a_personne` (listé, payé à personne, rien n'est
  attribué), `a8_abonnements_sans_enseignant_cloisonnes_par_club` (aucune fuite entre clubs),
  `frontend/tests/unit/payrollUnassignedSubscriptions.test.ts` (bandeau, indicateur, lien).

### Relevé de l'écran avant correction (production, 9 décembre 2026)

Relevé de l'écran « Paie » conservé hors dépôt pour comparer après déploiement :

- « Report mois suivant » vaut 0 € tous les mois : aucun cours n'avait de `date_paiement` le mois suivant, A1 n'a donc
  pas encore faussé les totaux affichés ; il les aurait faussés dès la première validation ou le premier report.
- La somme des fenêtres « Modifier les paiements » diffère fortement du rapport (mai 2026 : 3 420 € contre 1 146 €), ce
  qui confirme A2.

### Ce qui était déjà correct

- Remplacements : le cours accepté est payé au remplaçant, à son tarif (test de non-régression
  `remplacement_paye_au_remplacant_a_son_tarif`).
- Cours à 0 € avec tarif horaire : payés au tarif (`cours_sans_prix_paye_au_tarif_horaire`).
- Fuseau horaire : application et calendrier en `Europe/Paris` = heure de Bruxelles ; bornes de mois cohérentes entre
  rapport, congés et regroupement par jour.
- Écran admin (`PayrollController`) : même service, profite des corrections A3 et A4.

## 3. Points ouverts (comportement actuel gardé, questions posées au portail)

| Question | Sujet | Effet chiffré du comportement actuel |
|---|---|---|
| Q376 | Annulation tardive (< 8 h, décomptée de l'abonnement de l'élève) : payer l'enseignant ? | Jamais payée comme cours ; mais si elle tombe entre deux cours du même jour, le trou est payé comme attente au tarif du cours suivant (1 h à 30 € = 30 €), et rien en début ou fin de journée. |
| Q377 | Attente entre cours : plafond, trous laissés par un remplacement ou une annulation ? | Aucune limite : 9-10 h et 18-19 h à 30 €/h = 8 h d'attente, 240 €. Un cours cédé à un remplaçant au milieu de la journée laisse un trou payé à l'enseignant d'origine alors que le remplaçant est payé pour ce cours. |
| Q378 | Figer un mois payé ? | **Tranchée le 09/12/2026 : option b**, « figer le rapport quand le club valide le mois (instantané en base) ». Voir § 6. |

## 4. Risques relevés, non corrigés ici

- **Tarif du profil partagé entre clubs** : modifier un enseignant depuis un club écrit aussi `teachers.hourly_rate`
  (`ClubController.php:1580-1581`), tarif de repli d'un autre club dont le tarif de rattachement vaut 0. À traiter dans
  la gestion des enseignants (cloisonnement par club).
- **Contrats enseignants** : `TeacherContract.hourly_rate` (`Club::activeTeacherContracts`) n'est lu par aucun calcul de
  paie ; seuls `club_teachers.hourly_rate` et `teachers.hourly_rate` comptent.
- **Cours sans heure de fin** : payés au prix, alors que l'attente utilise la durée du type de cours (60 min par
  défaut). Le diagnostic les compte.
- **Montant saisi dans la modale** : `montant` est le montant payé par l'élève ; avec un tarif horaire, la paie de
  l'enseignant ne le lit pas. La modale l'affiche désormais à côté de la paie calculée (base en infobulle).
- **`date_paiement` saisie à la création du cours** (`frontend/pages/club/lessons/new.vue:238-249`) : elle décide du
  mois de paie de l'enseignant ; un cours réglé d'avance par l'élève le mois précédent part dans la paie de ce mois-là.
- **Report d'un cours et attente** : un cours reporté laisse un trou dans sa journée d'origine, payé comme attente ce
  mois-là (lié à Q377).
- **Prorata de carnet** : divise par toutes les séances du modèle, séances offertes comprises (seulement sans tarif
  horaire).
- **Mois en cours** : provisoire, il compte les cours confirmés à venir du mois.

## 5. Vérifications à faire sur les données réelles (lecture seule)

L'analyse du code n'a lu aucune donnée de production ; les constats de production cités en A8 viennent d'un relevé
en lecture seule fait à part le 9 décembre 2026. Commandes à lancer par Olivier, en lecture seule, après déploiement
(le diagnostic n'écrit rien) :

```bash
# Rapport et cas sensibles d'un mois, périmètre de l'écran du club
php artisan payroll:diagnose 2026 11 --club=<id du club>
php artisan payroll:diagnose 2026 10 --club=<id du club> --attente-max=60

# Total par enseignant, à comparer à l'écran « Paie » du club
php artisan payroll:generate --year=2026 --month=11 --club=<id du club> --output=table
```

Lignes du diagnostic à lire : « Attentes entre cours payées » et « … dont attentes > 60 min » (Q377), « Attentes payées
pendant un cours cédé » (Q377), « Annulations tardives non payées » (Q376), « Paires de cours qui se chevauchent » (A3),
« Prépaiements carnet comptés en entier » (Q378), « Cours payés sans tarif horaire », « Cours du mois reportés »,
« Abonnements payés sans enseignant ni cours relié » (A8, suivie du tableau de ces abonnements).

Requêtes SQL en lecture seule (MySQL) pour mesurer l'effet d'A1 et d'A3 avant correction :

```sql
-- A1 : mois du cours / mois de paie (des écarts = reports ou validations à cheval)
SELECT DATE_FORMAT(start_time, '%Y-%m') AS mois_cours, DATE_FORMAT(date_paiement, '%Y-%m') AS mois_paie, COUNT(*) AS cours
FROM lessons
WHERE club_id = ? AND deleted_at IS NULL AND status IN ('confirmed', 'completed') AND date_paiement IS NOT NULL
GROUP BY 1, 2 ORDER BY 1, 2;

-- A3 : cours qui se chevauchent pour un même enseignant
SELECT a.teacher_id, a.id AS cours_a, b.id AS cours_b, a.start_time, a.end_time, b.start_time, b.end_time
FROM lessons a
JOIN lessons b ON b.teacher_id = a.teacher_id AND b.id > a.id
  AND DATE(b.start_time) = DATE(a.start_time) AND b.start_time < a.end_time AND a.start_time < b.end_time
WHERE a.club_id = ? AND a.deleted_at IS NULL AND b.deleted_at IS NULL
  AND a.status IN ('confirmed', 'completed') AND b.status IN ('confirmed', 'completed')
  AND a.start_time >= '2026-01-01';
```

Pour chiffrer l'écart sur les mois déjà versés : relever « Total payé » et « Report mois suivant » de chaque mois 2026 à
l'écran avant le déploiement, puis après.

## 6. Mois validé : instantané figé (Q378 tranchée, option b)

Décision d'Olivier du 9 décembre 2026 : « Figer le rapport quand le club valide le mois (instantané en base) ».
Branche `thinkpad/paie-mois-valide`.

### Ce qui existait avant

- Chaque affichage de l'écran « Paie », l'export CSV et les commandes recalculaient le mois avec les données du jour :
  un tarif changé, un cours attribué ou un remplacement accepté en retard, un abonnement relié à un cours changeaient
  les mois déjà payés.
- « Générer un rapport » (`POST /club/payroll/generate`) écrit `payroll_reports/clubs/payroll_club_<club>_<année>_<mois>.json`
  (Storage). Ce fichier ne sert qu'à faire apparaître le mois dans la liste ; son contenu n'est jamais relu. Il n'est
  donc pas un historique.
- « Réinitialiser » (`POST …/reload` avec `reset_manual_changes`) remet à vide les montants modifiés à la main des cours
  réglés dans le mois ; « Modifier les paiements » (`PUT …/teachers/{id}/payments`) valide, modifie, reporte ou marque
  « non payé » des cours et abonnements. Ces deux actions écrivent dans `lessons` et `subscription_instances`.

### Fonctionnement retenu

- **Valider** (`POST /club/payroll/reports/{année}/{mois}/validate`) : admin du club (`club_user.is_admin`), confirmation
  par mot de passe ou code 2FA (même règle que les congés du club, codes de récupération refusés, limite
  `club-payroll-validation` : 15 essais / 10 min). Seul un mois terminé est validable : le mois en cours (provisoire) et
  les mois futurs sont refusés (422 `PAYROLL_MONTH_NOT_VALIDATABLE`).
- **Instantané** : table `club_payroll_snapshots` (`club_id`, année, mois, `is_current`). Il contient tout ce que l'écran
  montre du mois : totaux et statistiques, rapport par enseignant, lignes par cours / abonnement / attente,
  abonnements sans enseignant (A8), paiements par enseignant tels que la fenêtre « Modifier les paiements » les montre
  (montants modifiés à la main, cours « non payé » et leur motif, reports), version des règles de calcul
  (`CommissionCalculationService::CALCULATION_VERSION`), qui a validé, quand, et par quelle méthode.
  Un seul instantané en vigueur par club et par mois : index unique (`club_id`, année, mois, `is_current`), où
  `is_current` vaut `true` (en vigueur) ou `NULL` (historique).
- **Lecture** : un mois validé est relu depuis l'instantané, jamais recalculé : liste des mois, détail, lignes par jour,
  fenêtre « Modifier les paiements » (en lecture seule), export CSV, « Générer » (renvoie l'instantané, n'écrit plus de
  fichier), `payroll:generate --club=<id>` (option `--recalcul` pour le calcul du jour) et `payroll:diagnose --club=<id>`
  (totaux de l'instantané et écart ; les compteurs et cas sensibles restent ceux des données du jour). Badge
  « Validé le … par … » à l'écran.
- **Écritures refusées** (409 `PAYROLL_MONTH_VALIDATED`) : « Réinitialiser » d'un mois validé, « Modifier les
  paiements » d'un mois validé, et depuis un autre mois toute action qui ferait entrer un paiement dans un mois validé
  ou l'en ferait sortir (report vers un mois validé, date de paiement modifiée, validation d'un cours d'un mois validé).
- **Comparer au calcul actuel** (`GET …/comparison`) : écart instantané / recalcul du jour, au total et par enseignant
  (montant, minutes de cours et d'attente), sans rien écrire.
- **Dévalider** (`POST …/unvalidate`) : admin du club, même confirmation forte, motif obligatoire (5 à 1 000 caractères).
  L'instantané n'est pas supprimé : il passe en historique avec qui, quand, motif, méthode de confirmation et ses
  totaux. Le mois redevient calculé avec les données du jour et peut être revalidé (nouvel instantané). L'écran liste
  les validations retirées du mois.
- **Journal** : validation et dévalidation dans les journaux applicatifs (`Paie club : mois validé`, `… mois dévalidé`),
  refus de confirmation journalisés (`Paie club : confirmation refusée`, sans le secret).
- **Enseignants** : la validation ne les prévient pas (question Q411 posée, recommandation appliquée en attendant :
  aucun envoi).

### Ce qui n'est pas figé

- L'écran admin (`PayrollController`, tous clubs) recalcule toujours.
- Les écrans hors « Paie » (modification d'un cours, remplacements, abonnements) continuent d'écrire dans les cours et
  abonnements d'un mois validé : le mois validé ne bouge pas, l'écart apparaît dans « Comparer au calcul actuel ».

### Mise en service

- Migration `2026_12_09_200000_create_club_payroll_snapshots_table` (réversible : `down` supprime la table).
- Aucun mois n'est validé au déploiement : les mois déjà versés restent recalculés tant que le club ne les a pas
  validés. Le club relit chaque mois déjà payé (avec le relevé d'avant déploiement, § 5) puis le valide.

Tests : `tests/Feature/ClubPayrollMonthValidationTest.php` (tarif changé après validation, écart, dévalidation puis
revalidation, cloisonnement entre clubs, mois en cours refusé, confirmation forte, écritures refusées, commandes),
`frontend/tests/unit/payrollMonthValidation.test.ts` et `frontend/tests/unit/clubPayrollPageValidation.test.ts`.

## 7. Rapport de prestations à contrôler (fichier xlsx par enseignant)

Demande d'Olivier du 9 décembre 2026 : sur un mois précis, envoyer à chaque enseignant un rapport de prestations à
contrôler (xlsx), et que le club ait ce fichier à disposition pour chacun. Branche `thinkpad/paie-rapport-prestations-xlsx`.

- **Source** : `TeacherPrestationReportService`, même source que l'écran « Paie » : instantané pour un mois validé (§ 6),
  sinon `generatePayrollReportWithLines` + `ClubPayrollReportService::teacherPayments` (cours « non payé »). Le total du
  fichier est celui du rapport, jamais recalculé à part. Les lignes de cours portent désormais, à titre descriptif,
  heures de début et de fin, type de cours, tarif horaire et remplacement accepté (« Remplacement de … ») ; un ancien
  instantané sans ces champs est complété (fin = début + durée, tarif lu dans la base de calcul).
- **Fichier** (`TeacherPrestationReportXlsx`, PhpSpreadsheet 5) : en-tête (club, enseignant, mois, état « Provisoire
  (mois en cours) », « Provisoire (mois non validé) » ou « Validé le … », date de génération, date limite), une ligne
  par cours, attente entre cours ou abonnement sans séance (date, début, fin, durée, nature, type, élève(s) comme à
  l'écran, base de calcul, tarif, montant, remarque), totaux (heures et montants), cours non comptés (motif), zone
  « À contrôler ». Valeurs typées, en-tête figé, filtre, A4 paysage une page de large, en-tête répété à l'impression.
  Aucune donnée de contact d'élève.
- **Club** (admin, cloisonné par `club_id`) : panneau « Rapports de prestations à contrôler » dans le mois de l'écran
  « Paie » : téléchargement par enseignant, « Tout télécharger (.zip) », « Envoyer les rapports à contrôler » (tous ou
  une sélection) avec confirmation (destinataires, enseignants sans adresse valide), date limite facultative, état
  « Envoyé le … », renvoi. API : `GET /club/payroll/reports/{année}/{mois}/prestations` (liste),
  `…/prestations/{enseignant}/xlsx`, `…/prestations/zip`, `POST …/prestations/send`.
- **Envoi** : `SendTeacherPrestationReportJob` (file Laravel ; en production `QUEUE_CONNECTION=sync`, l'envoi se fait
  dans la requête, d'où des lots de 3 enseignants par requête depuis l'écran), e-mail `TeacherPrestationReportMail`
  avec le fichier joint et réponse adressée au club. Journal `club_payroll_report_sends` : qui, quand, à qui, mois,
  version (provisoire / validé, instantané lu), total, fichier envoyé. Aucun envoi automatique.
- **Enseignant** : « Rapports de prestations reçus » sur la page « Mes revenus » (`GET /teacher/prestation-reports`),
  téléchargement du fichier exact reçu, limité à ses propres envois.
- **Mois en cours** : envoi permis, marqué provisoire (question Q429, recommandation appliquée en attendant).
- Tests : `tests/Feature/ClubPayrollPrestationReportTest.php`, `frontend/tests/unit/payrollPrestationReports.test.ts`.
- Migration `2026_12_10_090000_create_club_payroll_report_sends_table` (réversible : `down` supprime la table).

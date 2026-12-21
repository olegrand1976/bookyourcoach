# Journal des versions

Versions SemVer, source unique : fichier [`VERSION`](VERSION). Version côté utilisateurs (mêmes changements, en mots
simples) : [`frontend/data/nouveautes.ts`](frontend/data/nouveautes.ts), fenêtre « Nouveautés ». Procédure : section
« Versions » de [CLAUDE.md](CLAUDE.md).

## [2.3.3] — 2026-12-21

### Sécurité
- **Verrou progressif par compte** (#74) : 5 échecs → 15 min, doublé à chaque récidive, plafond 24 h (Redis), même
  réponse et même temps de réponse que pour un compte inconnu ; « mot de passe oublié » reste ouvert et lève le verrou.
- **Mot de passe oublié** : réponse identique que l'adresse existe ou non, plafond par adresse ; appareils de confiance
  2FA révoqués à la réinitialisation.
- **Journal structuré `securite`** (une ligne JSON par événement, IP réelle, identifiant haché) lu par la sentinelle.
- **Alertes** au titulaire + support (copie cachée) au verrouillage et à un accès admin/club depuis un nouvel appareil.

## [2.3.2] — 2026-12-20

### Sécurité
- **Inscription publique** : rôles limités à `teacher`, `student`, `club` (`AuthController::PUBLIC_SIGNUP_ROLES`) ;
  un compte administrateur ne se crée plus par `/api/auth/register`.
- **Connexion** : un compte `is_active = false` est refusé (401, ni jeton ni étape 2FA).
- **2FA des administrateurs** : sans second facteur configuré, le jeton d'enrôlement n'est plus renvoyé dans la réponse
  de connexion ; il part par e-mail (`AdminTwoFactorActivationMail`, lien `/login?activation_2fa=…`).
- **Liste admin des utilisateurs** : `niss` et `bank_account_number` retirés (`User::LIST_HIDDEN_SENSITIVE`).
- **Logo** : SVG refusé à l'envoi (admin et téléversement).
- **Dépendances** : mise à jour de sécurité de `laravel/framework` (12.77), `laravel/sanctum`, Symfony 7.4, Guzzle,
  `league/commonmark`, `dompdf`, `phpseclib` et dépendances (`composer audit` : plus d'avis critique ni élevé hors dev) ;
  `config.platform.php` fixé à 8.3 (image de production).
- **Contrôle d'accès des cours** : `POST /lessons` réservé aux clubs, enseignants et admins ; un enseignant ne crée que
  ses propres cours, pour un élève d'un de ses clubs, sans champs de paie ; un club ne vise que ses élèves
  (`App\Support\ClubMembership`). Suppression directe d'un cours fermée aux élèves (annulation par leur espace).
- **Abonnements** : `POST /student/subscriptions` et `/renew` fermés (création seulement après paiement vérifié) ;
  bénéficiaires d'un abonnement limités aux élèves du club (`store`, `assign`).
- **Enseignants gérés par un club** : plus de mot de passe initial commun (aléatoire, lien de bienvenue) ;
  `auth:audit-weak-passwords --scramble` pour les comptes concernés ; e-mail, NISS et IBAN d'un compte utilisé ailleurs
  non modifiables par un club ; rattachement actif exigé.
- **Données sensibles** : `niss`, `bank_account_number` masqués par défaut sur `User`, `invite_code` sur `Student`
  (visibles seulement pour le titulaire, l'admin et la fiche enseignant du club) ; colonnes limitées dans les réponses
  des cours et des certificats en attente ; liste des certificats limitée aux cours du club.
- **Comptes désactivés** : jetons révoqués à la désactivation, accès refusé aussi aux sessions ouvertes
  (`EnsureAccountIsActive`).
- **Jetons** : durée de vie absolue de 30 jours (`SANCTUM_EXPIRATION`), inactivité ramenée à 14 jours, purge planifiée.
- **Outils internes** : `/docs` et routes de diagnostic fermés en production (`INTERNAL_TOOLS_ENABLED`).
- **Lectures sans écriture** : consultation admin d'un utilisateur et QR codes (création par POST).
- **Erreurs** : plus de détail technique dans les réponses d'erreur hors debug (`HideServerErrorDetails`).
- **Fichiers** : certificat médical validé dès le premier envoi ; extension déduite du contenu.
- **Divers** : plafond sur la génération IA des publications, IP réelle pour le plafond du lien famille, plus de
  début de jeton ni de NISS/IBAN dans les journaux, `DatabaseSeeder` refusé en production.

## [2.3.1] — 2026-12-12

### Modifié
- **Proposition de planning** : le choix ne regarde plus le tarif des moniteurs (précision du 12/12). Objectif = le moins
  de minutes d'attente payée, puis le moins de changements ; plus de filtre « coût total », plus de
  `PLANNING_COMPACTION_OBJECTIVE`. Montants (chiffre d'affaires inchangé, coût des moniteurs, marge) affichés pour
  information ; mail, page et bandeau mettent en avant les minutes d'attente en moins (`saving_minutes`).

## [2.3.0] — 2026-12-12

### Ajouté
- **Proposition de planning** (#67, Q593, Q594, demandes du 12/12) : `planning:propose-compaction` (toutes les 15 min
  de 6 h à 22 h 45) calcule pour chaque club les changements de moniteur **à heure égale** qui réduisent l'attente payée
  entre cours (règle de la paie : `CommissionCalculationService::applyInterLessonGapCompensation`, arrondi au centime
  par attente). `PlanningCompactionService` : programmation dynamique exacte sur les heures de début (état = fin du
  dernier cours de chaque moniteur), seulement les moniteurs déjà présents ce jour-là et sur un type de cours qu'ils
  donnent déjà ce jour-là, jamais deux cours en même temps, au plus `clubs.planning_compaction_max_changes` cours changés
  (3 par défaut, 0 = désactivé) ; coût réel (cours au tarif du nouveau moniteur + attente) : un changement qui ne fait
  pas baisser le coût total n'est jamais proposé ; objectif `PLANNING_COMPACTION_OBJECTIVE` (`wait` par défaut,
  `total`) ; cours refusés, en attente ou commencés jamais déplacés ; journée trop grande → aucune proposition.
  E-mail aux responsables (`ClubPlanningCompactionMail`) la veille dès 18:00, puis à chaque changement de la proposition
  (empreinte `mailed_fingerprint`) jusqu'au premier cours, et « plus de changement proposé » si elle disparaît : chiffre
  d'affaires (inchangé), coût des moniteurs avant / après, marge, économie de chaque changement, effet par moniteur.
  **Validation un par un** : page `/club/proposition-planning` (`PlanningProposalReview.vue`), bandeau dans le planning
  (`PlanningCompactionPanel.vue`) ; `GET /club/planning-proposals/{date}` (recalculée sur le planning actuel),
  `POST …/apply` (groupes), `POST …/reject` (groupe refusé pour ce jour), `POST …/recompute` (plafond). Validation
  jusqu'au début du cours ; 409 si le planning a changé. Après les rappels de 21:30, un changement validé envoie aux
  moniteurs concernés et aux élèves du cours leur programme à jour (`TeacherEveReminderMail` / `StudentEveReminderMail`
  avec `updated`). Chaque changement est tracé (`lesson_action_logs` `updated`, source `planning_compaction` ;
  `lesson_movement_histories` `teacher_reassigned`). Table `planning_compaction_proposals`.
  `CommissionCalculationService::effectiveHourlyRateForTeacherInClub` rendu public (même calcul).
  Simulation sur le club pilote (12/12) : attente payée −52 % sur les 5 jours de cours suivants, −61 % sur
  octobre-novembre, ~2 cours changés par jour. Déclencheur `bookyourcoach-cron-planning-compaction` créé en pause.

## [2.2.1] — 2026-12-11

### Corrigé
- **« Réactiver le cours prévu » créait un doublon** (#66) : le cours existant était cherché avec le moniteur de la
  série (`LegacyRecurringSlotService::materializeLessonForSingleDate`). Quand le moniteur du cours avait changé, le
  cours annulé par l'élève n'était pas retrouvé et un second cours, confirmé, était créé (sans trace). Recherche par
  élève + horaire exact, quel que soit le moniteur (celui de la série d'abord) ; un cours actif d'un autre moniteur est
  renvoyé comme « déjà présent ». La création depuis le planning est désormais journalisée (`created`, série, auteur).
- **« Tous les cours futurs » ne suivait pas la série sur le carnet suivant** (#66) :
  `SubscriptionRecurringSlotRelocationService::findActiveSlotsForSchedule` et
  `LessonDeletionService::queryFutureLessonsForSameSlot` (action `update`) se limitaient à l'abonnement du cours
  modifié. Après bascule de la série sur le carnet suivant, la série et ses cours gardaient l'ancien moniteur ou
  l'ancien horaire. Recherche étendue aux abonnements de l'élève dans le club (`SubscriptionInstance::idsWithSameStudentInClub`) ;
  les séries terminées avant la date du cours sont ignorées. Suppression et annulation gardent leur périmètre.
- **Tableau de bord enseignant : cours des jours de congé du club encore affichés** (#66) : `GET /teacher/dashboard`
  (prochains cours, cours récents, statistiques, heures), `GET /teacher/dashboard-simple` et `GET /teacher/earnings`
  ne filtraient pas `ClubClosureDay`, contrairement à `GET /teacher/lessons` et à la paie. Exclusion par
  `ClubClosureDayService::excludeClosedDaysFromQuery`. Côté élève, déjà conforme (exclus ou marqués « Fermeture club »).

## [2.2.0] — 2026-12-10

### Ajouté
- **Messagerie miroir, lots 2 à 4 et notifications** (#63) : suivi interne (statut, attribution, note, élève et cours
  liés, filtres, compteurs ; repris par Message-ID si l'UIDVALIDITY change) ; envoi par la boîte (SMTP déduit du serveur
  IMAP en liste fermée : Email Pro `proN:587` STARTTLS, MX Plan `ssl0:465` ; fil `In-Reply-To`/`References`, `APPEND`
  dans « Envoyés » trouvé par SPECIAL-USE puis par nom, `\Answered`, corps assaini, signature, pièces jointes bornées,
  plafonds 10/min par responsable et 300/jour par club, journal sans corps) ; actions miroir (`\Seen`, archiver,
  déplacer, supprimer par `UID MOVE` vers la corbeille, jamais d'EXPUNGE) ; notifications (pastille, cloche regroupée,
  e-mail facultatif immédiat ou quotidien `mailbox:notify-digest`, tâche `mailbox-digest` en pause).

### Corrigé
- **Envois de fichiers** (#63) : `ForceJsonResponse` ne réécrit plus le `Content-Type` d'une requête
  `multipart/form-data` (les champs du formulaire étaient perdus).

### Base de données
- `notifications.type` : énumération → chaîne de 64 caractères (contrainte retirée d'abord sur PostgreSQL).

## [2.1.1] — 2026-12-09

### Infrastructure
- **Chantier PostgreSQL, lot 1** (#59) : CI sur trois moteurs (`scripts/direct/ci.sh --db sqlite|mysql|pgsql|tous`,
  statuts `direct-ci`, `direct-ci-mysql`, `direct-ci-pgsql` ; seul `direct-ci` est exigé), schéma PostgreSQL de base
  (`database/schema/pgsql-schema.sql`), `App\Support\Sql` (fonctions de date par moteur, SQL MySQL inchangé),
  recherches en `whereLike`. Plan : `docs/chantiers/MIGRATION_POSTGRESQL.md`. Aucun changement visible.

## [2.1.0] — 2026-12-09

### Ajouté
- **Version visible** : numéro `vX.Y.Z` dans l'en-tête de toutes les mises en page (club, enseignant, élève, admin,
  connexion ; pied de page de l'accueil), commit court en infobulle, fenêtre « Nouveautés » au clic, pastille tant que
  la dernière version n'a pas été consultée (localStorage `activibe-nouveautes-vues`). `/api/health` renvoie `version`
  et `commit`. Cloud Build : étape `build-info` (fichier `VERSION` + `$SHORT_SHA` ou `_APP_COMMIT`), `APP_VERSION` /
  `APP_COMMIT` sur le service API, `frontend/build-info.json` lu par `nuxt.config.ts` ; le contrôle de santé signale
  une version servie différente.
- **Remplacements** (#53) : commande `lesson-replacements:send-validation-reminders` (quotidienne, 08:15, en pause sur
  Cloud Scheduler au déploiement) : relances J+1, J+3, J+7 des demandes `pending` dont le cours a eu lieu, aux deux
  enseignants, un e-mail par enseignant et par club, responsables du club en copie à J+7 ; colonnes
  `validation_reminders_count` et `last_validation_reminder_at`. Demandeur en copie de l'invitation ; bandeau
  « Réponse à valider » sur le tableau de bord enseignant.
- **Paie : mois validé** (#56) : validation d'un mois terminé (mot de passe ou 2FA), instantané figé en base
  (`club_payroll_snapshots`, cloisonné par `club_id`), écritures refusées (409) sur un mois validé, comparaison avec le
  calcul du jour, dévalidation avec motif et historique. `CommissionCalculationService::CALCULATION_VERSION`.
- **Messagerie miroir, lot 1** (#57) : boîte e-mail commune du club recopiée en lecture (IMAP, `directorytree/imapengine`),
  mot de passe chiffré, confirmation forte, `mailbox:sync` (incrémentale, idempotente, `--dry-run`), HTML assaini,
  pièces jointes à la demande. Tâche `mailbox-sync` en pause sur Cloud Scheduler.

- **Paie : rapports de prestations xlsx** (#61) : un fichier par enseignant et par mois (PhpSpreadsheet), même source
  que l'écran « Paie » (instantané si le mois est validé), téléchargement unitaire ou zip, envoi par e-mail à contrôler
  (journal `club_payroll_report_sends`, renvoi possible), section « Rapports de prestations reçus » côté enseignant.
- **Messagerie : OVH Email Pro** (#62) : `pro1|pro2|pro3.mail.ovh.net` dans la liste fermée des serveurs IMAP.

### Corrigé
- **Annulation par l'élève** (#54) : le bouton « Annuler ce cours » ne s'affichait jamais dans le planning
  (`start` vs `start_time`) ; délai réel lu via `GET /api/student/bookings/{id}/cancellation-policy` ; confirmation et
  erreurs dans la fenêtre ; recherche du cours sur tout le foyer.
- **Paie club** (#55) : anomalies A1 à A8 (reports comptés deux fois, total de « Modifier les paiements », attente entre
  cours qui se chevauchent, jour de congé d'un cours reporté, mois tout en abonnements, filtre `--club` des commandes,
  tuile « Total payé », abonnements payés sans enseignant signalés). Détail : `docs/CONTROLE_PAIE_CLUB_2026-12-09.md`.

### Infrastructure
- **Déploiement** (#58) : `/api/health` interrogé jusqu'à 8 fois (15 s d'écart) après la mise en ligne ; l'échec du
  contrôle n'annule plus la mise à jour de l'image des jobs `bookyourcoach-cron-*`.

## [2.0.0] — 2026-01-03

Dernière version étiquetée avant la reprise de la numérotation (tag `v2.0.0`). Pas de journal détaillé.

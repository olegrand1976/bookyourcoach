# Veille planning et génération des séries

## Contexte : incident du 12/11/2026

La nuit du 12/11/2026, les tâches `recurring-slots:generate-lessons` (02:00) et `recurring-slots:prolong` (02:30),
relancées la veille, ont créé 170 cours et repoussé la fin de 114 séries :

- séries **annulées** régénérées (le générateur ne filtrait pas le statut) ;
- séries **terminées depuis des mois** mais restées `active` rouvertes jusqu'en 2027 (prolong traitait toute date de fin
  comme un horizon glissant) — d'où des cours d'enseignants qui ne donnent plus cours ;
- aucun contrôle de conflit : créneaux surchargés (6 cours pour 4 places), élèves et enseignants en double ;
- rien de tracé dans l'historique des cours.

## Règles en place

**Génération** (`LegacyRecurringSlotService::generateLessonsForSlot`) — jamais de cours :
- pour une série non `active` ;
- à une date sautée (`skipped_dates`, posée par la suppression d'un cours) ou déjà occupée par un cours de la série ;
- en conflit : élève déjà pris, enseignant déjà pris, créneau du club complet (pic de cours simultanés ≥ `max_slots`).
  Les conflits sont renvoyés dans `conflicts` (type, date, heure, message) et journalisés.
- Chaque cours généré est tracé dans l'historique (`generated`, rôle `system`).

**Prolongation** (`ProlongRecurringSlotsService`) :
- série en cours : date de fin repoussée à l'horizon de 26 semaines (ou à la fin du « dernier abonnement ») ;
- série terminée : rouverte seulement si elle s'est arrêtée il y a au plus 8 semaines **et** que l'élève n'a pas de
  série active commencée depuis (changement d'enseignant ou d'horaire) ;
- série dont la fin a été voulue (`end_locked_at`, posé par `truncateFromDate` : suppression « toutes les suivantes »,
  fin de série depuis le planning) : jamais prolongée.

**Planification** : seule `recurring-slots:prolong` (02:30) génère la nuit. `recurring-slots:generate-lessons` n'est plus
planifiée (doublon) ; son déclencheur Cloud Scheduler `bookyourcoach-cron-generate-lessons` reste en pause.

**Simulation** : `--dry-run` de `recurring-slots:prolong` et `recurring-slots:generate-lessons` exécute le vrai traitement
dans une transaction annulée et liste les séries prolongées et les cours qui seraient créés. À lancer hors des heures
d'usage (verrous le temps du calcul).

## Veille planning (`planning:check-consistency`)

Chaque jour à 18:00 (Europe/Brussels), contrôle du planning du lendemain, club par club :

| Niveau | Contrôle |
|---|---|
| à corriger | créneau au-delà de `max_slots` ; enseignant ou élève à deux cours en même temps ; enseignant inactif dans le club ; cours généré (resté intact) sans série active ; cours généré réapparu après une suppression |
| à vérifier | cours hors des créneaux ouverts ou hors grille ; élève avec plusieurs cours le jour même dont un généré ; cours un jour de congé |

S'il y a au moins un point « à corriger » :
- e-mail aux responsables du club (`Club::stakeholderUsersNotifiableByMail`) ;
- issue GitHub (label `veille-planning`) **sans aucune donnée personnelle** (dépôt public), si
  `GITHUB_PLANNING_ISSUES_TOKEN` est configuré. Les issues sont traitées par Claude avec `/traiter-veille-planning`.

```bash
php artisan planning:check-consistency --dry-run                       # demain, sans envoi
php artisan planning:check-consistency --date=2026-11-14 --days=7 --dry-run   # rapport sur 7 jours
```

## Remise en état après une génération erronée

`recurring-slots:repair-night-run` (simulation par défaut, `--apply` pour écrire) :
- `--lessons=` : cours générés à supprimer, seulement s'ils sont intacts (note de génération, statut confirmé, jamais
  modifiés, aucune action tracée) — trace « Suppression », date sautée sur la série active, détachement de l'abonnement,
  recalcul des compteurs ;
- `--slot-ends=id:AAAA-MM-JJ,…` : séries à refermer à leur ancienne date de fin (verrouillée), jamais avant le dernier
  cours futur restant de la série.

Sur Cloud Run (séparateur `@` car les listes contiennent des virgules) :

```bash
gcloud run jobs execute bookyourcoach-cron-prolong --region=europe-west9 --wait \
  --args='^@^artisan@recurring-slots:repair-night-run@--lessons=1,2@--slot-ends=10:2026-03-08'
```

Toujours faire une sauvegarde avant `--apply` (`gcloud sql export sql …`).

## Proposition de planning (récapitulatif chaque soir dès 18:00, puis à chaque changement)

Décisions Q593 et Q594 du 12/12/2026, complétées le 12/12 (validation un par un, impact financier, e-mail à chaque
changement). But : réduire l'**attente payée** des moniteurs. La paie rémunère tout intervalle entre deux cours d'un même
moniteur le même jour, au tarif horaire du moniteur, sans plafond
(`CommissionCalculationService::applyInterLessonGapCompensation`). Contrainte : **aucun horaire d'élève ne change**.

Le seul levier est donc de confier des cours à un autre moniteur, à heure égale. Calcul exact
(`PlanningCompactionService`, programmation dynamique, sans IA ni service externe), pour chaque club actif dont le plafond
`clubs.planning_compaction_max_changes` est > 0 (3 par défaut) :
- seulement les moniteurs déjà présents ce jour-là, et seulement sur un type de cours qu'ils donnent déjà ce jour-là ;
- jamais deux cours en même temps pour un moniteur ; au plus N cours changent de moniteur ;
- objectif : le moins de **minutes** d'attente payée, puis le moins de changements. **Le tarif des moniteurs n'entre pas
  dans le choix** (précision du 12/12 : « on ne regarde pas au tarif ») ;
- les cours refusés par le club, en attente ou déjà commencés gardent leur moniteur ;
- rien un jour de congé ; journée trop grande (plus de 8 moniteurs ou 150 cours) : aucune proposition.

**Impact financier, pour information** (mail, page) : le chiffre d'affaires des cours (prix payé par les élèves) ne
change pas ; le coût des moniteurs (cours au tarif de chacun + attente, comme la paie) et donc la marge sont affichés avant
/ après. Chaque changement porte ses minutes d'attente en moins et son effet sur le coût s'il est validé seul.

**Validation un par un** : page `/club/proposition-planning?date=AAAA-MM-JJ` (lien de l'e-mail, bandeau du planning).
Chaque changement se valide ou se refuse séparément ; un « échange lié » (un moniteur reprend un cours au moment où il en
cède un autre) se valide d'un bloc, sinon un moniteur aurait deux cours à la fois. Après chaque décision, la proposition
est recalculée sur le planning à jour (changements validés acquis, refus conservés pour ce jour). La page règle aussi le
plafond (0 = plus de proposition). Validation possible jusqu'au début du cours concerné ; refusée si un cours a changé
depuis l'affichage (HTTP 409, la page se recharge).

**E-mails aux responsables** : commande `planning:propose-compaction` toutes les 15 min de 6 h à 22 h 45
(Cloud Run Job `bookyourcoach-cron-planning-compaction`).
- **Récapitulatif du soir** (2.4.0, demande du 12/12) : chaque soir dès 18:00, un e-mail pour le lendemain, **même s'il
  n'y a rien à proposer** (« aucun changement à proposer », avec le nombre de cours, l'attente payée et le coût actuels) ;
  une fois par jour (`recap_sent_at`). Pas d'e-mail pour un jour sans cours.
- **Ensuite, contrôle seulement si le planning a changé** : à chaque passage (demain après le récapitulatif, aujourd'hui
  jusqu'au premier cours), une empreinte du planning (cours, moniteurs, horaires, statuts, type de cours, plafond de
  changements, refus du club ; une requête) est comparée à celle du dernier contrôle
  (`checked_planning_fingerprint`). Identique : ni calcul ni e-mail. Différente : la proposition est recalculée, et un
  e-mail ne part que si **la proposition elle-même** a changé (nouvelle proposition, mise à jour, « plus de changement
  proposé »). Un envoi en échec efface l'empreinte : le passage suivant recalcule et réessaie. `--force` recalcule et
  renvoie.
- Rien après le premier cours du jour. Les décisions prises sur la page ne déclenchent pas d'e-mail (le responsable voit
  déjà la proposition à jour, et l'empreinte du planning est mise à jour). Empreinte des changements proposés :
  `planning_compaction_proposals.mailed_fingerprint`.

**Rappels déjà partis** : un changement validé après 21:30 la veille (`PLANNING_COMPACTION_EVE_REMINDERS_AT`) envoie
aussitôt aux moniteurs concernés (ancien et nouveau) et aux élèves du cours leur programme à jour, marqué « Modification ».

Chaque changement est tracé dans l'historique du cours (`updated`, source `planning_compaction`, ancien moniteur) et dans
les mouvements (`teacher_reassigned`). Le cours garde son abonnement et son prix ; la série récurrente garde son moniteur.

```bash
php artisan planning:propose-compaction --dry-run                 # aujourd'hui (+ demain après 18:00), sans rien enregistrer ni envoyer
php artisan planning:propose-compaction --date=2026-12-19 --club=11 --dry-run
```

Simulation sur le club pilote (12/12/2026, lecture seule) : 287 € → 138 € d'attente payée sur les 5 jours de cours
suivants (−52 %), 545 € → 214 € sur octobre-novembre (−61 %), environ 2 cours changés par jour.

## Rappels de la veille au soir (21h30)

Commande `lessons:send-eve-reminders` (Cloud Run Job `bookyourcoach-cron-eve-reminders`, 21:30 Europe/Brussels) :

- **Moniteurs** : chaque moniteur actif dans le club reçoit ses cours du lendemain (heure, élèves). Si un seul cours
  est prévu au premier horaire de la journée, son moniteur est prévenu qu'il sera seul : arriver un peu plus tôt pour
  ouvrir et préparer (objet préfixé « [Ouverture] »).
- **Élèves** : un e-mail par adresse (foyer regroupé) avec chaque cours du lendemain, l'heure et le moniteur. Les élèves
  ayant désactivé les notifications (`notifications_enabled = false`) ne reçoivent rien.
- Rien un jour de congé du club ni pour les cours annulés ; un destinataire n'est servi qu'une fois par jour (cache 36 h,
  `--force` pour renvoyer).
- `--dry-run` liste les destinataires (adresses masquées) sans rien envoyer ; `--date=AAAA-MM-JJ`, `--club=`,
  `--only=teachers|students`.

Remplace l'ancien rappel « 24 h avant » programmé à la création du cours : avec la file `sync` de la prod, il partait en
réalité au moment de la réservation.

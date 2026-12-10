# Documentation BookYourCoach

Vue d’ensemble de la documentation du projet.

## Documentation principale

- **[Documentation fonctionnelle](DOCUMENTATION_FONCTIONNELLE.md)** – Rôles, permissions, fonctionnalités par acteur (admin, club, enseignant, étudiant), gestion des cours, abonnements, finances, notifications, intégrations.
- **[Documentation technique](DOCUMENTATION_TECHNIQUE.md)** – Stack, architecture, structure du projet, modèles, API REST, auth, services, BDD, tests, déploiement, frontend.

## Démarrage et scripts

- **[README principal](../README.md)** – Installation, Docker, commandes de base.
- **[Scripts utilitaires](../scripts/README.md)** – `test-all.sh`, `docker-maintenance.sh`, `deploy.sh`.

## Déploiement et configuration

- **[Déploiement production](PRODUCTION_DEPLOYMENT.md)** – Préparation serveur, variables d’environnement, Docker, SSL.
- **[Configuration Sanctum](PRODUCTION_SANCTUM_CONFIG.md)** – Authentification API / SPA.
- **[Template environnement](PRODUCTION_ENV_TEMPLATE.md)** – Variables d’environnement.
- **[GitHub Actions](GITHUB_ACTIONS_CONFIG.md)** – CI/CD.

## Références par thème

- **Récurrence des cours :** [RECURRENCE_COURS_ANALYSE.md](RECURRENCE_COURS_ANALYSE.md) — Flux, validation 26 semaines, erreurs corrigées.
- **Cours restants (abonnements) :** [SUBSCRIPTION_REMAINING_LESSONS.md](SUBSCRIPTION_REMAINING_LESSONS.md) — Métriques `remaining_consumed` / `remaining_bookable`, recalcul, limites collectif.
- **Auth / CORS :** [AUTH_SOLUTION.md](AUTH_SOLUTION.md), [config CORS](../config/cors.php)
- **Veille planning et génération des séries :** [VEILLE_PLANNING.md](VEILLE_PLANNING.md) — Règles de génération/prolongation, contrôle de la veille, remise en état (incident du 12/11/2026).
- **Paie club :** [CONTROLE_PAIE_CLUB_2026-12-09.md](CONTROLE_PAIE_CLUB_2026-12-09.md) — Règles de calcul, anomalies corrigées, points ouverts, vérifications sur les données réelles, mois validé (instantané figé, Q378).
- **Messagerie miroir (boîte e-mail commune du club, OVH en IMAP) :** [SPEC_MESSAGERIE_MIROIR.md](SPEC_MESSAGERIE_MIROIR.md) — L1 (lecture), L2 (statut, attribution, élève/cours), L3 (envoi par la boîte), L4 (actions miroir), notifications des nouveaux e-mails ; Exchange (Email Pro) et Zimbra (MX Plan), modèle de données, sécurité, RGPD, limites IMAP, planification.
- **Chantier MySQL → PostgreSQL :** [chantiers/MIGRATION_POSTGRESQL.md](chantiers/MIGRATION_POSTGRESQL.md) — Inventaire, lots jusqu'à la bascule, CI sur les deux moteurs (`scripts/direct/ci.sh --db`), règle des nouvelles migrations.
- **Double authentification (club / admin) :** [TWO_FACTOR_AUTH.md](TWO_FACTOR_AUTH.md)
- **Intégrations :** [Google Calendar](GOOGLE_CALENDAR_INTEGRATION.md), [calendrier étudiant](student-calendar-integration.md)
- **Mobile :** [Démarrage élève](../mobile/DEMARRAGE-ELEVE.md), [Démarrage enseignant](../mobile/DEMARRAGE-ENSEIGNANT.md), [Fonctionnalités élève](../mobile/FONCTIONNALITES-ELEVE.md), [Fonctionnalités enseignant](../mobile/FONCTIONNALITES-ENSEIGNANT.md)

## URLs de développement

- Frontend : http://localhost:3000  
- Backend API : http://localhost:8080  
- phpMyAdmin : http://localhost:8082  
- Neo4j : http://localhost:7474

---

*Dernière mise à jour : Mars 2025*

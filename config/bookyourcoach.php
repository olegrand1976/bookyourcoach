<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Logs détaillés validation récurrence (POST /lessons)
    |--------------------------------------------------------------------------
    |
    | Si true : chaque conflit (cours ou subscription_recurring_slots) est
    | journalisé avec IDs, horaires UTC et contexte — utile pour diagnostiquer
    | les 422 « Conflits détectés sur N occurrence(s) » en production.
    | Désactiver (false) si le volume de logs est trop élevé.
    |
    */
    'log_recurring_validation_conflicts' => env('RECURRING_VALIDATION_LOG_CONFLICTS', false),

    /*
    |--------------------------------------------------------------------------
    | Rapport veille : planning + analyse IA pour les responsables club
    |--------------------------------------------------------------------------
    |
    | La commande club:send-daily-planning-insights envoie la veille le planning du
    | lendemain (timezone) aux e-mails stakeholder (owner/manager/admin), par défaut
    | à 8h. Désactiver le schedule sans bloquer l’appel manuel de la commande.
    |
    */
    'club_daily_planning_insight' => [
        'enabled' => env('CLUB_DAILY_PLANNING_INSIGHT_ENABLED', true),
        'schedule_time' => env('CLUB_DAILY_PLANNING_INSIGHT_TIME', '08:00'),
        'timezone' => env('CLUB_DAILY_PLANNING_INSIGHT_TIMEZONE', 'Europe/Brussels'),
        'use_ai' => env('CLUB_DAILY_PLANNING_INSIGHT_USE_AI', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Veille abonnements en fin de vie (e-mail N jours avant chaque jour de cours)
    |--------------------------------------------------------------------------
    | Un abonnement est signalé dès qu'un seuil (cours restants OU jours avant
    | expiration) est atteint ; le niveau le plus urgent atteint l'emporte.
    | lead_days : l'e-mail part N jours avant les cours concernés (défaut 2), pour
    | laisser au responsable le temps de prévenir les familles (dès 3 séances restantes).
    */
    'subscription_expiry_watch' => [
        'enabled' => env('SUBSCRIPTION_EXPIRY_WATCH_ENABLED', true),
        'lead_days' => max(1, (int) env('SUBSCRIPTION_EXPIRY_WATCH_LEAD_DAYS', 2)),
        'schedule_time' => env('SUBSCRIPTION_EXPIRY_WATCH_TIME', '07:45'),
        'timezone' => env('SUBSCRIPTION_EXPIRY_WATCH_TIMEZONE', 'Europe/Brussels'),
        'dashboard_days' => (int) env('SUBSCRIPTION_EXPIRY_WATCH_DASHBOARD_DAYS', 7),
        'thresholds' => [
            'critical' => ['lessons' => 1, 'days' => 3],
            'urgent' => ['lessons' => 2, 'days' => 7],
            'watch' => ['lessons' => 3, 'days' => 14],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Conseil créneaux récurrents (prévisualisation + enrichissement 422)
    |--------------------------------------------------------------------------
    */
    'recurring_planning_advice' => [
        'timezone' => env('RECURRING_PLANNING_ADVICE_TIMEZONE', 'Europe/Brussels'),
        'use_ai' => env('RECURRING_PLANNING_ADVICE_USE_AI', true),
        'attach_on_validation_failure' => env('RECURRING_PLANNING_ADVICE_ATTACH_ON_422', true),
        'max_candidates_to_validate' => (int) env('RECURRING_PLANNING_ADVICE_MAX_CANDIDATES', 10),
        'max_alternatives_returned' => (int) env('RECURRING_PLANNING_ADVICE_MAX_ALTERNATIVES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Date calendaire des cours (fermeture club, filtres planning, récurrence)
    |--------------------------------------------------------------------------
    */
    'lesson_calendar' => [
        'timezone' => env('LESSON_CALENDAR_TIMEZONE', env('CLUB_DAILY_PLANNING_INSIGHT_TIMEZONE', 'Europe/Paris')),
        // Par défaut identique au calendrier club : évite CONVERT_TZ MySQL si stockage naïf local.
        'db_storage_timezone' => env('LESSON_DB_STORAGE_TIMEZONE', env('LESSON_CALENDAR_TIMEZONE', env('CLUB_DAILY_PLANNING_INSIGHT_TIMEZONE', 'Europe/Paris'))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sécurité des connexions
    |--------------------------------------------------------------------------
    |
    | idle_days : un jeton inutilisé pendant cette durée cesse d'être accepté
    | (expiration glissante). La même valeur sert au contrôle à l'authentification
    | et à la purge planifiée — une seule source, pour qu'elles ne divergent pas.
    */
    'auth' => [
        'token_idle_days' => (int) env('AUTH_TOKEN_IDLE_DAYS', 14),
        'password_min_length' => (int) env('AUTH_PASSWORD_MIN_LENGTH', 12),
        // Vérification auprès de HaveIBeenPwned (k-anonymat). Désactivée hors production
        // pour ne pas rendre la suite de tests dépendante du réseau.
        'password_uncompromised' => filter_var(env('AUTH_PASSWORD_UNCOMPROMISED', true), FILTER_VALIDATE_BOOLEAN),
        'login_max_attempts' => (int) env('AUTH_LOGIN_MAX_ATTEMPTS', 5),
        'login_decay_minutes' => (int) env('AUTH_LOGIN_DECAY_MINUTES', 10),
        // Plafond par adresse IP : volontairement large, car une sortie réseau
        // partagée (wifi de club) porte les connexions légitimes de tout le monde.
        'login_max_attempts_per_ip' => (int) env('AUTH_LOGIN_MAX_ATTEMPTS_PER_IP', 60),

        /*
        | Nombre de relais de confiance en bout de chaîne X-Forwarded-For.
        |
        | Derrière un load balancer Google devant Cloud Run, l'en-tête vaut
        | « <valeur fournie par le client>, <IP client>, <IP du LB> » : la vraie
        | adresse est donc l'avant-dernière, d'où la valeur 1. Tout ce qui est à
        | gauche peut avoir été forgé par le client et n'est jamais utilisé comme
        | source de vérité — seulement conservé tel quel pour vérification.
        */
        'trusted_proxy_hops' => (int) env('AUTH_TRUSTED_PROXY_HOPS', 1),

        // Historique des connexions : les adresses IP sont des données personnelles,
        // la purge est planifiée et la durée assumée (RGPD, minimisation).
        'login_history_retention_days' => (int) env('AUTH_LOGIN_HISTORY_RETENTION_DAYS', 365),

        // Base GeoLite2 embarquée : résolution hors ligne, aucune donnée envoyée à un tiers.
        // Absente, la géolocalisation est simplement vide — jamais bloquante.
        'geoip_city_database' => env('GEOIP_CITY_DATABASE', storage_path('app/geoip/GeoLite2-City.mmdb')),
        'geoip_asn_database' => env('GEOIP_ASN_DATABASE', storage_path('app/geoip/GeoLite2-ASN.mmdb')),

        /*
        | Double authentification (TOTP) des comptes club et admin.
        |
        | two_factor_enforced est un interrupteur de secours, pas une option métier :
        | à false, club et admin se connectent de nouveau avec leur seul mot de passe.
        | Il permet de débloquer la plateforme sans redéploiement si l'enrôlement
        | échoue en masse — à remettre à true dès l'incident réglé.
        */
        'two_factor_enforced' => filter_var(env('AUTH_TWO_FACTOR_ENFORCED', true), FILTER_VALIDATE_BOOLEAN),
        'two_factor_issuer' => env('AUTH_TWO_FACTOR_ISSUER', env('APP_NAME', 'activibe')),
        'two_factor_challenge_ttl_minutes' => (int) env('AUTH_TWO_FACTOR_CHALLENGE_TTL_MINUTES', 10),
        'two_factor_trusted_device_days' => (int) env('AUTH_TWO_FACTOR_TRUSTED_DEVICE_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Boîte e-mail commune du club (messagerie miroir, docs/SPEC_MESSAGERIE_MIROIR.md)
    |--------------------------------------------------------------------------
    |
    | La boîte reste la source de vérité ; activibe en garde une copie en lecture,
    | limitée dans le temps (retention_days, RGPD) et effacée à la déconnexion.
    | Serveur par défaut : OVH (MX Plan / Zimbra), IMAP sur SSL/TLS port 993 ;
    | imap.mail.ovh.net est l'autre nom documenté du même service. Les boîtes OVH Email Pro
    | sont sur des serveurs Exchange (pro1/pro2/pro3.mail.ovh.net, IMAP 993) : le serveur exact
    | d'une boîte est indiqué dans l'espace client OVH (09/12/2026 : info@activibe.be est une Email Pro).
    */
    'mailbox' => [
        'default_host' => env('MAILBOX_DEFAULT_IMAP_HOST', 'ssl0.ovh.net'),
        'default_port' => (int) env('MAILBOX_DEFAULT_IMAP_PORT', 993),
        // Serveurs et ports acceptés à la connexion : liste fermée, pour que l'écran ne
        // puisse pas servir à faire sonder un autre serveur (réseau interne, métadonnées).
        'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('MAILBOX_ALLOWED_IMAP_HOSTS', 'ssl0.ovh.net,imap.mail.ovh.net,pro1.mail.ovh.net,pro2.mail.ovh.net,pro3.mail.ovh.net'))))),
        'allowed_ports' => array_values(array_filter(array_map('intval', explode(',', (string) env('MAILBOX_ALLOWED_IMAP_PORTS', '993'))))),
        'timeout_seconds' => (int) env('MAILBOX_IMAP_TIMEOUT', 20),
        // Première synchronisation : les e-mails reçus depuis ce nombre de jours.
        'initial_days' => (int) env('MAILBOX_INITIAL_DAYS', 30),
        // Copie locale purgée au-delà (l'e-mail reste dans la boîte OVH). <= 0 : pas de purge.
        'retention_days' => (int) env('MAILBOX_RETENTION_DAYS', 90),
        // Plafond par passage : la suite au passage suivant (job court, mémoire bornée).
        'max_messages_per_pass' => (int) env('MAILBOX_MAX_MESSAGES_PER_PASS', 100),
        // Corps conservés au plus (octets) ; au-delà, tronqués et signalés.
        'body_max_bytes' => (int) env('MAILBOX_BODY_MAX_BYTES', 1_000_000),
        // Pièce jointe téléchargée à la demande au plus (octets).
        'attachment_max_bytes' => (int) env('MAILBOX_ATTACHMENT_MAX_BYTES', 25 * 1024 * 1024),
        // Verrou anti-chevauchement d'un passage (secondes).
        'lock_seconds' => (int) env('MAILBOX_SYNC_LOCK_SECONDS', 600),

        // Envoi (lot 3) : serveur SMTP du même fournisseur, déduit du serveur IMAP de la boîte
        // (liste fermée, mêmes identifiants). Email Pro : 587 STARTTLS ; MX Plan : 465 SSL/TLS.
        'smtp_servers' => [
            'ssl0.ovh.net' => ['host' => 'ssl0.ovh.net', 'port' => 465, 'encryption' => 'ssl'],
            'imap.mail.ovh.net' => ['host' => 'smtp.mail.ovh.net', 'port' => 465, 'encryption' => 'ssl'],
            'pro1.mail.ovh.net' => ['host' => 'pro1.mail.ovh.net', 'port' => 587, 'encryption' => 'starttls'],
            'pro2.mail.ovh.net' => ['host' => 'pro2.mail.ovh.net', 'port' => 587, 'encryption' => 'starttls'],
            'pro3.mail.ovh.net' => ['host' => 'pro3.mail.ovh.net', 'port' => 587, 'encryption' => 'starttls'],
        ],
        // Destinataires (À + Cc) par message au plus.
        'send_max_recipients' => (int) env('MAILBOX_SEND_MAX_RECIPIENTS', 30),
        // Pièces jointes d'un envoi : nombre, taille par fichier et taille totale (octets).
        'send_max_attachments' => (int) env('MAILBOX_SEND_MAX_ATTACHMENTS', 10),
        'send_attachment_max_bytes' => (int) env('MAILBOX_SEND_ATTACHMENT_MAX_BYTES', 10 * 1024 * 1024),
        'send_total_max_bytes' => (int) env('MAILBOX_SEND_TOTAL_MAX_BYTES', 15 * 1024 * 1024),
        // Plafonds d'envoi : par responsable et par minute, par club et par jour.
        'send_per_minute' => (int) env('MAILBOX_SEND_PER_MINUTE', 10),
        'send_per_day_per_club' => (int) env('MAILBOX_SEND_PER_DAY_PER_CLUB', 300),

        // Notifications des nouveaux e-mails (Q458 : cloche oui, e-mail jamais par défaut).
        'notify_in_app_default' => filter_var(env('MAILBOX_NOTIFY_IN_APP_DEFAULT', true), FILTER_VALIDATE_BOOLEAN),
        'notify_email_default' => env('MAILBOX_NOTIFY_EMAIL_DEFAULT', 'never'),
        // E-mail « immédiat regroupé » : au plus un par responsable sur cet intervalle (minutes).
        'notify_email_min_interval_minutes' => (int) env('MAILBOX_NOTIFY_EMAIL_MIN_INTERVAL', 15),
        // Lignes (expéditeur + sujet) au plus dans un e-mail de notification.
        'notify_email_max_lines' => (int) env('MAILBOX_NOTIFY_EMAIL_MAX_LINES', 20),
    ],

    /*
    | Proposition de planning (planning:propose-compaction, toutes les 15 min) : premier envoi pour le lendemain à
    | partir de send_from la veille, puis nouvel e-mail à chaque changement jusqu'au premier cours du jour. Un changement
    | validé après eve_reminders_at la veille (rappels déjà partis) est annoncé aux moniteurs et élèves concernés.
    */
    'planning_compaction' => [
        'send_from' => env('PLANNING_COMPACTION_SEND_FROM', '18:00'),
        'eve_reminders_at' => env('PLANNING_COMPACTION_EVE_REMINDERS_AT', '21:30'),
    ],


    /*
    |--------------------------------------------------------------------------
    | Outils internes (documentation API, routes de diagnostic)
    |--------------------------------------------------------------------------
    |
    | Fermés en production (réponse 404) : ils décrivent l'API ou la base et ne
    | servent qu'au développement. INTERNAL_TOOLS_ENABLED=true les rouvre au besoin.
    */
    'internal_tools_enabled' => filter_var(
        env('INTERNAL_TOOLS_ENABLED', env('APP_ENV', 'production') !== 'production'),
        FILTER_VALIDATE_BOOLEAN
    ),

];

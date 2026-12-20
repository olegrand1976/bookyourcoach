<?php

/*
| Protection des accès (incident du 19-20/12/2026) : verrouillage progressif par
| compte, journal structuré pour la sentinelle de bordure, alertes au titulaire et
| au support. Valeurs par défaut sûres ; chaque seuil se règle sans redéploiement.
*/
return [
    'appli' => env('SECURITE_APPLI', 'bookyourcoach'),
    // php://stderr en prod (Cloud Logging lit chaque ligne JSON) ; « log » = canal Laravel.
    'journal' => env('SECURITE_JOURNAL', 'php://stderr'),
    'alertes_email' => env('SECURITE_ALERTES_EMAIL', 'support@ll-it-sc.be'),
    'roles_surveilles' => array_filter(explode(',', (string) env('SECURITE_ROLES_SURVEILLES', 'admin,club'))),
    'verrou' => [
        'seuil' => (int) env('SECURITE_VERROU_SEUIL', 5),
        'fenetre_minutes' => (int) env('SECURITE_VERROU_FENETRE_MINUTES', 15),
        'duree_minutes' => (int) env('SECURITE_VERROU_DUREE_MINUTES', 15),
        'plafond_minutes' => (int) env('SECURITE_VERROU_PLAFOND_MINUTES', 1440),
    ],
    // Demandes de « mot de passe oublié » par adresse, toutes IP confondues.
    'mdp_oublie_par_heure' => (int) env('SECURITE_MDP_OUBLIE_PAR_HEURE', 5),
];

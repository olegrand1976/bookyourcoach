<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'stripe' => [
        'model' => env('STRIPE_MODEL', App\Models\User::class),
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook' => [
            'secret' => env('STRIPE_WEBHOOK_SECRET'),
            'tolerance' => env('STRIPE_WEBHOOK_TOLERANCE', 300),
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'calendar' => [
            'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
            'redirect_uri' => env('GOOGLE_CALENDAR_REDIRECT_URI'),
            'application_name' => env('GOOGLE_CALENDAR_APPLICATION_NAME', 'Activibe Calendar'),
        ],
    ],

    // Veille planning : une issue GitHub par jour signalé, pour analyse et correction (dépôt public :
    // jamais de nom ni de donnée personnelle, seulement des identifiants). Inactif sans jeton.
    'github_planning_issues' => [
        'token' => env('GITHUB_PLANNING_ISSUES_TOKEN'),
        'repo' => env('GITHUB_PLANNING_ISSUES_REPO', 'olegrand1976/bookyourcoach'),
        'label' => env('GITHUB_PLANNING_ISSUES_LABEL', 'veille-planning'),
    ],

    // IA : Gemini sur Vertex AI dans l'UE, jeton du compte de service d'exécution (ADC), aucune clé API.
    // Étiquettes {app: bookyourcoach, env: prod|staging|inconnu, fonction} sur chaque requête.
    'vertex' => [
        'enabled' => env('VERTEX_AI_ENABLED', true),
        'project' => env('GOOGLE_CLOUD_PROJECT', 'premedica-prod-2025'),
        // « eu » (multirégion, aiplatform.eu.rep.googleapis.com) ou une région europe-* de l'UE ; sinon refus.
        'location' => env('VERTEX_LOCATION', 'eu'),
        'token_cache_store' => env('VERTEX_TOKEN_CACHE_STORE', 'file'),
    ],

    'gemini' => [
        // gemini-2.5-flash et Imagen ne sont pas servis sur Vertex AI « eu » : modèles du catalogue UE.
        'model' => env('GEMINI_MODEL', 'gemini-4-hydrogen'),
        'text_models' => [
            env('GEMINI_MODEL', 'gemini-4-hydrogen'),
        ],
        'image_models' => [
            env('GEMINI_IMAGE_MODEL', 'gemini-3.1-flash-image'),
        ],
    ],

    // Défi anti-robot (ALTCHA auto-hébergé, App\Http\Middleware\Antirobot) : clé HMAC ≥ 32 octets, sinon off.
    'antirobot' => [
        'key' => env('ANTIROBOT_HMAC_KEY', ''),
        'mode' => env('ANTIROBOT_MODE', 'observe'),
    ],

];

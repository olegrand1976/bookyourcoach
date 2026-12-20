<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Double authentification</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #1f2937; max-width: 640px; margin: 0 auto; padding: 20px; }
        .button { display: inline-block; background: #2563eb; color: #ffffff !important; padding: 12px 20px; border-radius: 8px; text-decoration: none; font-weight: bold; }
        .meta { background: #f9fafb; padding: 12px 16px; border-radius: 8px; border: 1px solid #e5e7eb; font-size: 13px; }
        .warning { margin-top: 20px; color: #b91c1c; font-size: 14px; }
        .footer { margin-top: 24px; font-size: 12px; color: #6b7280; }
    </style>
</head>
<body>
    <p>Bonjour {{ $firstName }},</p>
    <p>Une connexion à votre compte administrateur BookYourCoach demande l'activation de la double authentification. Pour la configurer, ouvrez ce lien (valable quelques minutes) :</p>
    <p><a class="button" href="{{ $activationUrl }}">Activer la double authentification</a></p>
    <div class="meta">
        <div>Demande du {{ $requestedAt }}</div>
        <div>Adresse IP : {{ $ip ?: 'inconnue' }}</div>
        <div>Navigateur : {{ $userAgent ?: 'inconnu' }}</div>
    </div>
    <p class="warning">Si ce n'est pas vous : n'ouvrez pas ce lien, changez votre mot de passe par « mot de passe oublié » et prévenez le support.</p>
    <div class="footer">BookYourCoach</div>
</body>
</html>

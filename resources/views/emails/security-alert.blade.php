<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alerte de sécurité</title>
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
    @if ($type === 'verrouillage')
        <p>Plusieurs tentatives de connexion à votre compte ont échoué. Par sécurité, il est verrouillé pendant {{ $minutes }} minutes.</p>
        <p>Si c'était vous, attendez la fin du verrou ou réinitialisez votre mot de passe : la réinitialisation lève le verrou.</p>
    @else
        <p>Votre compte vient d'être utilisé depuis une adresse ou un navigateur que nous ne connaissions pas.</p>
        <p>Si c'était vous, il n'y a rien à faire.</p>
    @endif
    <div class="meta">
        <div>Le {{ $at }}</div>
        <div>Adresse IP : {{ $ip ?: 'inconnue' }}</div>
        <div>Navigateur : {{ $userAgent ?: 'inconnu' }}</div>
    </div>
    <p class="warning">Si ce n'est pas vous : changez tout de suite votre mot de passe (toutes les sessions seront fermées) et prévenez le support.</p>
    <p><a class="button" href="{{ $resetUrl }}">Réinitialiser mon mot de passe</a></p>
    <div class="footer">BookYourCoach</div>
</body>
</html>

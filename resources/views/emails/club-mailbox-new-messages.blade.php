<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Boîte e-mail du club</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.5; color: #1f2937; max-width: 640px; margin: 0 auto; padding: 20px; }
        h1 { font-size: 20px; margin: 0 0 12px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; margin: 12px 0; }
        td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        td.from { font-weight: bold; width: 35%; }
        .cta { display: inline-block; background: #2563eb; color: #fff !important; text-decoration: none; padding: 10px 16px; border-radius: 8px; font-weight: bold; }
        .muted { color: #6b7280; font-size: 12px; }
    </style>
</head>
<body>
    <h1>
        @if ($kind === 'daily')
            Récapitulatif de la boîte e-mail du club
        @else
            Nouveaux e-mails dans la boîte du club
        @endif
    </h1>
    <p>
        {{ $total === 1 ? '1 nouvel e-mail' : $total.' nouveaux e-mails' }} non lu{{ $total === 1 ? '' : 's' }}
        dans la boîte {{ $mailboxAddress }} ({{ $clubName }}).
    </p>

    @if (count($lines) > 0)
        <table role="presentation">
            @foreach ($lines as $line)
                <tr>
                    <td class="from">{{ $line['from'] }}</td>
                    <td>{{ $line['subject'] }}</td>
                </tr>
            @endforeach
        </table>
        @if ($total > count($lines))
            <p class="muted">Et {{ $total - count($lines) }} autre(s).</p>
        @endif
    @endif

    @if ($url)
        <p><a class="cta" href="{{ $url }}">Ouvrir la boîte dans activibe</a></p>
    @endif

    <p class="muted">
        Le contenu des e-mails ne figure pas dans ce message : il se lit dans activibe.
        Vous recevez ce message selon votre réglage (Boîte e-mail › Réglages de la boîte › Mes notifications).
    </p>
</body>
</html>

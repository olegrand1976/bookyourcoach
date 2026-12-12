<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposition de planning du {{ $targetDateLabel }}</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.5; color: #1f2937; max-width: 720px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #059669 0%, #0d9488 100%); color: white; padding: 20px; border-radius: 10px; margin-bottom: 20px; }
        .header p { margin: 0; font-size: 14px; opacity: .9; }
        .header h1 { margin: 8px 0 0 0; font-size: 22px; }
        .gain { background: #ecfdf5; border: 1px solid #10b981; border-radius: 10px; padding: 14px 16px; margin: 18px 0; }
        .gain strong { font-size: 18px; color: #065f46; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; background: white; }
        th, td { text-align: left; padding: 7px 9px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        th { background: #f3f4f6; color: #374151; font-weight: 600; }
        .muted { color: #6b7280; font-size: 12px; }
        .cta { display: inline-block; background: #059669; color: #fff !important; text-decoration: none; padding: 10px 16px; border-radius: 8px; font-weight: bold; }
        .footer { margin-top: 24px; font-size: 12px; color: #6b7280; }
    </style>
</head>
<body>
    @php
        $fmt = fn (float $v) => number_format($v, 2, ',', ' ').' €';
        $dur = fn (int $m) => $m >= 60 ? intdiv($m, 60).' h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) : $m.' min';
    @endphp

    <div class="header">
        <p>Proposition de planning — la veille au soir</p>
        <h1>{{ $clubName }}</h1>
        <p style="margin-top:10px;font-size:15px;">Cours du {{ $targetDateLabel }}</p>
    </div>

    <div class="gain">
        <strong>{{ $fmt($currentAmount - $proposedAmount) }} d’attente payée en moins</strong><br>
        Attente entre cours des moniteurs : {{ $dur($currentMinutes) }} ({{ $fmt($currentAmount) }})
        → {{ $dur($proposedMinutes) }} ({{ $fmt($proposedAmount) }}).<br>
        <span class="muted">Aucun horaire d’élève ne change : seuls ces cours changent de moniteur, entre moniteurs déjà présents ce jour-là.</span>
    </div>

    <table>
        <thead><tr><th>Heure</th><th>Élève(s)</th><th>Moniteur actuel</th><th>Moniteur proposé</th></tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td>{{ $r['time'] }}</td>
                    <td>{{ $r['students'] }}</td>
                    <td>{{ $r['from_teacher'] }}</td>
                    <td><strong>{{ $r['to_teacher'] }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p style="margin-top:18px;">
        Rien n’est modifié sans votre accord. Pour appliquer tout ou partie de la proposition, ouvrez le planning
        <strong>avant {{ $deadlineLabel }}</strong> : les rappels envoyés ensuite aux élèves et aux moniteurs indiqueront le nouveau moniteur.
    </p>
    @if ($planningUrl)
        <p><a class="cta" href="{{ $planningUrl }}">Voir et appliquer la proposition</a></p>
    @endif

    <div class="footer">
        E-mail automatique envoyé la veille de chaque jour de cours, seulement si une réorganisation réduit l’attente payée.
        Nombre maximum de cours changés par jour : réglable dans la proposition (planning du club).
    </div>
</body>
</html>
